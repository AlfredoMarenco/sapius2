<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Communications\CommunicationCategory;
use App\Models\Communications\CommunicationLog;
use App\Models\Communications\CommunicationTemplate;
use App\Models\Communications\CommunicationVisualSetting;
use App\Models\User;
use App\Services\Communications\CommunicationsStorageService;
use App\Services\Communications\DocxTemplateImporterService;
use App\Services\Communications\EmailHtmlRendererService;
use App\Services\EmailTemplateService;
use App\Support\SafeUploadValidator;
use App\Traits\SanitizesRichHtml;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PredefinedEmailController extends Controller
{
    use SanitizesRichHtml;

    public function __construct(
        protected CommunicationsStorageService $storage,
        protected EmailHtmlRendererService $renderer,
        protected DocxTemplateImporterService $docxImporter,
        protected EmailTemplateService $systemEmailService,
    ) {}

    public function index(): Response
    {
        $this->storage->ensureStorageReady();

        return Inertia::render('Admin/Communications/PredefinedEmails', [
            'categories' => $this->formatCategories(),
            'templates' => $this->formatTemplates(),
            'systemTemplates' => $this->systemEmailService->getExportableTemplatesForCommunications($this->renderer),
            'visualSettings' => $this->getVisualSettings(),
            'mailStatus' => $this->renderer->mailServiceStatus(),
            'builtInVariables' => EmailHtmlRendererService::builtInVariables(),
            'initialHistory' => $this->formatHistoryQuery()->limit(30)->get()->map(fn (CommunicationLog $log) => $this->formatLog($log))->values(),
        ]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'color' => ['nullable', 'string', 'max:32'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $maxOrder = (int) (CommunicationCategory::max('sort_order') ?? 0);

        $category = CommunicationCategory::create([
            'name' => trim($validated['name']),
            'slug' => Str::slug($validated['name']),
            'color' => $validated['color'] ?? '#101E33',
            'description' => $validated['description'] ?? null,
            'sort_order' => $maxOrder + 1,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json([
            'category' => $category,
            'categories' => $this->formatCategories(),
        ], 201);
    }

    public function updateCategory(Request $request, int $id): JsonResponse
    {
        $category = CommunicationCategory::findOrFail($id);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'color' => ['nullable', 'string', 'max:32'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $category->update([
            'name' => trim($validated['name']),
            'slug' => Str::slug($validated['name']),
            'color' => $validated['color'] ?? $category->color,
            'description' => $validated['description'] ?? null,
            'is_active' => $validated['is_active'] ?? $category->is_active,
        ]);

        return response()->json([
            'category' => $category->fresh(),
            'categories' => $this->formatCategories(),
            'templates' => $this->formatTemplates(),
        ]);
    }

    public function destroyCategory(int $id): JsonResponse
    {
        $category = CommunicationCategory::findOrFail($id);
        CommunicationTemplate::where('category_id', $category->id)->update(['category_id' => null]);
        $category->delete();

        return response()->json([
            'categories' => $this->formatCategories(),
            'templates' => $this->formatTemplates(),
        ]);
    }

    public function storeTemplate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:180'],
            'subject' => ['required', 'string', 'max:255'],
            'body_html' => ['required', 'string', 'max:200000'],
            'variables' => ['nullable', 'array'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
            'source_filename' => ['nullable', 'string', 'max:255'],
        ]);

        $cleanBody = $this->sanitizeRichHtml($validated['body_html']) ?? '<p></p>';
        $subject = $this->renderer->normalizePlaceholders(trim($validated['subject']));
        $body = $this->renderer->normalizePlaceholders($cleanBody);
        $variables = $this->renderer->syncVariableDefinitions($subject, $body, $validated['variables'] ?? null);

        $template = CommunicationTemplate::create([
            'category_id' => $validated['category_id'] ?: null,
            'name' => trim($validated['name']),
            'subject' => $subject,
            'body_html' => $body,
            'variables_json' => $variables,
            'notes' => $validated['notes'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
            'source_filename' => $validated['source_filename'] ?? null,
            'created_by' => $request->user()?->id,
            'updated_by' => $request->user()?->id,
        ]);

        return response()->json([
            'template' => $this->formatTemplate($template->load('category')),
            'templates' => $this->formatTemplates(),
            'categories' => $this->formatCategories(),
        ], 201);
    }

    public function updateTemplate(Request $request, int $id): JsonResponse
    {
        $template = CommunicationTemplate::findOrFail($id);

        $validated = $request->validate([
            'category_id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:180'],
            'subject' => ['required', 'string', 'max:255'],
            'body_html' => ['required', 'string', 'max:200000'],
            'variables' => ['nullable', 'array'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $cleanBody = $this->sanitizeRichHtml($validated['body_html']) ?? '<p></p>';
        $subject = $this->renderer->normalizePlaceholders(trim($validated['subject']));
        $body = $this->renderer->normalizePlaceholders($cleanBody);
        $variables = $this->renderer->syncVariableDefinitions($subject, $body, $validated['variables'] ?? $template->variables_json);

        $template->update([
            'category_id' => $validated['category_id'] ?: null,
            'name' => trim($validated['name']),
            'subject' => $subject,
            'body_html' => $body,
            'variables_json' => $variables,
            'notes' => $validated['notes'] ?? null,
            'is_active' => $validated['is_active'] ?? $template->is_active,
            'updated_by' => $request->user()?->id,
        ]);

        return response()->json([
            'template' => $this->formatTemplate($template->fresh()->load('category')),
            'templates' => $this->formatTemplates(),
            'categories' => $this->formatCategories(),
        ]);
    }

    public function duplicateTemplate(Request $request, int $id): JsonResponse
    {
        $original = CommunicationTemplate::findOrFail($id);

        $copy = CommunicationTemplate::create([
            'category_id' => $original->category_id,
            'name' => $original->name.' (Copia)',
            'subject' => $original->subject,
            'body_html' => $original->body_html,
            'variables_json' => $original->variables_json,
            'notes' => $original->notes,
            'is_active' => false,
            'source_filename' => $original->source_filename,
            'created_by' => $request->user()?->id,
            'updated_by' => $request->user()?->id,
        ]);

        return response()->json([
            'template' => $this->formatTemplate($copy->load('category')),
            'templates' => $this->formatTemplates(),
            'categories' => $this->formatCategories(),
        ], 201);
    }

    public function toggleTemplate(Request $request, int $id): JsonResponse
    {
        $template = CommunicationTemplate::findOrFail($id);
        $template->update([
            'is_active' => ! $template->is_active,
            'updated_by' => $request->user()?->id,
        ]);

        return response()->json([
            'template' => $this->formatTemplate($template->fresh()->load('category')),
            'templates' => $this->formatTemplates(),
        ]);
    }

    public function destroyTemplate(int $id): JsonResponse
    {
        $template = CommunicationTemplate::findOrFail($id);
        $template->delete();

        return response()->json([
            'templates' => $this->formatTemplates(),
            'categories' => $this->formatCategories(),
        ]);
    }

    public function parseDocx(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:10240'],
        ]);

        $parsed = $this->docxImporter->parseDocx($request->file('file'));

        return response()->json($parsed);
    }

    public function confirmDocxImport(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'filename' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.name' => ['required', 'string', 'max:180'],
            'items.*.subject' => ['required', 'string', 'max:255'],
            'items.*.body_html' => ['required', 'string', 'max:200000'],
            'items.*.category_id' => ['nullable', 'integer'],
            'items.*.is_active' => ['nullable', 'boolean'],
            'items.*.variables' => ['nullable', 'array'],
        ]);

        $created = [];
        foreach ($validated['items'] as $item) {
            $cleanBody = $this->sanitizeRichHtml($item['body_html']) ?? '<p></p>';
            $subject = $this->renderer->normalizePlaceholders(trim($item['subject']));
            $body = $this->renderer->normalizePlaceholders($cleanBody);
            $variables = $this->renderer->syncVariableDefinitions($subject, $body, $item['variables'] ?? null);

            $tpl = CommunicationTemplate::create([
                'category_id' => $item['category_id'] ?: null,
                'name' => trim($item['name']),
                'subject' => $subject,
                'body_html' => $body,
                'variables_json' => $variables,
                'is_active' => $item['is_active'] ?? true,
                'source_filename' => $validated['filename'] ?? null,
                'created_by' => $request->user()?->id,
                'updated_by' => $request->user()?->id,
            ]);

            $created[] = $this->formatTemplate($tpl->load('category'));
        }

        return response()->json([
            'created_count' => count($created),
            'created' => $created,
            'templates' => $this->formatTemplates(),
            'categories' => $this->formatCategories(),
        ], 201);
    }

    public function importSystemTemplates(Request $request): JsonResponse
    {
        $this->storage->ensureStorageReady();

        $validated = $request->validate([
            'keys' => ['nullable', 'array'],
            'keys.*' => ['string', 'max:100'],
        ]);

        $selectedKeys = $validated['keys'] ?? [];
        $allExportable = $this->systemEmailService->getExportableTemplatesForCommunications($this->renderer);
        $items = $selectedKeys === []
            ? $allExportable
            : array_values(array_filter(
                $allExportable,
                static fn (array $item): bool => in_array($item['system_key'], $selectedKeys, true)
            ));

        $categoryColors = [
            'Accesos e Inscripciones' => '#101E33',
            'Cuenta y Seguridad' => '#FF6B52',
            'Pagos' => '#06C156',
            'Académico' => '#0A4DA6',
        ];

        $importedCount = 0;
        $userId = $request->user()?->id;

        foreach ($items as $item) {
            $catName = (string) $item['category'];
            $catSlug = Str::slug($catName);
            $category = CommunicationCategory::firstOrCreate(
                ['slug' => $catSlug],
                [
                    'name' => $catName,
                    'color' => $categoryColors[$catName] ?? '#101E33',
                    'sort_order' => (int) (CommunicationCategory::max('sort_order') ?? 0) + 1,
                    'is_active' => true,
                ]
            );

            $existing = CommunicationTemplate::where('source_filename', $item['source_tag'])->first();
            if ($existing) {
                $existing->update([
                    'category_id' => $category->id,
                    'name' => $item['name'],
                    'subject' => $item['subject'],
                    'body_html' => $item['body_html'],
                    'variables_json' => $item['variables'],
                    'notes' => $item['description'],
                    'updated_by' => $userId,
                ]);
            } else {
                CommunicationTemplate::create([
                    'category_id' => $category->id,
                    'name' => $item['name'],
                    'subject' => $item['subject'],
                    'body_html' => $item['body_html'],
                    'variables_json' => $item['variables'],
                    'notes' => $item['description'],
                    'is_active' => true,
                    'source_filename' => $item['source_tag'],
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ]);
            }

            $importedCount++;
        }

        return response()->json([
            'imported_count' => $importedCount,
            'templates' => $this->formatTemplates(),
            'categories' => $this->formatCategories(),
        ]);
    }

    public function updateVisualIdentity(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'logo_url' => ['nullable', 'string', 'max:500'],
            'primary_color' => ['required', 'string', 'max:32'],
            'accent_color' => ['required', 'string', 'max:32'],
            'background_color' => ['required', 'string', 'max:32'],
            'surface_color' => ['required', 'string', 'max:32'],
            'text_color' => ['required', 'string', 'max:32'],
            'font_family' => ['required', 'string', 'max:255'],
            'header_title' => ['nullable', 'string', 'max:180'],
            'header_subtitle' => ['nullable', 'string', 'max:255'],
            'show_accent_bar' => ['required', 'boolean'],
            'show_header_badge' => ['required', 'boolean'],
            'header_badge_text' => ['nullable', 'string', 'max:120'],
            'banner_image_url' => ['nullable', 'string', 'max:500'],
            'signature_html' => ['nullable', 'string', 'max:50000'],
            'footer_html' => ['nullable', 'string', 'max:50000'],
        ]);

        $visual = $this->getVisualSettings();
        $visual->update([
            ...$validated,
            'signature_html' => $this->sanitizeRichHtml($validated['signature_html'] ?? null),
            'footer_html' => $this->sanitizeRichHtml($validated['footer_html'] ?? null),
            'updated_by' => $request->user()?->id,
        ]);

        return response()->json([
            'visualSettings' => $visual->fresh(),
        ]);
    }

    public function uploadImage(Request $request): JsonResponse
    {
        $request->validate([
            'image' => ['required', 'image', 'max:4096'],
        ]);

        $path = SafeUploadValidator::storeSanitizedImage($request->file('image'), 'communications', 'public', 'image');

        return response()->json([
            'url' => '/storage/'.$path,
        ]);
    }

    public function searchStudents(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));
        if ($query === '') {
            return response()->json([]);
        }

        $users = User::query()
            ->where(function ($q) use ($query) {
                $q->where('nombre', 'LIKE', "%{$query}%")
                    ->orWhere('apellido', 'LIKE', "%{$query}%")
                    ->orWhere('email', 'LIKE', "%{$query}%")
                    ->orWhere('username', 'LIKE', "%{$query}%")
                    ->orWhere('folio', 'LIKE', "%{$query}%");
            })
            ->with(['enrollments' => fn ($eq) => $eq->latest('id')->limit(1)->with('scheduledCourse.course')])
            ->limit(15)
            ->get();

        $results = $users->map(function (User $u): array {
            $firstName = trim((string) ($u->attributes['nombre'] ?? $u->first_name ?? ''));
            $lastName = trim((string) ($u->attributes['apellido'] ?? $u->last_name ?? ''));
            $fullName = trim($firstName.' '.$lastName) ?: ($u->username ?? $u->email);
            $latestEnrollment = $u->enrollments->first();
            $courseName = $latestEnrollment?->scheduledCourse?->course?->titulo
                ?? $latestEnrollment?->scheduledCourse?->identificador
                ?? '';

            $examDate = $u->fecha_sustentacion
                ? Carbon::parse($u->fecha_sustentacion)->format('d/m/Y')
                : '';

            return [
                'id' => $u->id,
                'name' => $fullName,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $u->email,
                'username' => $u->username ?? '',
                'phone' => $u->telefono ?? '',
                'folio' => $u->folio ?? '',
                'university' => $u->universidad_procedencia ?? '',
                'specialty' => $u->especialidad ?? '',
                'exam_date' => $examDate,
                'course_name' => $courseName,
                'variables' => [
                    'nombre' => $fullName,
                    'primer_nombre' => $firstName,
                    'apellidos' => $lastName,
                    'correo' => (string) $u->email,
                    'usuario' => (string) ($u->username ?? ''),
                    'telefono' => (string) ($u->telefono ?? ''),
                    'folio' => (string) ($u->folio ?? ''),
                    'universidad' => (string) ($u->universidad_procedencia ?? ''),
                    'especialidad' => (string) ($u->especialidad ?? ''),
                    'fecha_sustentacion' => $examDate,
                    'curso' => (string) $courseName,
                    'fecha_actual' => now()->format('d/m/Y'),
                ],
            ];
        })->values();

        return response()->json($results);
    }

    public function saveDraft(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'draft_id' => ['nullable', 'integer'],
            'template_id' => ['nullable', 'integer'],
            'template_name' => ['nullable', 'string', 'max:180'],
            'student_user_id' => ['nullable', 'integer'],
            'recipient_name' => ['nullable', 'string', 'max:255'],
            'recipient_email' => ['nullable', 'email:rfc', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'body_html' => ['required', 'string', 'max:200000'],
            'variables' => ['nullable', 'array'],
        ]);

        $visual = $this->getVisualSettings();
        $rendered = $this->renderer->renderFullEmail(
            $validated['subject'],
            $validated['body_html'],
            $validated['variables'] ?? [],
            $visual
        );

        $admin = $request->user();
        $payload = [
            'status' => 'draft',
            'template_id' => $validated['template_id'] ?? null,
            'template_name' => $validated['template_name'] ?? null,
            'student_user_id' => $validated['student_user_id'] ?? null,
            'recipient_name' => trim((string) ($validated['recipient_name'] ?? '')) ?: 'Borrador sin destinatario',
            'recipient_email' => trim((string) ($validated['recipient_email'] ?? '')),
            'subject' => trim($validated['subject']),
            'body_html' => $this->sanitizeRichHtml($validated['body_html']) ?? '',
            'rendered_html' => $rendered['full_html'],
            'variables_payload_json' => $validated['variables'] ?? [],
            'admin_user_id' => $admin?->id ?? 0,
            'admin_name' => trim((string) ($admin?->nombre_completo ?: $admin?->name ?: 'Administrador')),
            'admin_email' => $admin?->email,
        ];

        $log = ! empty($validated['draft_id'])
            ? tap(CommunicationLog::where('status', 'draft')->findOrFail($validated['draft_id']))->update($payload)
            : CommunicationLog::create($payload);

        return response()->json([
            'draft' => $this->formatLog($log->fresh()),
        ]);
    }

    public function destroyDraft(int $id): JsonResponse
    {
        $draft = CommunicationLog::where('status', 'draft')->findOrFail($id);
        $draft->delete();

        return response()->json(['deleted' => true]);
    }

    public function sendEmail(Request $request): JsonResponse
    {
        $mailStatus = $this->renderer->mailServiceStatus();
        if (! $mailStatus['configured']) {
            return response()->json([
                'message' => $mailStatus['message'],
            ], 422);
        }

        $validated = $request->validate([
            'draft_id' => ['nullable', 'integer'],
            'template_id' => ['nullable', 'integer'],
            'template_name' => ['nullable', 'string', 'max:180'],
            'student_user_id' => ['nullable', 'integer'],
            'recipient_name' => ['required', 'string', 'max:255'],
            'recipient_email' => ['required', 'email:rfc', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'body_html' => ['required', 'string', 'max:200000'],
            'variables' => ['nullable', 'array'],
            'variable_definitions' => ['nullable', 'array'],
        ]);

        $visual = $this->getVisualSettings();
        $rendered = $this->renderer->renderFullEmail(
            $validated['subject'],
            $validated['body_html'],
            $validated['variables'] ?? [],
            $visual,
            $validated['variable_definitions'] ?? []
        );

        if ($rendered['missing_variables'] !== []) {
            return response()->json([
                'message' => 'Faltan variables obligatorias antes de enviar: '.implode(', ', $rendered['missing_variables']),
                'missing_variables' => $rendered['missing_variables'],
            ], 422);
        }

        $admin = $request->user();
        $logData = [
            'template_id' => $validated['template_id'] ?? null,
            'template_name' => $validated['template_name'] ?? null,
            'student_user_id' => $validated['student_user_id'] ?? null,
            'recipient_name' => trim($validated['recipient_name']),
            'recipient_email' => trim($validated['recipient_email']),
            'subject' => $rendered['subject'],
            'body_html' => $this->sanitizeRichHtml($validated['body_html']) ?? '',
            'rendered_html' => $rendered['full_html'],
            'variables_payload_json' => $validated['variables'] ?? [],
            'admin_user_id' => $admin?->id ?? 0,
            'admin_name' => trim((string) ($admin?->nombre_completo ?: $admin?->name ?: 'Administrador')),
            'admin_email' => $admin?->email,
            'mailer_used' => $mailStatus['mailer'],
        ];

        try {
            Mail::html($rendered['full_html'], function ($message) use ($logData) {
                $message->to($logData['recipient_email'], $logData['recipient_name'])
                    ->subject($logData['subject']);
            });

            $logData['status'] = 'sent';
            $logData['error_message'] = null;
            $logData['sent_at'] = now();

            $log = ! empty($validated['draft_id'])
                ? tap(CommunicationLog::where('status', 'draft')->find($validated['draft_id']) ?? new CommunicationLog)->fill($logData)
                : new CommunicationLog($logData);
            $log->save();

            return response()->json([
                'log' => $this->formatLog($log->fresh()),
                'message' => "Correo enviado correctamente a {$logData['recipient_email']}.",
            ]);
        } catch (\Throwable $e) {
            $logData['status'] = 'failed';
            $logData['error_message'] = Str::limit($e->getMessage(), 500);
            $logData['sent_at'] = null;

            $log = CommunicationLog::create($logData);

            return response()->json([
                'log' => $this->formatLog($log),
                'message' => 'No se pudo enviar el correo desde el servidor: '.$logData['error_message'],
            ], 500);
        }
    }

    public function listHistory(Request $request): JsonResponse
    {
        $query = $this->formatHistoryQuery();

        if ($q = trim((string) $request->query('q', ''))) {
            $query->where(function ($sub) use ($q) {
                $sub->where('recipient_name', 'LIKE', "%{$q}%")
                    ->orWhere('recipient_email', 'LIKE', "%{$q}%")
                    ->orWhere('subject', 'LIKE', "%{$q}%")
                    ->orWhere('template_name', 'LIKE', "%{$q}%")
                    ->orWhere('admin_name', 'LIKE', "%{$q}%");
            });
        }

        if ($status = trim((string) $request->query('status', ''))) {
            if (in_array($status, ['draft', 'sent', 'failed'], true)) {
                $query->where('status', $status);
            }
        }

        if ($studentId = $request->query('student_user_id')) {
            $query->where('student_user_id', (int) $studentId);
        }

        if ($dateFrom = trim((string) $request->query('date_from', ''))) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }

        if ($dateTo = trim((string) $request->query('date_to', ''))) {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        $logs = $query->limit(100)->get()->map(fn (CommunicationLog $log) => $this->formatLog($log))->values();

        return response()->json([
            'history' => $logs,
        ]);
    }

    public function studentHistory(int $userId): JsonResponse
    {
        $logs = $this->formatHistoryQuery()
            ->where('student_user_id', $userId)
            ->limit(100)
            ->get()
            ->map(fn (CommunicationLog $log) => $this->formatLog($log))
            ->values();

        return response()->json([
            'history' => $logs,
        ]);
    }

    protected function getVisualSettings(): CommunicationVisualSetting
    {
        $this->storage->ensureStorageReady();

        return CommunicationVisualSetting::firstOrCreate(
            ['id' => 1],
            CommunicationsStorageService::defaultVisualAttributes()
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function formatCategories(): array
    {
        return CommunicationCategory::withCount('templates')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (CommunicationCategory $c): array => [
                'id' => $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
                'color' => $c->color,
                'description' => $c->description,
                'sort_order' => $c->sort_order,
                'is_active' => $c->is_active,
                'templates_count' => $c->templates_count ?? 0,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function formatTemplates(): array
    {
        return CommunicationTemplate::with('category')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (CommunicationTemplate $t): array => $this->formatTemplate($t))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatTemplate(CommunicationTemplate $t): array
    {
        return [
            'id' => $t->id,
            'category_id' => $t->category_id,
            'category_name' => $t->category?->name,
            'category_color' => $t->category?->color,
            'name' => $t->name,
            'subject' => $t->subject,
            'body_html' => $t->body_html,
            'variables' => $t->variables_json ?? [],
            'notes' => $t->notes,
            'is_active' => $t->is_active,
            'source_filename' => $t->source_filename,
            'updated_at' => $t->updated_at?->toIso8601String(),
        ];
    }

    protected function formatHistoryQuery()
    {
        $this->storage->ensureStorageReady();

        return CommunicationLog::query()->orderByDesc('id');
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatLog(CommunicationLog $log): array
    {
        return [
            'id' => $log->id,
            'status' => $log->status,
            'template_id' => $log->template_id,
            'template_name' => $log->template_name,
            'student_user_id' => $log->student_user_id,
            'recipient_name' => $log->recipient_name,
            'recipient_email' => $log->recipient_email,
            'subject' => $log->subject,
            'body_html' => $log->body_html,
            'rendered_html' => $log->rendered_html,
            'variables_payload' => $log->variables_payload_json ?? [],
            'admin_user_id' => $log->admin_user_id,
            'admin_name' => $log->admin_name,
            'admin_email' => $log->admin_email,
            'mailer_used' => $log->mailer_used,
            'error_message' => $log->error_message,
            'sent_at' => $log->sent_at?->toIso8601String(),
            'created_at' => $log->created_at?->toIso8601String(),
        ];
    }
}
