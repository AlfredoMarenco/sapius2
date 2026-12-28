<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\Homework;
use App\Models\InteractivePdfAnswer;
use App\Models\Lesson;
use App\Models\LessonUnlock;
use App\Models\Module;
use App\Models\ScheduledCourse;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class AcademicTrackingController extends Controller
{
    /**
     * Display student homework submissions for a cohort
     * Legacy URL: GET /admin/curso/homework-tracking/{curso_programado_id}/{user_id}
     */
    public function homework($curso_programado_id, $user_id)
    {
        $cohort = ScheduledCourse::with('course')->findOrFail($curso_programado_id);
        $student = User::findOrFail($user_id);

        $modules = Module::with(['lessons'])
            ->where('curso_id', $cohort->curso_id)
            ->where('activo', 'si')
            ->orderBy('posicion', 'asc')
            ->get()
            ->map(function ($mod) {
                return [
                    'id' => $mod->id,
                    'title' => $mod->title,
                    'lessons' => $mod->lessons ? $mod->lessons->where('activo', 'si')->map(function ($l) {
                        return [
                            'id' => $l->id,
                            'title' => $l->title,
                            'homework_title' => $l->homework_title ?? ('Tarea: '.$l->title),
                            'homework_points' => $l->homework_points !== null ? (int) $l->homework_points : null,
                        ];
                    })->values() : [],
                ];
            });

        // Tareas entregadas por el alumno
        $homeworks = DB::table('homework')
            ->where('user_id', $user_id)
            ->get()
            ->map(function ($hw) {
                $hw->has_file = ! empty($hw->file_path) && Storage::disk('local')->exists($hw->file_path);

                return $hw;
            })
            ->keyBy('leccion_id');

        // Desbloqueos manuales
        $unlocks = LessonUnlock::where('user_id', $user_id)
            ->where('curso_programado_id', $curso_programado_id)
            ->get()
            ->keyBy('leccion_id');

        return Inertia::render('Admin/Tracking/HomeworkTracking', [
            'cohort' => [
                'id' => $cohort->id,
                'internal_id' => $cohort->identificador,
                'course_title' => $cohort->course ? $cohort->course->title : 'Curso',
            ],
            'student' => [
                'id' => $student->id,
                'name' => $student->name ?? $student->email,
                'email' => $student->email,
            ],
            'modules' => $modules,
            'homeworks' => $homeworks,
            'unlocks' => $unlocks,
        ]);
    }

    /**
     * Display student course progress and lessons completion
     * Legacy URL: GET /admin/curso/progress/{curso_programado_id}/{user_id}
     */
    public function progress($curso_programado_id, $user_id)
    {
        $cohort = ScheduledCourse::with('course')->findOrFail($curso_programado_id);
        $student = User::findOrFail($user_id);

        $enrollment = Enrollment::where('user_id', $user_id)
            ->where('curso_programado_id', $curso_programado_id)
            ->first();

        // Lecciones completadas por el alumno en esta cohorte
        $completedLessons = DB::table('leccion_user')
            ->where('user_id', $user_id)
            ->where('curso_programado_id', $curso_programado_id)
            ->pluck('leccion_id')
            ->toArray();

        // Exámenes presentados en esta inscripción
        $exams = $enrollment ? Exam::where('inscripcion_id', $enrollment->id)->get()->keyBy('prueba_id')->map(function ($e) {
            return [
                'id' => $e->id,
                'calificacion' => $e->score,
                'finalizado' => $e->status,
                'feedback_enabled' => $e->feedback_enabled,
            ];
        }) : collect([]);

        // Tareas entregadas
        $homeworks = DB::table('homework')
            ->where('user_id', $user_id)
            ->get()
            ->keyBy('leccion_id');

        // Desbloqueos de lecciones
        $unlocks = LessonUnlock::where('user_id', $user_id)
            ->where('curso_programado_id', $curso_programado_id)
            ->get()
            ->keyBy('leccion_id')
            ->map(function ($u) {
                return [
                    'until_date' => $u->until_date ? $u->until_date->format('d/m/Y H:i') : null,
                ];
            });

        // Árbol de módulos y lecciones
        $modulesRaw = Module::with(['lessons.quizzes', 'lessons.interactivePdfs', 'quizzes', 'interactivePdfs'])
            ->where('curso_id', $cohort->curso_id)
            ->where('activo', 'si')
            ->orderBy('posicion', 'asc')
            ->get();

        $allPdfIds = collect();
        foreach ($modulesRaw as $mod) {
            foreach ($mod->interactivePdfs ?? [] as $pdf) {
                $allPdfIds->push($pdf->id);
            }
            foreach ($mod->lessons ?? [] as $lesson) {
                foreach ($lesson->interactivePdfs ?? [] as $pdf) {
                    $allPdfIds->push($pdf->id);
                }
            }
        }

        $pdfAnswers = $allPdfIds->isNotEmpty()
            ? InteractivePdfAnswer::where('user_id', $user_id)
                ->whereIn('material_pdf_id', $allPdfIds->unique()->values()->all())
                ->get()
                ->keyBy('material_pdf_id')
            : collect();

        $mapPdf = function ($pdf) use ($pdfAnswers) {
            $ans = $pdfAnswers->get($pdf->id);

            return [
                'id' => $pdf->id,
                'title' => $pdf->titulo ?: 'PDF Interactivo',
                'answered' => (bool) $ans,
                'updated_at' => $ans && $ans->updated_at ? $ans->updated_at->format('d/m/Y H:i') : null,
            ];
        };

        $modules = $modulesRaw->map(function ($mod) use ($mapPdf) {
            return [
                'id' => $mod->id,
                'title' => $mod->title,
                'quizzes' => $mod->quizzes ? $mod->quizzes->map(fn ($q) => ['id' => $q->id, 'title' => $q->title]) : [],
                'interactive_pdfs' => $mod->interactivePdfs ? $mod->interactivePdfs->map($mapPdf)->values() : [],
                'lessons' => $mod->lessons ? $mod->lessons->where('activo', 'si')->map(function ($l) use ($mapPdf) {
                    return [
                        'id' => $l->id,
                        'title' => $l->title,
                        'quizzes' => $l->quizzes ? $l->quizzes->map(fn ($q) => ['id' => $q->id, 'title' => $q->title]) : [],
                        'interactive_pdfs' => $l->interactivePdfs ? $l->interactivePdfs->map($mapPdf)->values() : [],
                    ];
                })->values() : [],
            ];
        });

        return Inertia::render('Admin/Tracking/StudentProgress', [
            'cohort' => [
                'id' => $cohort->id,
                'internal_id' => $cohort->identificador,
                'course_title' => $cohort->course ? $cohort->course->title : 'Curso',
            ],
            'student' => [
                'id' => $student->id,
                'name' => $student->name ?? $student->email,
                'email' => $student->email,
            ],
            'enrollmentId' => $enrollment ? $enrollment->id : null,
            'modules' => $modules,
            'completedLessons' => $completedLessons,
            'homeworks' => $homeworks,
            'exams' => $exams,
            'unlocks' => $unlocks,
        ]);
    }

    /**
     * Manually toggle or set deadline for lesson unlock
     * Legacy URL: POST /admin/curso/lesson/unlock
     */
    public function toggleLessonUnlock(Request $request)
    {
        $request->validate([
            'user_id' => 'required|exists:users,id',
            'curso_programado_id' => 'required|exists:cursos_programados,id',
            'leccion_id' => 'required|exists:lecciones,id',
        ]);

        $userId = $request->user_id;
        $cohortId = $request->curso_programado_id;
        $lessonId = $request->leccion_id;
        $untilDate = $request->until_date;

        $unlock = LessonUnlock::where('user_id', $userId)
            ->where('curso_programado_id', $cohortId)
            ->where('leccion_id', $lessonId)
            ->first();

        if ($unlock) {
            if ($request->action === 'lock') {
                $unlock->delete();
                if ($request->header('X-Inertia') || ! $request->expectsJson()) {
                    return back()->with('success', 'Desbloqueo eliminado correctamente.');
                }

                return response()->json(['status' => 'locked']);
            }
            $unlock->until_date = $untilDate ? Carbon::parse(str_replace('/', '-', $untilDate)) : null;
            $unlock->save();
            if ($request->header('X-Inertia') || ! $request->expectsJson()) {
                return back()->with('success', 'Desbloqueo actualizado correctamente.');
            }

            return response()->json(['status' => 'unlocked', 'deadline' => $unlock->until_date ? $unlock->until_date->format('d/m/Y') : null]);
        } else {
            if ($request->action === 'lock') {
                if ($request->header('X-Inertia') || ! $request->expectsJson()) {
                    return back()->with('success', 'La lección ya se encuentra bloqueada.');
                }

                return response()->json(['status' => 'locked']);
            }
            $unlock = new LessonUnlock;
            $unlock->user_id = $userId;
            $unlock->curso_programado_id = $cohortId;
            $unlock->leccion_id = $lessonId;
            $unlock->until_date = $untilDate ? Carbon::parse(str_replace('/', '-', $untilDate)) : null;
            $unlock->save();
            if ($request->header('X-Inertia') || ! $request->expectsJson()) {
                return back()->with('success', 'Lección desbloqueada correctamente.');
            }

            return response()->json(['status' => 'unlocked', 'deadline' => $unlock->until_date ? $unlock->until_date->format('d/m/Y') : null]);
        }
    }

    public function downloadHomework(Homework $homework)
    {
        if (! Schema::hasColumn('homework', 'file_path') || empty($homework->file_path)) {
            abort(404, 'Esta entrega no tiene archivo guardado en el servidor.');
        }

        $relative = ltrim(str_replace('\\', '/', (string) $homework->file_path), '/');
        if ($relative === '' || str_contains($relative, '..') || ! str_starts_with($relative, 'tareas/')) {
            abort(404);
        }

        if (! Storage::disk('local')->exists($relative)) {
            abort(404, 'El archivo de la tarea no fue encontrado.');
        }

        return Storage::disk('local')->download($relative);
    }

    public function gradeHomework(Request $request, Homework $homework)
    {
        if (! Schema::hasColumn('homework', 'score')) {
            return back()->with('error', 'La base de datos aún no tiene habilitada la calificación de tareas.');
        }

        $lesson = Lesson::withoutGlobalScopes()->find($homework->leccion_id);
        $maxPoints = $lesson && $lesson->homework_points !== null ? (int) $lesson->homework_points : 100;

        $validated = $request->validate([
            'score' => ['nullable', 'numeric', 'min:0', 'max:'.max(1, $maxPoints)],
            'teacher_feedback' => ['nullable', 'string', 'max:2000'],
        ]);

        $homework->score = $validated['score'] !== null && $validated['score'] !== '' ? round((float) $validated['score'], 2) : null;
        if (Schema::hasColumn('homework', 'teacher_feedback')) {
            $homework->teacher_feedback = $validated['teacher_feedback'] ? strip_tags($validated['teacher_feedback']) : null;
        }
        if (Schema::hasColumn('homework', 'graded_at')) {
            $homework->graded_at = $homework->score !== null ? now() : null;
        }
        if (Schema::hasColumn('homework', 'graded_by')) {
            $homework->graded_by = $homework->score !== null ? $request->user()?->id : null;
        }
        $homework->save();

        return back()->with('success', 'Calificación de tarea guardada correctamente.');
    }
}
