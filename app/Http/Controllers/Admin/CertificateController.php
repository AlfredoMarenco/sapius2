<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ScheduledCourse;
use App\Models\User;
use App\Services\CertificatePdfService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

class CertificateController extends Controller
{
    protected function hasStudentApprovedCohort(Enrollment $enrollment, ScheduledCourse $cohort): bool
    {
        $course = $cohort->course;
        if (! $course) {
            return false;
        }

        // Collect all active lessons and quizzes for the course
        $lessonIds = [];
        $quizIds = [];
        foreach ($course->modules ?? [] as $module) {
            if ($module->activo !== 'si') {
                continue;
            }
            foreach ($module->quizzes ?? [] as $modQuiz) {
                if ($modQuiz->activo === 'si') {
                    $quizIds[] = $modQuiz->id;
                }
            }
            foreach ($module->lessons ?? [] as $lesson) {
                if ($lesson->activo !== 'si') {
                    continue;
                }
                $lessonIds[] = $lesson->id;
                foreach ($lesson->quizzes ?? [] as $quiz) {
                    if ($quiz->activo === 'si') {
                        $quizIds[] = $quiz->id;
                    }
                }
            }
        }

        $lessonIds = array_values(array_unique($lessonIds));
        $quizIds = array_values(array_unique($quizIds));

        if (empty($lessonIds) && empty($quizIds)) {
            return false;
        }

        // Exigir 100% de lecciones activas completadas
        if (! empty($lessonIds)) {
            $completedCount = DB::table('leccion_user')
                ->where('user_id', $enrollment->user_id)
                ->where('curso_programado_id', $cohort->id)
                ->whereIn('leccion_id', $lessonIds)
                ->distinct('leccion_id')
                ->count('leccion_id');

            if ($completedCount < count($lessonIds)) {
                return false;
            }
        }

        // Y exigir todas las pruebas activas aprobadas (respetando passing_score si existe o criterio legado)
        if (! empty($quizIds)) {
            $quizzesById = Quiz::whereIn('id', $quizIds)->get()->keyBy('id');
            $examsByQuiz = Exam::where('inscripcion_id', $enrollment->id)
                ->whereIn('prueba_id', $quizIds)
                ->where('finalizado', 'si')
                ->get()
                ->groupBy('prueba_id');

            foreach ($quizIds as $quizId) {
                $attempts = $examsByQuiz->get($quizId);
                if (! $attempts || $attempts->isEmpty()) {
                    return false;
                }

                $quiz = $quizzesById->get($quizId);
                $explicitPassing = $quiz?->getRawOriginal('passing_score');
                $quizType = strtoupper((string) ($quiz?->tipo ?? $quiz?->type ?? ''));

                $quizPassed = $attempts->contains(function (Exam $exam) use ($explicitPassing, $quizType) {
                    $totalQ = (int) ($exam->total_preguntas ?? 0);
                    $correctQ = (int) ($exam->total_correctas ?? 0);
                    $score = (float) ($exam->score_total ?? 0);
                    $ratio = $totalQ > 0 ? ($correctQ / $totalQ) : 0.0;

                    if ($explicitPassing !== null) {
                        $passingPct = (float) $explicitPassing;
                        if (str_contains($quizType, 'ENARM')) {
                            return ($ratio * 100.0) >= $passingPct;
                        }

                        $targetScore = round(700.0 + ($passingPct / 100.0) * 600.0, 2);

                        return $score >= $targetScore;
                    }

                    if ($ratio >= 0.6) {
                        return true;
                    }

                    if ($score > 100 && $score >= 1000) {
                        return true;
                    }

                    return false;
                });

                if (! $quizPassed) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Display a listing of the certificates.
     */
    public function index(Request $request)
    {
        Certificate::ensureStorageReady();

        $query = Certificate::with(['user', 'scheduledCourse.course']);

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $matchingUserIds = User::where(function ($q) use ($search) {
                $q->where('nombre', 'like', "%{$search}%")
                    ->orWhere('apellido', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            })->pluck('id')->all();

            $query->where(function ($q) use ($matchingUserIds, $search) {
                if (! empty($matchingUserIds)) {
                    $q->whereIn('user_id', $matchingUserIds);
                } else {
                    $q->whereRaw('1 = 0');
                }
                $q->orWhere('codigo_validacion', 'like', "%{$search}%");
            });
        }

        $certificates = $query->orderBy('fecha_emision', 'desc')->paginate(20)->through(function ($cert) {
            return [
                'id' => $cert->id,
                'student_name' => $cert->user ? $cert->user->name : 'N/A',
                'student_email' => $cert->user ? $cert->user->email : 'N/A',
                'course_title' => $cert->scheduledCourse && $cert->scheduledCourse->course ? $cert->scheduledCourse->course->title : 'N/A',
                'cohort_id' => $cert->scheduledCourse ? $cert->scheduledCourse->identificador : 'N/A',
                'validation_code' => $cert->codigo_validacion,
                'issue_date' => $cert->fecha_emision ? $cert->fecha_emision->format('d/m/Y') : null,
            ];
        });

        // Obtener cohortes activas para el modal de emisión manual y vista previa
        $cohorts = ScheduledCourse::with(['course', 'instructor'])->orderBy('fecha_inicio', 'desc')->get()->map(function ($c) {
            return [
                'id' => $c->id,
                'title' => ($c->course ? $c->course->title : 'Curso').' - '.$c->identificador,
                'instructor_name' => $c->instructor ? $c->instructor->name : null,
            ];
        });

        return Inertia::render('Admin/Certificates/Index', [
            'certificates' => $certificates,
            'filters' => $request->only('search'),
            'cohorts' => $cohorts,
        ]);
    }

    /**
     * Stream an inline PDF preview of the certificate design or an existing certificate.
     */
    public function preview(Request $request, CertificatePdfService $pdfService)
    {
        Certificate::ensureStorageReady();

        $validated = $request->validate([
            'certificate_id' => 'nullable|integer',
            'curso_programado_id' => 'nullable|integer|exists:cursos_programados,id',
            'student_name' => 'nullable|string|max:120',
            'instructor_name' => 'nullable|string|max:120',
        ]);

        if (! empty($validated['certificate_id'])) {
            $certificate = Certificate::with(['user', 'scheduledCourse.course', 'scheduledCourse.instructor'])
                ->findOrFail($validated['certificate_id']);
            $data = $pdfService->buildDataForCertificate($certificate);
            $filename = 'Vista_Previa_'.$data['validation_code'].'.pdf';

            return $pdfService->makePdf($data)->stream($filename);
        }

        $cohort = ! empty($validated['curso_programado_id'])
            ? ScheduledCourse::with(['course', 'instructor'])->find($validated['curso_programado_id'])
            : null;

        $data = $pdfService->buildPreviewData(
            $cohort,
            $validated['student_name'] ?? null,
            $validated['instructor_name'] ?? null,
        );

        return $pdfService->makePdf($data)->stream('Vista_Previa_Certificado_Sapius.pdf');
    }

    /**
     * Generate a specific certificate as PDF stream.
     */
    public function download($id, CertificatePdfService $pdfService)
    {
        Certificate::ensureStorageReady();

        $certificate = Certificate::with(['user', 'scheduledCourse.course', 'scheduledCourse.instructor'])->findOrFail($id);
        $data = $pdfService->buildDataForCertificate($certificate);
        $filename = 'Certificado_'.str_replace(' ', '_', $data['student_name']).'_'.$data['validation_code'].'.pdf';

        return $pdfService->makePdf($data)->stream($filename);
    }

    /**
     * Emitir certificados masivamente o individualmente a una cohorte.
     */
    public function emit(Request $request)
    {
        Certificate::ensureStorageReady();

        $request->validate([
            'curso_programado_id' => 'required|exists:cursos_programados,id',
            'user_id' => 'nullable|exists:users,id',
        ]);

        $cohortId = $request->curso_programado_id;
        $userId = $request->user_id;

        $cohort = ScheduledCourse::with(['course.modules.lessons.quizzes', 'course.modules.quizzes'])->findOrFail($cohortId);

        $query = Enrollment::where('curso_programado_id', $cohortId)
            ->where('aceptado', 'si');

        if ($userId) {
            $query->where('user_id', $userId);
        }

        $enrollments = $query->get();
        $certConnection = (new Certificate)->getConnectionName() ?: config('database.default');

        [$emitted, $skippedNotApproved] = DB::connection($certConnection)->transaction(function () use ($enrollments, $cohort, $cohortId, $userId) {
            $emitted = 0;
            $skippedNotApproved = 0;

            foreach ($enrollments as $enrollment) {
                // Si es emisión masiva (sin user_id específico), validar que el alumno haya aprobado / completado el curso
                if (! $userId && ! $this->hasStudentApprovedCohort($enrollment, $cohort)) {
                    $skippedNotApproved++;

                    continue;
                }

                // Verificar que no tenga ya un certificado para esta cohorte
                $exists = Certificate::where('user_id', $enrollment->user_id)
                    ->where('curso_programado_id', $cohortId)
                    ->exists();

                if (! $exists) {
                    Certificate::create([
                        'user_id' => $enrollment->user_id,
                        'curso_programado_id' => $cohortId,
                        'codigo_validacion' => strtoupper(Str::random(10)), // Código único de 10 caracteres
                        'fecha_emision' => now(),
                    ]);
                    $emitted++;
                }
            }

            return [$emitted, $skippedNotApproved];
        });

        if ($emitted === 0 && $skippedNotApproved > 0) {
            return redirect()->back()->with('error', "No se emitieron certificados: ninguno de los {$skippedNotApproved} alumnos inscritos ha completado el 100% de las lecciones ni aprobado todas las evaluaciones del curso.");
        }

        return redirect()->back()->with('success', "Se emitieron {$emitted} certificados correctamente.".($skippedNotApproved > 0 ? " ({$skippedNotApproved} alumnos omitidos por no haber aprobado aún)." : ''));
    }

    /**
     * Revoke / Delete a certificate.
     */
    public function destroy($id)
    {
        Certificate::ensureStorageReady();

        $certificate = Certificate::findOrFail($id);
        $certificate->delete();

        return redirect()->back()->with('success', 'Certificado revocado exitosamente.');
    }
}
