<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CohortDeliveryRound;
use App\Models\Course;
use App\Models\CourseDefaultSetting;
use App\Models\FileGuia;
use App\Models\ScheduledCourse;
use App\Models\ScheduledCourseMsiConfig;
use App\Models\ScheduledCourseSetting;
use App\Models\ShippingPackagePreset;
use App\Models\User;
use App\Services\CourseCategoryService;
use App\Services\MaterialDeliveryProvisionService;
use App\Services\OpenPayInstallmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;

class ScheduledCourseController extends Controller
{
    /**
     * Display listing of scheduled cohorts
     * Legacy URL: /admin/registro/programacion
     */
    public function index(Request $request)
    {
        $cursoId = $request->input('curso_id');
        $search = trim((string) $request->input('search', ''));
        $status = (string) $request->input('status', 'vigentes');
        $instructorId = $request->input('instructor_id');
        $modality = (string) $request->input('modality', '');
        $now = now();

        $query = ScheduledCourse::with(['course.category', 'category', 'instructor', 'fileGuia'])->withCount('enrollments');

        if (FileGuia::hasMetadataColumns()) {
            $query->with('fileGuia.uploader');
        }

        if (Schema::hasTable('course_default_settings')) {
            $query->with('course.defaultSetting');
        }

        if (Schema::hasTable('scheduled_course_msi_configs')) {
            $query->with('msiConfig');
        }

        if (Schema::hasTable('scheduled_course_settings')) {
            $query->with('setting');
        }

        if (Schema::hasTable('zoom_classes')) {
            $query->withCount('zoomClasses');
        }

        if ($cursoId) {
            $query->where('curso_id', $cursoId);
        }

        if ($instructorId) {
            $query->where('user_id', $instructorId);
        }

        if ($status === 'vigentes') {
            $query->where('activo', 'si')->where('fecha_fin', '>=', $now);
        } elseif ($status === 'expired') {
            $query->where('fecha_fin', '<', $now);
        } elseif ($status === 'active') {
            $query->where('activo', 'si');
        } elseif ($status === 'inactive') {
            $query->where('activo', 'no');
        } elseif ($status === 'review') {
            $hasCohortReview = Schema::hasTable('scheduled_course_settings') && Schema::hasColumn('scheduled_course_settings', 'is_in_review');
            $hasCourseReview = Schema::hasTable('course_default_settings') && Schema::hasColumn('course_default_settings', 'is_in_review');
            $query->where('activo', 'si')->where(function ($rq) use ($hasCohortReview, $hasCourseReview) {
                if ($hasCohortReview) {
                    $rq->orWhereHas('setting', fn ($sq) => $sq->where('is_in_review', true));
                }
                if ($hasCourseReview) {
                    $rq->orWhereHas('course.defaultSetting', fn ($cq) => $cq->where('is_in_review', true));
                }
            });
        }

        if (Schema::hasTable('scheduled_course_settings')) {
            if ($modality === 'asynchronous') {
                $query->whereHas('setting', fn ($q) => $q->where('modality', ScheduledCourseSetting::MODALITY_ASYNCHRONOUS));
            } elseif ($modality === 'synchronous') {
                $query->where(function ($q) {
                    $q->whereDoesntHave('setting')
                        ->orWhereHas('setting', fn ($sq) => $sq->where('modality', ScheduledCourseSetting::MODALITY_SYNCHRONOUS));
                });
            } elseif ($modality === 'physical_material') {
                $query->whereHas('setting', fn ($q) => $q->where('includes_physical_material', true));
            }
        }

        if ($search !== '') {
            $hasNombre = Schema::hasColumn('users', 'nombre');
            $hasApellido = Schema::hasColumn('users', 'apellido');
            $hasName = Schema::hasColumn('users', 'name');
            $like = '%'.$search.'%';

            $query->where(function ($q) use ($search, $like, $hasNombre, $hasApellido, $hasName) {
                $q->where('identificador', 'like', $like)
                    ->orWhereHas('course', function ($cq) use ($like) {
                        $cq->where('titulo', 'like', $like);
                    })
                    ->orWhereHas('instructor', function ($uq) use ($like, $hasNombre, $hasApellido, $hasName) {
                        $uq->where(function ($sub) use ($like, $hasNombre, $hasApellido, $hasName) {
                            $sub->where('email', 'like', $like);
                            if ($hasNombre) {
                                $sub->orWhere('nombre', 'like', $like);
                            }
                            if ($hasApellido) {
                                $sub->orWhere('apellido', 'like', $like);
                            }
                            if ($hasName) {
                                $sub->orWhere('name', 'like', $like);
                            }
                        });
                    });

                if (ctype_digit($search)) {
                    $q->orWhere('id', (int) $search);
                }
            });
        }

        $installmentService = app(OpenPayInstallmentService::class);
        $schedules = $query->orderBy('id', 'desc')->paginate(15)->withQueryString()->through(function ($s) use ($now, $installmentService) {
            $isExpired = $s->fecha_fin ? $s->fecha_fin->lt($now) : false;
            $msiConfig = $s->relationLoaded('msiConfig') ? $s->msiConfig : null;
            $settingModel = $s->relationLoaded('setting') ? $s->getRelation('setting') : null;
            $resolvedSetting = $s->resolvedSetting();
            $categoryName = $s->course?->category?->name
                ?? $s->category?->name
                ?? CourseCategoryService::getCategoryForCourse($s->curso_id)?->name;
            $isGuidesCategory = $this->isGuidesCategoryName($categoryName);
            $guiaModel = $s->relationLoaded('fileGuia') ? $s->getRelation('fileGuia') : null;

            return [
                'id' => $s->id,
                'course_id' => $s->curso_id,
                'course_title' => $s->course ? $s->course->title : 'Sin curso asignado',
                'course_image' => $s->course ? $s->course->image : null,
                'course_category_name' => $categoryName,
                'is_guides_category' => $isGuidesCategory,
                'guia_info' => $guiaModel ? $guiaModel->toAdminPayload() : null,
                'internal_id' => $s->identificador,
                'instructor_name' => $s->instructor ? $s->instructor->name : 'No asignado',
                'start_date' => $s->fecha_inicio ? $s->fecha_inicio->format('d/m/Y') : null,
                'end_date' => $s->fecha_fin ? $s->fecha_fin->format('d/m/Y') : null,
                'fecha_inicio_venta' => $s->fecha_inicio_venta ? $s->fecha_inicio_venta->format('Y-m-d') : null,
                'fecha_fin_venta' => $s->fecha_fin_venta ? $s->fecha_fin_venta->format('Y-m-d') : null,
                'price' => $s->precio,
                'students_count' => $s->enrollments_count,
                'zoom_classes_count' => (int) ($s->zoom_classes_count ?? 0),
                'is_active' => $s->activo === 'si',
                'is_expired' => $isExpired,
                'msi_enabled' => (bool) ($msiConfig?->enabled ?? false),
                'msi_months' => $installmentService->normalizeMonths($msiConfig?->allowed_months ?? []),
                'msi_allow_with_coupons' => (bool) ($msiConfig?->allow_with_coupons ?? true),
                'modality' => $resolvedSetting['modality'],
                'is_in_review' => $resolvedSetting['is_in_review'],
                'cohort_in_review' => (bool) ($settingModel?->is_in_review ?? false),
                'course_in_review' => (bool) ($s->course?->isInReview() ?? false),
                'is_asynchronous' => $resolvedSetting['is_asynchronous'],
                'has_zoom_advisories' => $resolvedSetting['has_zoom_advisories'],
                'includes_physical_material' => $resolvedSetting['includes_physical_material'],
                'shipping_payment_mode' => $resolvedSetting['shipping_payment_mode'],
                'shipping_max_covered_amount' => $resolvedSetting['shipping_max_covered_amount'],
                'physical_material_notes' => $resolvedSetting['physical_material_notes'],
                'default_package_preset_id' => $settingModel?->default_package_preset_id,
                'allowed_delivery_modes' => $settingModel?->allowed_delivery_modes ?? 'both',
                'delivery_rounds' => Schema::hasTable('cohort_delivery_rounds')
                    ? $s->deliveryRounds()->where('is_active', true)->get()->values()
                    : [],
            ];
        });

        $courses = Course::with('category')
            ->where(function ($q) {
                $q->where('activo', 'si')->orWhereHas('scheduledCourses');
            })
            ->orderBy('titulo', 'asc')
            ->select('id', 'titulo')
            ->get()
            ->map(function ($c) {
                $categoryName = $c->category?->name
                    ?? CourseCategoryService::getCategoryForCourse($c->id)?->name;

                return [
                    'id' => $c->id,
                    'title' => $c->titulo,
                    'category_name' => $categoryName,
                    'is_guides_category' => $this->isGuidesCategoryName($categoryName),
                ];
            });

        $instructors = User::where('activo', 'si')
            ->whereHas('roles', function ($q) {
                $q->where('roles.slug', 'instructor');
            })
            ->orderBy('nombre')
            ->orderBy('apellido')
            ->get()
            ->map(fn ($u) => [
                'id' => $u->id,
                'name' => trim(($u->nombre ?? $u->first_name ?? '').' '.($u->apellido ?? $u->last_name ?? '')) ?: ($u->name ?: $u->email),
            ])
            ->values();

        return Inertia::render('Admin/Schedules/Index', [
            'schedules' => $schedules,
            'courses' => $courses,
            'instructors' => $instructors,
            'selectedCourseId' => $cursoId ? (int) $cursoId : null,
            'globalMsiEnabled' => (bool) config('openpay.msi_enabled', true),
            'packagePresets' => Schema::hasTable('shipping_package_presets')
                ? ShippingPackagePreset::query()->where('is_active', true)->orderBy('name')->get()
                : [],
            'courseDefaults' => Schema::hasTable('course_default_settings')
                ? CourseDefaultSetting::query()->get()->keyBy('curso_id')
                : [],
            'filters' => [
                'search' => $search,
                'curso_id' => $cursoId ? (int) $cursoId : null,
                'status' => in_array($status, ['vigentes', 'expired', 'all', 'active', 'inactive', 'review'], true) ? $status : 'vigentes',
                'instructor_id' => $instructorId ? (int) $instructorId : null,
                'modality' => in_array($modality, ['synchronous', 'asynchronous', 'physical_material'], true) ? $modality : '',
            ],
        ]);
    }

    public function store(Request $request, ?Course $course = null)
    {
        $courseId = $course ? $course->id : $request->input('course_id');

        $validated = $request->validate([
            'course_id' => $course ? 'nullable' : 'required|exists:cursos,id',
            'instructor_id' => 'required|exists:users,id',
            'category_id' => 'nullable|exists:categories,id',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'fecha_inicio_venta' => 'nullable|date',
            'fecha_fin_venta' => 'nullable|date|after_or_equal:fecha_inicio_venta',
            'sale_start_date' => 'nullable|date',
            'sale_end_date' => 'nullable|date',
            'price' => 'required|numeric|min:0',
            'internal_id' => 'nullable|string|max:255',
            'is_active' => 'nullable|boolean',
            'guia_file' => 'nullable|file|mimes:pdf|max:51200',
            'msi_enabled' => 'nullable|boolean',
            'msi_months' => 'nullable|array',
            'msi_months.*' => 'integer|in:3,6,9,12',
            'msi_allow_with_coupons' => 'nullable|boolean',
            'modality' => 'nullable|in:synchronous,asynchronous',
            'has_zoom_advisories' => 'nullable|boolean',
            'includes_physical_material' => 'nullable|boolean',
            'shipping_payment_mode' => 'nullable|in:included,student_pays,capped',
            'shipping_max_covered_amount' => 'nullable|numeric|min:0',
            'physical_material_notes' => 'nullable|string|max:255',
        ]);

        $installmentService = app(OpenPayInstallmentService::class);
        $normalizedMsiMonths = $installmentService->normalizeMonths($request->input('msi_months', []));
        if ($request->boolean('msi_enabled') && $normalizedMsiMonths === []) {
            return redirect()->back()
                ->withErrors(['msi_months' => 'Selecciona al menos un plazo de Meses Sin Intereses.'])
                ->withInput();
        }

        $resolvedCategoryId = $validated['category_id']
            ?? CourseCategoryService::getCategoryIdForCourse((int) $courseId)
            ?? ScheduledCourse::where('curso_id', $courseId)->whereNotNull('category_id')->value('category_id');

        $saleStart = $validated['fecha_inicio_venta'] ?? $validated['sale_start_date'] ?? null;
        $saleEnd = $validated['fecha_fin_venta'] ?? $validated['sale_end_date'] ?? null;

        DB::transaction(function () use ($request, $validated, $courseId, $resolvedCategoryId, $saleStart, $saleEnd, $normalizedMsiMonths) {
            $schedule = ScheduledCourse::create([
                'curso_id' => $courseId,
                'category_id' => $resolvedCategoryId,
                'user_id' => $validated['instructor_id'],
                'fecha_inicio' => $validated['start_date'],
                'fecha_fin' => $validated['end_date'],
                'fecha_inicio_venta' => $saleStart,
                'fecha_fin_venta' => $saleEnd,
                'precio' => $validated['price'],
                'identificador' => $validated['internal_id'] ?? null,
                'activo' => ($request->input('is_active', true)) ? 'si' : 'no',
            ]);

            $this->storeGuiaFileIfPresent($request, $schedule);
            $this->syncMsiConfig($request, $schedule, $normalizedMsiMonths);
            $this->syncCourseSetting($request, $schedule);
        });

        return redirect()->back()->with('success', 'Programación de cohorte creada correctamente.');
    }

    public function update(Request $request, ScheduledCourse $schedule)
    {
        $validated = $request->validate([
            'instructor_id' => 'required|exists:users,id',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'fecha_inicio_venta' => 'nullable|date',
            'fecha_fin_venta' => 'nullable|date|after_or_equal:fecha_inicio_venta',
            'sale_start_date' => 'nullable|date',
            'sale_end_date' => 'nullable|date',
            'price' => 'required|numeric|min:0',
            'internal_id' => 'nullable|string|max:255',
            'is_active' => 'nullable|boolean',
            'guia_file' => 'nullable|file|mimes:pdf|max:51200',
            'msi_enabled' => 'nullable|boolean',
            'msi_months' => 'nullable|array',
            'msi_months.*' => 'integer|in:3,6,9,12',
            'msi_allow_with_coupons' => 'nullable|boolean',
            'modality' => 'nullable|in:synchronous,asynchronous',
            'has_zoom_advisories' => 'nullable|boolean',
            'includes_physical_material' => 'nullable|boolean',
            'shipping_payment_mode' => 'nullable|in:included,student_pays,capped',
            'shipping_max_covered_amount' => 'nullable|numeric|min:0',
            'physical_material_notes' => 'nullable|string|max:255',
        ]);

        $installmentService = app(OpenPayInstallmentService::class);
        $normalizedMsiMonths = $installmentService->normalizeMonths($request->input('msi_months', []));
        if ($request->boolean('msi_enabled') && $normalizedMsiMonths === []) {
            return redirect()->back()
                ->withErrors(['msi_months' => 'Selecciona al menos un plazo de Meses Sin Intereses.'])
                ->withInput();
        }

        DB::transaction(function () use ($request, $validated, $schedule, $normalizedMsiMonths) {
            $updateData = [
                'user_id' => $validated['instructor_id'],
                'fecha_inicio' => $validated['start_date'],
                'fecha_fin' => $validated['end_date'],
                'precio' => $validated['price'],
                'identificador' => $validated['internal_id'] ?? null,
            ];

            if ($request->hasAny(['fecha_inicio_venta', 'sale_start_date'])) {
                $updateData['fecha_inicio_venta'] = $validated['fecha_inicio_venta'] ?? $validated['sale_start_date'] ?? null;
            }

            if ($request->hasAny(['fecha_fin_venta', 'sale_end_date'])) {
                $updateData['fecha_fin_venta'] = $validated['fecha_fin_venta'] ?? $validated['sale_end_date'] ?? null;
            }

            if ($request->has('is_active')) {
                $updateData['activo'] = $request->boolean('is_active') ? 'si' : 'no';
            }

            $schedule->update($updateData);
            $this->storeGuiaFileIfPresent($request, $schedule);
            if ($request->hasAny(['msi_enabled', 'msi_months', 'msi_allow_with_coupons'])) {
                $this->syncMsiConfig($request, $schedule, $normalizedMsiMonths);
            }
            if ($request->hasAny([
                'modality',
                'has_zoom_advisories',
                'includes_physical_material',
                'shipping_payment_mode',
                'shipping_max_covered_amount',
                'physical_material_notes',
                'default_package_preset_id',
                'allowed_delivery_modes',
                'delivery_rounds',
            ])) {
                $this->syncCourseSetting($request, $schedule);
            }
        });

        return redirect()->back()->with('success', 'Programación actualizada exitosamente.');
    }

    public function destroy(ScheduledCourse $schedule)
    {
        $schedule->activo = 'no';
        $schedule->save();

        return redirect()->back()->with('success', 'Programación desactivada correctamente.');
    }

    public function toggle(ScheduledCourse $schedule)
    {
        $schedule->activo = ($schedule->activo === 'si') ? 'no' : 'si';
        $schedule->save();

        $status = ($schedule->activo === 'si') ? 'activada' : 'desactivada';

        return redirect()->back()->with('success', "Cohorte {$status} correctamente.");
    }

    public function toggleReview(ScheduledCourse $schedule)
    {
        if (! Schema::hasTable('scheduled_course_settings') || ! Schema::hasColumn('scheduled_course_settings', 'is_in_review')) {
            return redirect()->back()->with('error', 'La columna de modo revisión no está disponible.');
        }

        $current = (bool) ScheduledCourseSetting::where('curso_programado_id', $schedule->id)->value('is_in_review');
        $next = ! $current;

        ScheduledCourseSetting::updateOrCreate(
            ['curso_programado_id' => $schedule->id],
            ['is_in_review' => $next]
        );

        if ($next && $schedule->activo !== 'si') {
            $schedule->activo = 'si';
            $schedule->save();
        }

        $message = $next
            ? 'Cohorte puesta en modo revisión (visible solo para alumnos inscritos).'
            : 'Modo revisión desactivado en la cohorte.';

        return redirect()->back()->with('success', $message);
    }

    public function updateMsi(Request $request, ScheduledCourse $schedule)
    {
        $request->validate([
            'msi_enabled' => 'required|boolean',
            'msi_months' => 'nullable|array',
            'msi_months.*' => 'integer|in:3,6,9,12',
            'msi_allow_with_coupons' => 'nullable|boolean',
            'modality' => 'nullable|in:synchronous,asynchronous',
            'has_zoom_advisories' => 'nullable|boolean',
            'includes_physical_material' => 'nullable|boolean',
            'shipping_payment_mode' => 'nullable|in:included,student_pays,capped',
            'shipping_max_covered_amount' => 'nullable|numeric|min:0',
            'physical_material_notes' => 'nullable|string|max:255',
        ]);

        $installmentService = app(OpenPayInstallmentService::class);
        $normalizedMsiMonths = $installmentService->normalizeMonths($request->input('msi_months', []));

        if ($request->boolean('msi_enabled') && $normalizedMsiMonths === []) {
            return redirect()->back()
                ->withErrors(['msi_months' => 'Selecciona al menos un plazo de Meses Sin Intereses.'])
                ->withInput();
        }

        $this->syncMsiConfig($request, $schedule, $normalizedMsiMonths);

        return redirect()->back()->with('success', 'Configuración de Meses Sin Intereses actualizada.');
    }

    public function updateSettings(Request $request, ScheduledCourse $schedule)
    {
        $request->validate([
            'modality' => 'required|in:synchronous,asynchronous',
            'includes_physical_material' => 'required|boolean',
            'shipping_payment_mode' => 'nullable|in:included,student_pays,capped',
            'shipping_max_covered_amount' => 'nullable|numeric|min:0',
            'physical_material_notes' => 'nullable|string|max:255',
            'guia_file' => 'nullable|file|mimes:pdf|max:51200',
        ]);

        DB::transaction(function () use ($request, $schedule) {
            $this->syncCourseSetting($request, $schedule);
            $this->storeGuiaFileIfPresent($request, $schedule);
        });

        return redirect()->back()->with('success', 'Configuración de modalidad, material y guía actualizada.');
    }

    public function previewGuia(ScheduledCourse $schedule)
    {
        $fileGuia = FileGuia::where('curso_programado_id', $schedule->id)->first();
        if (! $fileGuia || ! $fileGuia->url) {
            abort(404, 'Esta cohorte no tiene una guía PDF cargada.');
        }

        $resolved = $fileGuia->resolveDiskPath();
        if (! $resolved) {
            abort(404, 'El archivo físico de la guía no fue encontrado en el servidor.');
        }

        $rawName = $fileGuia->original_name ?: "guia-cohorte-{$schedule->id}.pdf";
        if (! str_ends_with(strtolower($rawName), '.pdf')) {
            $rawName .= '.pdf';
        }
        $asciiName = preg_replace('/[^A-Za-z0-9._\- ]+/', '_', Str::ascii($rawName)) ?: "guia-cohorte-{$schedule->id}.pdf";

        return response()->file($resolved, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$asciiName.'"; filename*=UTF-8\'\''.rawurlencode($rawName),
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroyGuia(ScheduledCourse $schedule)
    {
        $fileGuia = FileGuia::where('curso_programado_id', $schedule->id)->first();
        if (! $fileGuia) {
            return redirect()->back()->with('error', 'Esta cohorte no tiene una guía PDF asignada.');
        }

        $oldUrl = (string) $fileGuia->url;
        $oldId = (int) $fileGuia->id;

        DB::transaction(function () use ($fileGuia, $oldUrl, $oldId) {
            $fileGuia->delete();

            // Eliminar el PDF del disco solo tras confirmar el commit y si nadie más lo usa.
            DB::afterCommit(function () use ($oldUrl, $oldId) {
                FileGuia::deleteFileIfUnreferenced($oldUrl, $oldId);
            });
        });

        return redirect()->back()->with('success', 'Guía PDF eliminada de esta cohorte.');
    }

    protected function syncCourseSetting(Request $request, ScheduledCourse $schedule): void
    {
        if (! Schema::hasTable('scheduled_course_settings')) {
            return;
        }

        $courseDefault = (! $schedule->setting()->exists() && Schema::hasTable('course_default_settings'))
            ? CourseDefaultSetting::where('curso_id', $schedule->curso_id)->first()
            : null;

        $modality = (string) ($request->has('modality')
            ? $request->input('modality')
            : ($courseDefault?->default_modality ?: ScheduledCourseSetting::MODALITY_SYNCHRONOUS));
        $hasZoom = $modality === ScheduledCourseSetting::MODALITY_ASYNCHRONOUS
            ? false
            : ($request->has('has_zoom_advisories') ? $request->boolean('has_zoom_advisories') : true);

        $includesPhysical = $request->has('includes_physical_material')
            ? $request->boolean('includes_physical_material')
            : (bool) ($courseDefault?->default_includes_physical_material ?? false);
        $shippingMode = (string) ($request->has('shipping_payment_mode')
            ? $request->input('shipping_payment_mode')
            : ($courseDefault?->default_shipping_payment_mode ?: ScheduledCourseSetting::SHIPPING_INCLUDED));
        $maxCovered = $shippingMode === ScheduledCourseSetting::SHIPPING_CAPPED
            ? ($request->has('shipping_max_covered_amount')
                ? $request->input('shipping_max_covered_amount')
                : $courseDefault?->default_shipping_max_covered_amount)
            : null;
        $notes = $request->has('physical_material_notes')
            ? $request->input('physical_material_notes')
            : $courseDefault?->default_physical_material_notes;

        $payload = [
            'modality' => $modality,
            'has_zoom_advisories' => $hasZoom,
            'includes_physical_material' => $includesPhysical,
            'shipping_payment_mode' => $shippingMode,
            'shipping_max_covered_amount' => $maxCovered !== null && $maxCovered !== '' ? (float) $maxCovered : null,
            'physical_material_notes' => $includesPhysical
                ? (filled($notes) ? trim((string) $notes) : null)
                : null,
        ];

        if (Schema::hasColumn('scheduled_course_settings', 'is_in_review')) {
            if ($request->has('is_in_review')) {
                $payload['is_in_review'] = $request->boolean('is_in_review');
            } elseif (! $schedule->setting()->exists()) {
                $payload['is_in_review'] = (bool) ($courseDefault?->is_in_review ?? $schedule->course?->isInReview() ?? false);
            }
        }

        if (Schema::hasColumn('scheduled_course_settings', 'default_package_preset_id')) {
            $payload['default_package_preset_id'] = $request->has('default_package_preset_id')
                ? ($request->input('default_package_preset_id') ?: null)
                : ($courseDefault?->default_package_preset_id ?: null);
        }
        if (Schema::hasColumn('scheduled_course_settings', 'allowed_delivery_modes')) {
            $payload['allowed_delivery_modes'] = (string) ($request->has('allowed_delivery_modes')
                ? $request->input('allowed_delivery_modes')
                : ($courseDefault?->allowed_delivery_modes ?: 'both'));
        }

        ScheduledCourseSetting::updateOrCreate(
            ['curso_programado_id' => $schedule->id],
            $payload
        );

        $this->syncDeliveryRounds($request, $schedule, $includesPhysical);

        if ($includesPhysical) {
            app(MaterialDeliveryProvisionService::class)->provisionForCohort($schedule->fresh(['setting']));
        }
    }

    protected function syncDeliveryRounds(Request $request, ScheduledCourse $schedule, bool $includesPhysical): void
    {
        if (! Schema::hasTable('cohort_delivery_rounds') || ! $includesPhysical) {
            return;
        }

        $rounds = $request->input('delivery_rounds');
        if (! is_array($rounds) || empty($rounds)) {
            app(MaterialDeliveryProvisionService::class)->ensureDefaultRound($schedule);

            return;
        }

        $keptIds = [];
        foreach (array_values($rounds) as $idx => $roundData) {
            if (! is_array($roundData)) {
                continue;
            }
            $roundId = ! empty($roundData['id']) ? (int) $roundData['id'] : null;
            $attributes = [
                'curso_programado_id' => $schedule->id,
                'round_number' => (int) ($roundData['round_number'] ?? ($idx + 1)),
                'title' => trim((string) ($roundData['title'] ?? ('Entrega '.($idx + 1)))),
                'package_preset_id' => ! empty($roundData['package_preset_id']) ? (int) $roundData['package_preset_id'] : null,
                'confirmation_deadline' => ! empty($roundData['confirmation_deadline']) ? $roundData['confirmation_deadline'] : null,
                'planned_shipping_date' => ! empty($roundData['planned_shipping_date']) ? $roundData['planned_shipping_date'] : null,
                'planned_classroom_date' => ! empty($roundData['planned_classroom_date']) ? $roundData['planned_classroom_date'] : null,
                'classroom_time_window' => ! empty($roundData['classroom_time_window']) ? trim((string) $roundData['classroom_time_window']) : null,
                'classroom_location' => ! empty($roundData['classroom_location']) ? trim((string) $roundData['classroom_location']) : null,
                'is_active' => true,
            ];
            if (Schema::hasColumn('cohort_delivery_rounds', 'tracking_available_date')) {
                $attributes['tracking_available_date'] = ! empty($roundData['tracking_available_date']) ? $roundData['tracking_available_date'] : null;
            }
            if (Schema::hasColumn('cohort_delivery_rounds', 'auto_pickup_date')) {
                $attributes['auto_pickup_date'] = ! empty($roundData['auto_pickup_date']) ? $roundData['auto_pickup_date'] : null;
            }

            if ($roundId) {
                $existing = CohortDeliveryRound::query()
                    ->where('id', $roundId)
                    ->where('curso_programado_id', $schedule->id)
                    ->first();
                if ($existing) {
                    $existing->update($attributes);
                    $keptIds[] = $existing->id;

                    continue;
                }
            }

            $created = CohortDeliveryRound::query()->create($attributes);
            $keptIds[] = $created->id;
        }

        if (! empty($keptIds)) {
            CohortDeliveryRound::query()
                ->where('curso_programado_id', $schedule->id)
                ->whereNotIn('id', $keptIds)
                ->update(['is_active' => false]);
        }
    }

    /**
     * @param  array<int, int>  $normalizedMsiMonths
     */
    protected function syncMsiConfig(Request $request, ScheduledCourse $schedule, array $normalizedMsiMonths): void
    {
        if (! Schema::hasTable('scheduled_course_msi_configs')) {
            return;
        }

        ScheduledCourseMsiConfig::updateOrCreate(
            ['curso_programado_id' => $schedule->id],
            [
                'enabled' => $request->boolean('msi_enabled'),
                'allowed_months' => $normalizedMsiMonths,
                'allow_with_coupons' => $request->has('msi_allow_with_coupons')
                    ? $request->boolean('msi_allow_with_coupons')
                    : true,
            ]
        );
    }

    protected function storeGuiaFileIfPresent(Request $request, ScheduledCourse $schedule): void
    {
        if (! $request->hasFile('guia_file')) {
            return;
        }

        $file = $request->file('guia_file');
        $destDir = storage_path('app/files/medias');
        if (! is_dir($destDir)) {
            mkdir($destDir, 0750, true);
        }

        // Capturar metadatos antes de move() porque el archivo temporal se elimina al moverlo.
        $originalName = Str::limit(trim((string) $file->getClientOriginalName()), 250, '');
        $sizeBytes = $file->getSize();
        $filename = Str::random(40).'.'.strtolower($file->getClientOriginalExtension() ?: 'pdf');
        $file->move($destDir, $filename);

        $existing = FileGuia::where('curso_programado_id', $schedule->id)->first();
        $previousUrl = $existing?->url;

        $payload = ['url' => basename($filename)];
        if (FileGuia::hasMetadataColumns()) {
            $payload['original_name'] = $originalName !== '' ? $originalName : null;
            $payload['size_bytes'] = $sizeBytes !== false ? (int) $sizeBytes : null;
            $payload['uploaded_by'] = $request->user()?->id;
        }

        $guia = FileGuia::updateOrCreate(
            ['curso_programado_id' => $schedule->id],
            $payload
        );

        if ($previousUrl && $previousUrl !== $guia->url) {
            $guiaId = (int) $guia->id;
            DB::afterCommit(function () use ($previousUrl, $guiaId) {
                FileGuia::deleteFileIfUnreferenced($previousUrl, $guiaId);
            });
        }
    }

    protected function isGuidesCategoryName(?string $categoryName): bool
    {
        if (! $categoryName) {
            return false;
        }

        $normalized = Str::of($categoryName)->ascii()->lower()->toString();

        return str_contains($normalized, 'guia');
    }
}
