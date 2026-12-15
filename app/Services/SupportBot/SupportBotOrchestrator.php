<?php

namespace App\Services\SupportBot;

use App\Models\SupportConversation;
use App\Models\SupportKbArticle;
use App\Models\SupportMessage;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SupportBotOrchestrator
{
    public function __construct(
        private AcademicGuardrail $guardrail,
        private SupportKnowledgeBaseService $knowledgeBase,
        private StudentSupportContextBuilder $contextBuilder,
    ) {}

    /**
     * @return array{
     *     reply: string,
     *     provider: string,
     *     actions: array<int, array{label: string, url: string}>,
     *     articles: array<int, array{id: int, title: string}>
     * }
     */
    public function respond(User $student, SupportConversation $conversation, string $message): array
    {
        $guard = $this->guardrail->inspect($message);
        if ($guard['blocked']) {
            return [
                'reply' => (string) $guard['reply'],
                'provider' => 'guardrail',
                'actions' => [],
                'articles' => [],
            ];
        }

        $context = $this->contextBuilder->build($student);
        $articles = $this->knowledgeBase->searchRelevantArticles($message, 4);
        $actions = $this->buildSuggestedActions($context, $articles);
        $articleRefs = $articles->map(fn (SupportKbArticle $a) => [
            'id' => $a->id,
            'title' => $a->title,
        ])->values()->all();

        $systemPrompt = $this->buildSystemPrompt($context, $articles);
        $history = $this->recentHistory($conversation);
        $primary = (string) config('support_bot.primary_provider', 'gemini');

        if ($primary === 'gemini') {
            $geminiReply = $this->callGemini($systemPrompt, $history, $message);
            if ($geminiReply !== null) {
                return [
                    'reply' => $geminiReply,
                    'provider' => 'gemini',
                    'actions' => $actions,
                    'articles' => $articleRefs,
                ];
            }
        }

        if ($primary === 'ollama' || ($primary === 'gemini' && (bool) config('support_bot.ollama.enabled', true))) {
            $ollamaReply = $this->callOllama($systemPrompt, $history, $message);
            if ($ollamaReply !== null) {
                return [
                    'reply' => $ollamaReply,
                    'provider' => 'ollama',
                    'actions' => $actions,
                    'articles' => $articleRefs,
                ];
            }
        }

        return [
            'reply' => $this->buildLocalFallbackReply($message, $context, $articles),
            'provider' => 'local_kb',
            'actions' => $actions,
            'articles' => $articleRefs,
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  Collection<int, SupportKbArticle>  $articles
     */
    private function buildSystemPrompt(array $context, Collection $articles): string
    {
        $contextText = $this->contextBuilder->toPromptText($context);
        $kbText = $articles->map(fn (SupportKbArticle $a) => "### {$a->title}\n{$a->content}")->implode("\n\n");

        return <<<PROMPT
Eres el Asistente de Soporte Técnico y Administrativo de la plataforma Sapius.
REGLAS ESTRICTAS:
1. Responde ÚNICAMENTE dudas sobre el uso de la plataforma Sapius (accesos, app de escritorio Electron, cambio de MAC, strikes/bloqueo, expediente, cursos, clases Zoom, envíos de material, facturación SAT CFDI 4.0, pagos y certificados).
2. ESTÁ PROHIBIDO responder preguntas académicas, médicas, de nutrición, resolver reactivos de simuladores/exámenes o explicar temas de estudio. Si el alumno pregunta algo académico, recházalo cortésmente.
3. No inventes políticas, fechas ni acciones. Usa solo el contexto del alumno y la base de conocimiento proporcionada.
4. Responde en español, de forma clara, amable y concisa (máximo 180 palabras). Si el caso requiere intervención manual (aprobar MAC, desbloquear cuenta, validar pago), indícale que puede crear un ticket de soporte desde el botón inferior.

ESTADO ACTUAL DEL ALUMNO (SOLO LECTURA):
{$contextText}

BASE DE CONOCIMIENTO SAPIUS:
{$kbText}
PROMPT;
    }

    /**
     * @return array<int, array{role: string, content: string}>
     */
    private function recentHistory(SupportConversation $conversation): array
    {
        $limit = max(2, (int) config('support_bot.max_history_messages', 8));

        return SupportMessage::query()
            ->where('conversation_id', $conversation->id)
            ->latest('id')
            ->take($limit)
            ->get()
            ->reverse()
            ->map(fn (SupportMessage $msg) => [
                'role' => $msg->sender_type === 'student' ? 'user' : 'assistant',
                'content' => (string) $msg->content,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array{role: string, content: string}>  $history
     */
    private function callGemini(string $systemPrompt, array $history, string $message): ?string
    {
        $apiKey = trim((string) config('support_bot.gemini.api_key', ''));
        if ($apiKey === '') {
            return null;
        }

        $baseUrl = rtrim((string) config('support_bot.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $model = (string) config('support_bot.gemini.model', 'gemini-2.5-flash');
        $timeout = max(3, (int) config('support_bot.gemini.timeout', 8));

        $contents = [];
        foreach ($history as $item) {
            $contents[] = [
                'role' => $item['role'] === 'user' ? 'user' : 'model',
                'parts' => [['text' => $item['content']]],
            ];
        }
        $contents[] = [
            'role' => 'user',
            'parts' => [['text' => $message]],
        ];

        try {
            $response = Http::timeout($timeout)
                ->post("{$baseUrl}/models/{$model}:generateContent?key={$apiKey}", [
                    'systemInstruction' => [
                        'parts' => [['text' => $systemPrompt]],
                    ],
                    'contents' => $contents,
                    'generationConfig' => [
                        'temperature' => 0.2,
                        'maxOutputTokens' => 450,
                    ],
                ]);

            if (! $response->successful()) {
                return null;
            }

            $text = data_get($response->json(), 'candidates.0.content.parts.0.text');

            return is_string($text) && trim($text) !== '' ? trim($text) : null;
        } catch (\Throwable $e) {
            Log::warning('SupportBot Gemini fallback triggered: '.$e->getMessage());

            return null;
        }
    }

    /**
     * @param  array<int, array{role: string, content: string}>  $history
     */
    private function callOllama(string $systemPrompt, array $history, string $message): ?string
    {
        $maxLoad = (float) config('support_bot.ollama.max_server_load', 5.0);
        if (function_exists('sys_getloadavg')) {
            $load = sys_getloadavg();
            if (is_array($load) && isset($load[0]) && (float) $load[0] > $maxLoad) {
                Log::info('SupportBot Ollama skipped due to server load guard', [
                    'load_1m' => $load[0],
                    'max_server_load' => $maxLoad,
                ]);

                return null;
            }
        }

        $baseUrl = rtrim((string) config('support_bot.ollama.base_url', 'http://127.0.0.1:11434'), '/');
        $model = (string) config('support_bot.ollama.model', 'sapius-soporte:v1');
        $timeout = max(3, (int) config('support_bot.ollama.timeout', 10));

        $messages = [
            ['role' => 'system', 'content' => $systemPrompt],
        ];
        foreach ($history as $item) {
            $messages[] = $item;
        }
        $messages[] = ['role' => 'user', 'content' => $message];

        try {
            $response = Http::connectTimeout(2)
                ->timeout($timeout)
                ->post("{$baseUrl}/api/chat", [
                    'model' => $model,
                    'messages' => $messages,
                    'stream' => false,
                    'options' => [
                        'temperature' => 0.15,
                        'num_ctx' => 2048,
                        'num_predict' => 260,
                    ],
                ]);

            if (! $response->successful()) {
                return null;
            }

            $text = data_get($response->json(), 'message.content');

            return is_string($text) && trim($text) !== '' ? trim($text) : null;
        } catch (\Throwable $e) {
            Log::info('SupportBot Ollama fallback triggered: '.$e->getMessage());

            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  Collection<int, SupportKbArticle>  $articles
     */
    private function buildLocalFallbackReply(string $message, array $context, Collection $articles): string
    {
        $normalized = Str::lower(Str::ascii($message));
        $statusNotes = [];

        if (str_contains($normalized, 'strike') || str_contains($normalized, 'bloque')) {
            $statusNotes[] = $context['is_blocked']
                ? "Tu cuenta aparece actualmente **bloqueada** con **{$context['strikes']} strikes**."
                : "Actualmente tienes **{$context['strikes']} strikes** y tu cuenta está activa.";
        }

        if (str_contains($normalized, 'expediente') || str_contains($normalized, 'validar')) {
            $statusNotes[] = $context['profile_incomplete']
                ? 'Tu expediente está **incompleto**. Te falta: '.implode(', ', $context['missing_profile_fields']).'.'
                : 'Tu expediente está **completo** (validación: '.($context['validated'] ? 'aprobada' : 'pendiente').').';
        }

        if (str_contains($normalized, 'envio') || str_contains($normalized, 'paquete') || str_contains($normalized, 'guia')) {
            if ($context['shipments'] !== []) {
                $first = $context['shipments'][0];
                $statusNotes[] = "Tu envío más reciente está en estado **{$first['status']}**".($first['tracking_number'] ? " (guía: `{$first['tracking_number']}`)" : '').'.';
            } else {
                $statusNotes[] = 'No tienes envíos de material registrados por el momento.';
            }
        }

        if (str_contains($normalized, 'mac') || str_contains($normalized, 'computadora')) {
            $statusNotes[] = $context['has_pending_mac']
                ? 'Tienes un **cambio de equipo (MAC) pendiente de aprobación** por soporte.'
                : ($context['has_mac_bound'] ? 'Ya tienes una computadora vinculada a tu cuenta.' : 'Aún no tienes una computadora vinculada.');
        }

        $topArticle = $articles->first();
        $parts = [];
        if ($statusNotes !== []) {
            $parts[] = implode(' ', $statusNotes);
        }
        if ($topArticle instanceof SupportKbArticle) {
            $parts[] = "**{$topArticle->title}**\n{$topArticle->content}";
        } else {
            $parts[] = 'Puedo ayudarte con dudas sobre tu acceso, aplicación de escritorio, strikes, expediente, envíos, facturación SAT o clases en vivo.';
        }

        return implode("\n\n", $parts);
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  Collection<int, SupportKbArticle>  $articles
     * @return array<int, array{label: string, url: string}>
     */
    private function buildSuggestedActions(array $context, Collection $articles): array
    {
        $actions = [];

        if ($context['profile_incomplete']) {
            $actions[] = [
                'label' => 'Completar expediente',
                'url' => '/alumno/users/alumno/complete',
            ];
        }

        foreach ($articles as $article) {
            if ($article->action_label && $article->action_url) {
                $actions[] = [
                    'label' => $article->action_label,
                    'url' => $article->action_url,
                ];
            }
        }

        $unique = [];
        foreach ($actions as $action) {
            $unique[$action['url']] = $action;
        }

        return array_slice(array_values($unique), 0, 3);
    }
}
