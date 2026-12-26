<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Mail\SoporteTecnicoEmail;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Services\SupportBot\StudentSupportContextBuilder;
use App\Services\SupportBot\SupportBotOrchestrator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class SupportChatbotController extends Controller
{
    public function state(Request $request, StudentSupportContextBuilder $contextBuilder): JsonResponse
    {
        $user = $request->user();

        $conversation = SupportConversation::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->first();

        if (! $conversation) {
            $conversation = SupportConversation::query()->create([
                'user_id' => $user->id,
                'title' => 'Asistencia Sapius',
                'status' => 'active',
                'last_message_at' => now(),
            ]);
        }

        $messages = $conversation->messages()
            ->get(['id', 'sender_type', 'content', 'provider', 'metadata', 'created_at'])
            ->map(fn (SupportMessage $m) => [
                'id' => $m->id,
                'sender_type' => $m->sender_type,
                'content' => $m->content,
                'provider' => $m->provider,
                'actions' => data_get($m->metadata, 'actions', []),
                'created_at' => $m->created_at?->toIso8601String(),
            ]);

        $context = $contextBuilder->build($user);

        return response()->json([
            'enabled' => (bool) config('support_bot.enabled', true),
            'conversation_id' => $conversation->id,
            'messages' => $messages,
            'quick_prompts' => $this->buildQuickPrompts($context),
            'answered_tickets_count' => SupportTicket::query()
                ->where('user_id', $user->id)
                ->where('status', 'answered')
                ->count(),
        ]);
    }

    public function sendMessage(Request $request, SupportBotOrchestrator $orchestrator): JsonResponse
    {
        if (! (bool) config('support_bot.enabled', true)) {
            return response()->json([
                'message' => 'El asistente de soporte no está disponible en este momento. Crea un ticket para recibir ayuda.',
            ], 503);
        }

        $maxLen = max(200, (int) config('support_bot.max_message_length', 1200));

        $validated = $request->validate([
            'message' => "required|string|min:2|max:{$maxLen}",
            'conversation_id' => 'nullable|integer',
        ]);

        $user = $request->user();
        $messageText = trim($validated['message']);
        $conversation = null;

        if (! empty($validated['conversation_id'])) {
            $conversation = SupportConversation::query()
                ->where('id', $validated['conversation_id'])
                ->where('user_id', $user->id)
                ->first();
        }

        if (! $conversation) {
            $conversation = SupportConversation::query()->create([
                'user_id' => $user->id,
                'title' => mb_strimwidth($messageText, 0, 80, '...'),
                'status' => 'active',
                'last_message_at' => now(),
            ]);
        }

        // Ejecutar guardrail y responder ANTES de persistir el mensaje del alumno
        // para evitar duplicarlo en el historial enviado al LLM y bloquear bypass en 2 turnos.
        $botResult = $orchestrator->respond($user, $conversation, $messageText);

        $studentMessage = SupportMessage::query()->create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'student',
            'sender_user_id' => $user->id,
            'content' => $messageText,
            'provider' => 'human',
            'metadata' => $botResult['provider'] === 'guardrail' ? ['blocked_by_guardrail' => true] : null,
        ]);

        $botMessage = SupportMessage::query()->create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'bot',
            'sender_user_id' => null,
            'content' => $botResult['reply'],
            'provider' => $botResult['provider'],
            'metadata' => [
                'actions' => $botResult['actions'],
                'articles' => $botResult['articles'],
            ],
        ]);

        $conversation->update([
            'last_message_at' => now(),
        ]);

        return response()->json([
            'conversation_id' => $conversation->id,
            'student_message' => [
                'id' => $studentMessage->id,
                'sender_type' => 'student',
                'content' => $studentMessage->content,
                'provider' => 'human',
                'actions' => [],
                'created_at' => $studentMessage->created_at?->toIso8601String(),
            ],
            'bot_message' => [
                'id' => $botMessage->id,
                'sender_type' => 'bot',
                'content' => $botMessage->content,
                'provider' => $botMessage->provider,
                'actions' => $botResult['actions'],
                'created_at' => $botMessage->created_at?->toIso8601String(),
            ],
        ]);
    }

    public function newConversation(Request $request): JsonResponse
    {
        $user = $request->user();

        $conversation = SupportConversation::query()->create([
            'user_id' => $user->id,
            'title' => 'Nueva consulta',
            'status' => 'active',
            'last_message_at' => now(),
        ]);

        return response()->json([
            'conversation_id' => $conversation->id,
            'messages' => [],
        ]);
    }

    public function storeTicket(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'subject' => 'required|string|min:4|max:255',
            'description' => 'required|string|min:8|max:4000',
            'category' => 'nullable|string|max:60',
            'conversation_id' => 'nullable|integer',
        ]);

        $user = $request->user();
        $conversationId = null;

        if (! empty($validated['conversation_id'])) {
            $conv = SupportConversation::query()
                ->where('id', $validated['conversation_id'])
                ->where('user_id', $user->id)
                ->first();
            if ($conv) {
                $conversationId = $conv->id;
                $conv->update(['status' => 'escalated']);
            }
        }

        $folio = 'SAP-'.now()->format('Ymd').'-'.strtoupper(Str::random(4));

        $ticket = SupportTicket::query()->create([
            'folio' => $folio,
            'user_id' => $user->id,
            'conversation_id' => $conversationId,
            'category' => $validated['category'] ?? 'general',
            'subject' => trim($validated['subject']),
            'description' => trim($validated['description']),
            'status' => 'open',
            'priority' => $user->is_blocked ? 'high' : 'normal',
            'last_reply_at' => now(),
        ]);

        try {
            $supportEmail = config('mail.to_support', 'atencion@sapius.com.mx') ?: 'atencion@sapius.com.mx';
            Mail::to($supportEmail)->send(new SoporteTecnicoEmail([
                'asunto' => "[{$folio}] {$ticket->subject}",
                'mensaje' => "Alumno: {$user->nombre_completo} ({$user->email})\nFolio: {$folio}\n\n{$ticket->description}",
                'comentario' => $ticket->description,
                'user_id' => $user->id,
                'user_email' => $user->email,
            ]));
        } catch (\Throwable $e) {
            Log::error('Error enviando correo de ticket de soporte: '.$e->getMessage(), [
                'ticket_id' => $ticket->id,
                'folio' => $folio,
            ]);
        }

        return response()->json([
            'success' => true,
            'ticket' => $ticket->load('replies'),
        ], 201);
    }

    public function replyTicket(Request $request, SupportTicket $ticket): JsonResponse
    {
        $user = $request->user();
        if ((int) $ticket->user_id !== (int) $user->id) {
            abort(403, 'No tienes permiso para responder este ticket.');
        }

        $validated = $request->validate([
            'message' => 'required|string|min:2|max:3000',
        ]);

        $reply = SupportTicketReply::query()->create([
            'ticket_id' => $ticket->id,
            'user_id' => $user->id,
            'is_admin' => false,
            'message' => trim($validated['message']),
        ]);

        $ticket->update([
            'status' => 'open',
            'last_reply_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'reply' => $reply,
            'status' => $ticket->status,
        ]);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<int, string>
     */
    private function buildQuickPrompts(array $context): array
    {
        $prompts = [];

        if ($context['is_blocked']) {
            $prompts[] = '¿Por qué se bloqueó mi cuenta y cómo la desbloqueo?';
        }
        if ($context['profile_incomplete']) {
            $prompts[] = '¿Qué me falta para completar mi expediente?';
        }
        if ($context['has_pending_mac']) {
            $prompts[] = 'Cambié de computadora, ¿cómo autorizan mi MAC?';
        }

        $prompts[] = '¿Cómo entro a mis clases en vivo por Zoom?';
        $prompts[] = '¿Cómo consulto el rastreo de mi envío?';
        if ((bool) config('invoicing.enabled', false)) {
            $prompts[] = '¿Cómo emito mi factura SAT (CFDI)?';
        }

        return array_slice(array_values(array_unique($prompts)), 0, 4);
    }
}
