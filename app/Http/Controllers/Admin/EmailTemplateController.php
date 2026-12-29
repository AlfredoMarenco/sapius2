<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ScheduledCourse;
use App\Services\EmailTemplateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;

class EmailTemplateController extends Controller
{
    public function __construct(
        protected EmailTemplateService $service,
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $isAdmin = $user && method_exists($user, 'hasRole') && $user->hasRole('admin');
        $isInstructorRoute = $request->routeIs('instructor.*');
        $canEdit = $isAdmin && ! $isInstructorRoute;

        $cohortsQuery = ScheduledCourse::with(['course', 'category'])
            ->orderByDesc('id');

        if (! $isAdmin) {
            $cohortsQuery->where('user_id', $user?->id);
        }

        $cohorts = $cohortsQuery->limit(80)->get()->map(fn (ScheduledCourse $s) => [
            'id' => $s->id,
            'label' => trim(($s->course?->titulo ?? $s->course?->title ?? 'Curso').' · '.($s->identificador ?? "Cohorte #{$s->id}")),
            'category' => $s->category?->name ?? 'General',
        ])->values();

        $catalog = $this->service->getCatalog();
        $requestedKey = (string) $request->query('template', 'auto_aceptacion_guia');
        $validKeys = array_column($catalog, 'key');
        $selectedKey = in_array($requestedKey, $validKeys, true) ? $requestedKey : ($validKeys[0] ?? 'auto_aceptacion_guia');

        $requestedCohortId = $request->query('cohort_id') ? (int) $request->query('cohort_id') : null;
        if ($requestedCohortId && ! $isAdmin && ! $cohorts->contains('id', $requestedCohortId)) {
            $requestedCohortId = null;
        }
        $selectedCohortId = $requestedCohortId ?? ($cohorts->first()['id'] ?? null);

        $initialPreview = $this->service->renderPreview($selectedKey, $selectedCohortId, null, $user);

        return Inertia::render('Admin/Emails/Index', [
            'templates' => $catalog,
            'cohorts' => $cohorts,
            'selectedKey' => $selectedKey,
            'selectedCohortId' => $selectedCohortId,
            'initialPreview' => $initialPreview,
            'canEdit' => $canEdit,
            'routePrefix' => $isInstructorRoute ? '/instructor' : '/admin',
        ]);
    }

    public function preview(Request $request)
    {
        $validated = $request->validate([
            'key' => 'required|string',
            'cohort_id' => 'nullable|integer',
            'fields' => 'nullable|array',
        ]);

        $user = $request->user();
        $isAdmin = $user && method_exists($user, 'hasRole') && $user->hasRole('admin');
        $cohortId = $validated['cohort_id'] ?? null;

        if ($cohortId && ! $isAdmin) {
            $ownsCohort = ScheduledCourse::where('id', $cohortId)->where('user_id', $user?->id)->exists();
            if (! $ownsCohort) {
                abort(403, 'No tienes autorización para previsualizar esta cohorte.');
            }
        }

        $draftFields = ($isAdmin && is_array($validated['fields'] ?? null)) ? $validated['fields'] : null;
        $rendered = $this->service->renderPreview($validated['key'], $cohortId, $draftFields, $user);

        return response()->json($rendered);
    }

    public function update(Request $request, string $key)
    {
        $user = $request->user();
        if (! $user || ! method_exists($user, 'hasRole') || ! $user->hasRole('admin')) {
            abort(403, 'Solo los administradores pueden modificar las plantillas de correo.');
        }

        $defs = EmailTemplateService::definitions();
        if (! isset($defs[$key])) {
            abort(404, 'Plantilla no encontrada.');
        }

        $validated = $request->validate([
            'fields' => 'required|array',
            'fields.*' => 'nullable|string|max:5000',
        ]);

        $this->service->saveTemplate($key, $validated['fields'], $user->id);
        $this->service->syncToPredefinedCommunications([$key], $user->id);

        return back()->with('success', 'Plantilla de correo actualizada correctamente.');
    }

    public function reset(Request $request, string $key)
    {
        $user = $request->user();
        if (! $user || ! method_exists($user, 'hasRole') || ! $user->hasRole('admin')) {
            abort(403, 'Solo los administradores pueden restaurar las plantillas de correo.');
        }

        $defs = EmailTemplateService::definitions();
        if (! isset($defs[$key])) {
            abort(404, 'Plantilla no encontrada.');
        }

        $this->service->resetTemplate($key, $user->id);
        $this->service->syncToPredefinedCommunications([$key], $user->id);

        return back()->with('success', 'Plantilla restaurada a los valores por defecto.');
    }

    public function sendTest(Request $request, string $key)
    {
        $user = $request->user();
        if (! $user || empty($user->email)) {
            return back()->with('error', 'Tu cuenta no tiene un correo electrónico configurado.');
        }

        $validated = $request->validate([
            'cohort_id' => 'nullable|integer',
            'fields' => 'nullable|array',
        ]);

        $isAdmin = method_exists($user, 'hasRole') && $user->hasRole('admin');
        $cohortId = $validated['cohort_id'] ?? null;

        if ($cohortId && ! $isAdmin) {
            $ownsCohort = ScheduledCourse::where('id', $cohortId)->where('user_id', $user->id)->exists();
            if (! $ownsCohort) {
                abort(403, 'No tienes autorización para previsualizar esta cohorte.');
            }
        }

        $draftFields = ($isAdmin && is_array($validated['fields'] ?? null)) ? $validated['fields'] : null;

        $send = function () use ($key, $cohortId, $user): void {
            $mailable = $this->service->buildMailable($key, $cohortId, $user);
            $originalSubject = $mailable->envelope()->subject ?? 'Vista Previa Sapius';
            $mailable->subject('[VISTA PREVIA] '.$originalSubject);
            Mail::to($user->email)->send($mailable);
        };

        if ($draftFields !== null && $draftFields !== []) {
            $this->service->withDraftOverrides($key, $draftFields, $send);
        } else {
            $send();
        }

        return back()->with('success', "Correo de prueba enviado a {$user->email}.");
    }
}
