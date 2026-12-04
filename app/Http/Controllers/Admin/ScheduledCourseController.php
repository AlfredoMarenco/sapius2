<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\FileGuia;
use App\Models\ScheduledCourse;
use App\Models\ScheduledCourseMsiConfig;
use App\Models\User;
use App\Services\CourseCategoryService;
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
        $now = now();

        $query = ScheduledCourse::with(['course', 'instructor'])->withCount('enrollments');

        if (Schema::hasTable('scheduled_course_msi_configs')) {
            $query->with('msiConfig');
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

            return [
                'id' => $s->id,
                'course_id' => $s->curso_id,
                'course_title' => $s->course ? $s->course->title : 'Sin curso asignado',
                'course_image' => $s->course ? $s->course->image : null,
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
            ];
        });

        $courses = Course::where(function ($q) {
            $q->where('activo', 'si')->orWhereHas('scheduledCourses');
        })
            ->orderBy('titulo', 'asc')
            ->select('id', 'titulo')
            ->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'title' => $c->titulo,
            ]);

        $instructors = User::whereHas('roles', function ($q) {
            $q->whereIn('slug', ['admin', 'instructor']);
        })->get()->map(fn ($u) => [
            'id' => $u->id,
            'name' => $u->name ?: ($u->nombre_completo ?: $u->email),
        ])->sortBy('name')->values();

        return Inertia::render('Admin/Schedules/Index', [
            'schedules' => $schedules,
            'courses' => $courses,
            'instructors' => $instructors,
            'selectedCourseId' => $cursoId ? (int) $cursoId : null,
            'globalMsiEnabled' => (bool) config('openpay.msi_enabled', true),
            'filters' => [
                'search' => $search,
                'curso_id' => $cursoId ? (int) $cursoId : null,
                'status' => in_array($status, ['vigentes', 'expired', 'all', 'active', 'inactive'], true) ? $status : 'vigentes',
                'instructor_id' => $instructorId ? (int) $instructorId : null,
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
            'internal_id' => 'nullable|string|max:50',
            'is_active' => 'boolean',
            'guia_file' => 'nullable|file|mimes:pdf|max:51200',
            'msi_enabled' => 'nullable|boolean',
            'msi_months' => 'nullable|array',
            'msi_months.*' => 'integer|in:3,6,9,12',
            'msi_allow_with_coupons' => 'nullable|boolean',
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

        DB::transaction(function () use ($request, $validated, $courseId, $resolvedCategoryId, $saleStart, $saleEnd) {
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
            'internal_id' => 'nullable|string|max:50',
            'guia_file' => 'nullable|file|mimes:pdf|max:51200',
            'msi_enabled' => 'nullable|boolean',
            'msi_months' => 'nullable|array',
            'msi_months.*' => 'integer|in:3,6,9,12',
            'msi_allow_with_coupons' => 'nullable|boolean',
        ]);

        $installmentService = app(OpenPayInstallmentService::class);
        $normalizedMsiMonths = $installmentService->normalizeMonths($request->input('msi_months', []));
        if ($request->boolean('msi_enabled') && $normalizedMsiMonths === []) {
            return redirect()->back()
                ->withErrors(['msi_months' => 'Selecciona al menos un plazo de Meses Sin Intereses.'])
                ->withInput();
        }

        DB::transaction(function () use ($request, $validated, $schedule) {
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

            $schedule->update($updateData);
            $this->storeGuiaFileIfPresent($request, $schedule);
            if ($request->hasAny(['msi_enabled', 'msi_months', 'msi_allow_with_coupons'])) {
                $this->syncMsiConfig($request, $schedule, $normalizedMsiMonths);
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

    public function updateMsi(Request $request, ScheduledCourse $schedule)
    {
        $request->validate([
            'msi_enabled' => 'required|boolean',
            'msi_months' => 'nullable|array',
            'msi_months.*' => 'integer|in:3,6,9,12',
            'msi_allow_with_coupons' => 'nullable|boolean',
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

        $filename = Str::random(40).'.'.strtolower($file->getClientOriginalExtension() ?: 'pdf');
        $file->move($destDir, $filename);

        FileGuia::updateOrCreate(
            ['curso_programado_id' => $schedule->id],
            ['url' => basename($filename)]
        );
    }
}
