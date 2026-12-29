<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Answer;
use App\Models\Exam;
use App\Models\Lesson;
use App\Models\Question;
use App\Models\Quiz;
use App\Services\EnrollmentAccessService;
use App\Services\ExamCriteriaService;
use App\Services\ExamRandomizerService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

/**
 * Motor web de evaluaciones, simuladores y retroalimentación para alumnos.
 * Gestiona preview, presentación por bloques (prevent_backtrack), guardado incremental,
 * eventos antifraude, cierre de emergencia (finalizarImprevisto) y calificación centralizada.
 */
class ExamController extends Controller
{
    public function __construct(
        protected EnrollmentAccessService $accessService
    ) {}

    /**
     * Muestra la vista previa del examen (intentos restantes, información, etc.).
     */
    public function preview(Request $request, $quiz_id, $enrollment_id = null)
    {
        $user = Auth::user();
        $preferredEnrollmentId = $enrollment_id ?: $request->query('enrollment_id');

        $access = $this->accessService->requireQuizAccess(
            $user,
            (int) $quiz_id,
            $preferredEnrollmentId ? (int) $preferredEnrollmentId : null
        );

        $quiz = $access['quiz'];
        $enrollment = $access['enrollment'];

        $quiz->loadCount(['questions' => fn ($q) => $q->where('activo', 'si')]);

        $isScheduleAvailable = true;
        if ($quiz->leccion_id) {
            $lesson = Lesson::withoutGlobalScopes()->find($quiz->leccion_id);
            if ($lesson) {
                $isModule = empty($lesson->leccion_id) || (int) $lesson->leccion_id === 0;
                $schedule = $this->accessService->evaluateSchedule(
                    (int) $enrollment->curso_programado_id,
                    (int) $user->id,
                    (int) $lesson->id,
                    $isModule ? null : (int) $lesson->leccion_id
                );
                $isScheduleAvailable = (bool) ($schedule['is_available'] ?? true);
            }
        }

        $finishedExams = Exam::with('quiz')
            ->where('inscripcion_id', $enrollment->id)
            ->where('prueba_id', $quiz->id)
            ->where('finalizado', 'si')
            ->orderBy('created_at', 'desc')
            ->get();

        $attemptsCount = $finishedExams->count();

        $hasActiveAttempt = Exam::where('inscripcion_id', $enrollment->id)
            ->where('prueba_id', $quiz->id)
            ->where('finalizado', 'no')
            ->exists();

        $timeLimitSeconds = $this->parseDurationSeconds($quiz->tiempo ?? $quiz->time_limit);

        $mappedExams = $finishedExams->map(function (Exam $ex) {
            $availability = $this->evaluateFeedbackAvailability($ex);

            return [
                'id' => $ex->id,
                'quiz_id' => $ex->prueba_id,
                'enrollment_id' => $ex->inscripcion_id,
                'score' => (float) ($ex->score_total ?? 0),
                'score_total' => (float) ($ex->score_total ?? 0),
                'total_correctas' => (int) ($ex->total_correctas ?? 0),
                'total_preguntas' => (int) ($ex->total_preguntas ?? 0),
                'finalizado' => $ex->finalizado,
                'retro_visualizado' => $ex->retro_visualizado ?? 'no',
                'is_late' => (bool) ($ex->is_late ?? false),
                'finished_at' => $ex->updated_at?->toIso8601String(),
                'updated_at' => $ex->updated_at?->toIso8601String(),
                'feedback_available' => $availability['available'],
                'feedback_status' => $availability['status'],
                'feedback_time_left' => $availability['time_left'],
            ];
        })->values();

        return Inertia::render('User/Exams/Preview', [
            'course_title' => $quiz->lesson?->course?->titulo ?? $quiz->lesson?->course?->title ?? null,
            'quiz' => [
                'id' => $quiz->id,
                'course_id' => $quiz->curso_id,
                'lesson_id' => $quiz->leccion_id,
                'title' => $quiz->titulo ?? $quiz->title,
                'description' => $quiz->descripcion ?? $quiz->description,
                'type' => $quiz->tipo ?? $quiz->type,
                'time_limit' => $quiz->tiempo ?? $quiz->time_limit,
                'time_limit_seconds' => $timeLimitSeconds,
                'time_limit_formatted' => $timeLimitSeconds > 0 ? $this->formatSecondsToHms($timeLimitSeconds) : null,
                'attempts_allowed' => (int) ($quiz->oportunidades ?? $quiz->attempts_allowed ?? 1),
                'passing_score' => $quiz->passing_score,
                'questions_count' => (int) ($quiz->questions_count ?? 0),
                'feedback_scope' => $quiz->resolvedFeedbackScope(),
                'prevent_backtrack' => (bool) ($quiz->prevent_backtrack ?? false),
                'shuffle_questions' => app(ExamRandomizerService::class)->shouldShuffleQuestions($quiz),
                'shuffle_answers' => app(ExamRandomizerService::class)->shouldShuffleAnswers($quiz),
            ],
            'enrollment_id' => $enrollment->id,
            'scheduled_course_id' => $enrollment->curso_programado_id,
            'attemptsCount' => $attemptsCount,
            'hasActiveAttempt' => $hasActiveAttempt,
            'isScheduleAvailable' => $isScheduleAvailable,
            'exams' => $mappedExams,
            'examCriteria' => ExamCriteriaService::getAll(),
            'vigencia_formatted' => $quiz->tiempo_vigencia,
        ]);
    }

    /**
     * Inicia o retoma el examen y envía únicamente campos seguros al frontend.
     */
    public function take($quiz_id, $enrollment_id)
    {
        $user = Auth::user();
        $access = $this->accessService->requireQuizAccess($user, (int) $quiz_id, (int) $enrollment_id);

        $quiz = $access['quiz'];
        $enrollment = $access['enrollment'];

        $quiz->loadCount(['questions' => fn ($q) => $q->where('activo', 'si')]);

        $exam = Exam::where('inscripcion_id', $enrollment->id)
            ->where('prueba_id', $quiz->id)
            ->where('finalizado', 'no')
            ->first();

        $timeLimitSeconds = $this->parseDurationSeconds($quiz->tiempo ?? $quiz->time_limit);

        // Si existe intento abierto y expiró su tiempo límite en servidor, calificar y cerrar inmediatamente
        if ($exam && $timeLimitSeconds > 0) {
            $elapsedSeconds = max(0, (int) Carbon::parse($exam->created_at)->diffInSeconds(now(), false));
            $remaining = $timeLimitSeconds - $elapsedSeconds;

            if ($remaining <= 0) {
                $this->gradeExam($exam);

                return redirect()
                    ->route('alumno.exam.preview', ['quiz_id' => $quiz->id, 'enrollment_id' => $enrollment->id])
                    ->with('error', 'El tiempo límite de tu examen ha expirado y tu intento fue calificado automáticamente.');
            }
        }

        if (! $exam) {
            if ($quiz->leccion_id) {
                $lesson = Lesson::withoutGlobalScopes()->find($quiz->leccion_id);
                if ($lesson) {
                    $isModule = empty($lesson->leccion_id) || (int) $lesson->leccion_id === 0;
                    $schedule = $this->accessService->evaluateSchedule(
                        (int) $enrollment->curso_programado_id,
                        (int) $user->id,
                        (int) $lesson->id,
                        $isModule ? null : (int) $lesson->leccion_id
                    );
                    if (! ($schedule['is_available'] ?? true)) {
                        return redirect()
                            ->route('alumno.exam.preview', ['quiz_id' => $quiz->id, 'enrollment_id' => $enrollment->id])
                            ->with('error', 'Esta evaluación no se encuentra disponible según el calendario programado.');
                    }
                }
            }

            $exam = DB::transaction(function () use ($enrollment, $quiz) {
                $existingActive = Exam::where('inscripcion_id', $enrollment->id)
                    ->where('prueba_id', $quiz->id)
                    ->where('finalizado', 'no')
                    ->lockForUpdate()
                    ->first();

                if ($existingActive) {
                    return $existingActive;
                }

                $attemptsCount = Exam::where('inscripcion_id', $enrollment->id)
                    ->where('prueba_id', $quiz->id)
                    ->where('finalizado', 'si')
                    ->lockForUpdate()
                    ->count();

                $attemptsAllowed = (int) ($quiz->oportunidades ?? $quiz->attempts_allowed ?? 1);
                if ($attemptsAllowed > 0 && $attemptsCount >= $attemptsAllowed) {
                    return null;
                }

                $newExam = new Exam;
                $newExam->inscripcion_id = $enrollment->id;
                $newExam->prueba_id = $quiz->id;
                $newExam->total_preguntas = (int) ($quiz->questions_count ?? 0);
                $newExam->finalizado = 'no';
                $newExam->retro_visualizado = 'no';
                $newExam->save();

                return $newExam;
            });

            if (! $exam) {
                return redirect()
                    ->route('alumno.exam.preview', ['quiz_id' => $quiz->id])
                    ->with('error', 'Has agotado tus intentos.');
            }
        }

        $orderedGroups = $this->buildOrderedQuestionGroups((int) $user->id, (int) $quiz->id, (int) $exam->id, $quiz);

        $projectedQuestions = collect();
        foreach ($orderedGroups as $group) {
            foreach ($group as $question) {
                $projectedQuestions->push([
                    'id' => $question->id,
                    'slug' => $question->slug,
                    'text' => $question->pregunta ?? $question->text,
                    'image' => $question->imagen ?? $question->image,
                    'answers' => $question->answers->map(function (Answer $ans) {
                        return [
                            'id' => $ans->id,
                            'question_id' => $ans->pregunta_id ?? $ans->question_id,
                            'text' => $ans->respuesta ?? $ans->text,
                            'image' => $ans->imagen ?? $ans->image,
                            'position' => (int) ($ans->posicion ?? $ans->position ?? 1),
                        ];
                    })->values()->all(),
                ]);
            }
        }

        $savedAnswers = $this->decodeAnswersSnapshot($exam);
        $preventBacktrack = (bool) ($quiz->prevent_backtrack ?? false);
        $groupsCount = $orderedGroups->count();
        $currentGroupIndex = $preventBacktrack
            ? min(max(0, (int) ($exam->current_group_index ?? 0)), max(0, $groupsCount - 1))
            : 0;

        if ($timeLimitSeconds > 0) {
            $elapsedSeconds = max(0, (int) Carbon::parse($exam->created_at)->diffInSeconds(now(), false));
            $timeLeft = max(0, $timeLimitSeconds - $elapsedSeconds);
        } else {
            // Exámenes sin límite usan null (nunca 0)
            $timeLeft = null;
        }

        return Inertia::render('User/Exams/Take', [
            'course_title' => $quiz->lesson?->course?->titulo ?? $quiz->lesson?->course?->title ?? null,
            'quiz' => [
                'id' => $quiz->id,
                'course_id' => $quiz->curso_id,
                'lesson_id' => $quiz->leccion_id,
                'title' => $quiz->titulo ?? $quiz->title,
                'description' => $quiz->descripcion ?? $quiz->description,
                'type' => $quiz->tipo ?? $quiz->type,
                'time_limit' => $quiz->tiempo ?? $quiz->time_limit,
                'attempts_allowed' => (int) ($quiz->oportunidades ?? $quiz->attempts_allowed ?? 1),
                'feedback_scope' => $quiz->resolvedFeedbackScope(),
                'prevent_backtrack' => $preventBacktrack,
                'shuffle_questions' => app(ExamRandomizerService::class)->shouldShuffleQuestions($quiz),
                'shuffle_answers' => app(ExamRandomizerService::class)->shouldShuffleAnswers($quiz),
            ],
            'exam' => [
                'id' => $exam->id,
                'quiz_id' => $exam->prueba_id,
                'enrollment_id' => $exam->inscripcion_id,
                'total_preguntas' => (int) ($exam->total_preguntas ?? $projectedQuestions->count()),
                'finalizado' => $exam->finalizado,
                'current_group_index' => $currentGroupIndex,
                'started_at' => $exam->created_at?->toIso8601String(),
            ],
            'questions' => $projectedQuestions->values()->all(),
            'savedAnswers' => $savedAnswers,
            'timeLeft' => $timeLeft,
            'scheduled_course_id' => $enrollment->curso_programado_id,
        ]);
    }

    /**
     * Guarda respuestas de manera asíncrona (auto-save) validando propiedad y tiempo límite + 15s.
     */
    public function saveAnswer(Request $request, $exam_id)
    {
        $examRef = $this->accessService->requireExamOwnership($request->user(), (int) $exam_id);

        $newAnswers = $request->input('answers', []);
        if (is_string($newAnswers)) {
            $newAnswers = json_decode($newAnswers, true) ?: [];
        }

        return DB::transaction(function () use ($examRef, $newAnswers) {
            $exam = Exam::with(['quiz', 'enrollment'])->lockForUpdate()->findOrFail($examRef->id);

            if ($exam->finalizado === 'si') {
                return response()->json(['success' => false, 'message' => 'Examen finalizado.'], 409);
            }

            if ($this->isTimeExpired($exam, 15)) {
                return response()->json([
                    'success' => false,
                    'expired' => true,
                    'message' => 'El tiempo límite del examen ha expirado; no se aceptan nuevas respuestas.',
                ], 422);
            }

            $mergedAnswers = $this->mergeAndDeduplicateAnswers($exam, is_array($newAnswers) ? $newAnswers : []);
            $exam->respuestas_json = json_encode($mergedAnswers);
            $exam->save();

            return response()->json(['success' => true]);
        });
    }

    /**
     * Avanza al siguiente grupo de reactivos en modo sin retroceso, guardando respuestas actuales antes de bloquear.
     */
    public function advanceGroup(Request $request, $exam_id)
    {
        $examRef = $this->accessService->requireExamOwnership($request->user(), (int) $exam_id);

        return DB::transaction(function () use ($request, $examRef) {
            $exam = Exam::with(['quiz', 'enrollment'])->lockForUpdate()->findOrFail($examRef->id);

            if ($exam->finalizado === 'si') {
                return response()->json(['success' => false, 'message' => 'Examen finalizado.'], 409);
            }

            if ($this->isTimeExpired($exam, 15)) {
                return response()->json([
                    'success' => false,
                    'expired' => true,
                    'message' => 'El tiempo límite del examen ha expirado; no se aceptan nuevas respuestas.',
                ], 422);
            }

            if ($request->has('answers')) {
                $newAnswers = $request->input('answers', []);
                if (is_string($newAnswers)) {
                    $newAnswers = json_decode($newAnswers, true) ?: [];
                }
                if (is_array($newAnswers)) {
                    $mergedAnswers = $this->mergeAndDeduplicateAnswers($exam, $newAnswers);
                    $exam->respuestas_json = json_encode($mergedAnswers);
                }
            }

            $orderedGroups = $this->buildOrderedQuestionGroups((int) $request->user()->id, (int) $exam->prueba_id, (int) $exam->id, $exam->quiz);
            $maxGroupIndex = max(0, $orderedGroups->count() - 1);
            $currentIndex = max(0, (int) ($exam->current_group_index ?? 0));
            $requestedNext = (int) $request->input('next_group_index', $currentIndex + 1);

            if ($requestedNext < $currentIndex) {
                return response()->json([
                    'success' => false,
                    'message' => 'No está permitido retroceder a reactivos anteriores.',
                    'current_group_index' => $currentIndex,
                ], 422);
            }

            $nextIndex = min($maxGroupIndex, max($currentIndex, min($currentIndex + 1, $requestedNext)));

            if (Schema::hasColumn('examenes', 'current_group_index')) {
                $exam->current_group_index = $nextIndex;
            }
            $exam->save();

            return response()->json([
                'success' => true,
                'current_group_index' => $nextIndex,
            ]);
        });
    }

    /**
     * Finaliza y califica el examen.
     */
    public function finish(Request $request, $exam_id)
    {
        $examRef = $this->accessService->requireExamOwnership($request->user(), (int) $exam_id);

        $exam = DB::transaction(function () use ($request, $examRef) {
            $locked = Exam::with(['quiz', 'enrollment'])->lockForUpdate()->findOrFail($examRef->id);

            if ($locked->finalizado === 'si') {
                return $locked;
            }

            if ($request->has('answers') && ! $this->isTimeExpired($locked, 15)) {
                $incoming = $request->input('answers', []);
                if (is_string($incoming)) {
                    $incoming = json_decode($incoming, true) ?: [];
                }
                if (is_array($incoming)) {
                    $merged = $this->mergeAndDeduplicateAnswers($locked, $incoming);
                    $locked->respuestas_json = json_encode($merged);
                }
            }

            return $this->gradeExam($locked);
        });

        if ($exam->retro_visualizado === 'si') {
            return redirect()
                ->route('alumno.exam.preview', ['quiz_id' => $exam->prueba_id])
                ->with('success', 'Examen enviado exitosamente.');
        }

        return redirect()
            ->route('alumno.exam.preview', [
                'quiz_id' => $exam->prueba_id,
                'enrollment_id' => $exam->inscripcion_id,
            ])
            ->with('success', 'Examen enviado exitosamente.');
    }

    /**
     * Muestra la retroalimentación del examen validando finalizado, vigencia y bloqueo retro_visualizado.
     */
    public function feedback(Request $request, $exam_id)
    {
        $exam = $this->accessService->requireExamOwnership($request->user(), (int) $exam_id);
        $scheduledCourseId = $exam->enrollment?->curso_programado_id;

        if ($exam->finalizado !== 'si') {
            return redirect()
                ->route('alumno.exam.take', [
                    'quiz_id' => $exam->prueba_id,
                    'enrollment_id' => $exam->inscripcion_id,
                ])
                ->with('error', 'Debes finalizar el examen antes de consultar la retroalimentación.');
        }

        $availability = $this->evaluateFeedbackAvailability($exam);

        if (! $availability['available']) {
            $message = $availability['status'] === 'expired'
                ? 'El tiempo de visualización de la retroalimentación ha concluido.'
                : 'La retroalimentación de este examen ya fue visualizada o se encuentra bloqueada.';

            if ($scheduledCourseId) {
                return redirect()
                    ->route('cursos.detallado', ['id' => $scheduledCourseId])
                    ->with('error', $message);
            }

            return redirect()
                ->route('alumno.exam.preview', ['quiz_id' => $exam->prueba_id])
                ->with('error', $message);
        }

        // Consumir bloqueo de retroalimentación la primera vez, actualizando updated_at al inicio de la revisión
        if ($exam->retro_visualizado !== 'si') {
            $exam->timestamps = true;
            $exam->retro_visualizado = 'si';
            $exam->updated_at = now();
            $exam->save();
        }

        $exam->loadMissing('quiz');
        $feedbackScope = $exam->quiz ? $exam->quiz->resolvedFeedbackScope() : 'incorrect_only';

        $answers = collect($this->decodeAnswersSnapshot($exam));

        $correctAnswersDb = Answer::with('question')
            ->whereHas('question', fn ($q) => $q->where('prueba_id', $exam->prueba_id)->where('activo', 'si'))
            ->where('correcto', 1)
            ->where('activo', 'si')
            ->get()
            ->each(fn (Answer $ans) => $ans->makeVisible(['correcto', 'is_correct']));

        $correctAnswersById = $correctAnswersDb->keyBy(fn (Answer $r) => $r->pregunta_id.'-'.$r->id);
        $correctAnswersByQuestion = $correctAnswersDb->keyBy('pregunta_id');
        $userAnswersByQuestion = $answers->keyBy('name');

        $orderedGroups = $this->buildOrderedQuestionGroups(
            (int) $request->user()->id,
            (int) $exam->prueba_id,
            (int) $exam->id,
            $exam->quiz
        );
        $questions = $orderedGroups->flatten(1)->values();

        $questions->each(function (Question $question) {
            $question->answers->each(fn (Answer $ans) => $ans->makeVisible(['correcto', 'is_correct']));
        });

        // Calcular numeración real de cada reactivo (respetando agrupados por slug) antes de filtrar
        $slugCounts = [];
        foreach ($questions as $q) {
            $slug = trim((string) ($q->slug ?? ''));
            if ($slug !== '') {
                $slugCounts[$slug] = ($slugCounts[$slug] ?? 0) + 1;
            }
        }
        $slugSubIndex = [];
        $currentGroupNum = 0;
        $lastSlug = '';
        $displayNumbersByQuestion = [];
        foreach ($questions as $q) {
            $slug = trim((string) ($q->slug ?? ''));
            $isGrouped = $slug !== '' && ($slugCounts[$slug] ?? 0) > 1;
            if ($isGrouped) {
                if ($slug !== $lastSlug) {
                    $currentGroupNum++;
                    $lastSlug = $slug;
                }
                $slugSubIndex[$slug] = ($slugSubIndex[$slug] ?? 0) + 1;
                $displayNumbersByQuestion[$q->id] = $currentGroupNum.'.'.$slugSubIndex[$slug];
            } else {
                $currentGroupNum++;
                $lastSlug = '';
                $displayNumbersByQuestion[$q->id] = (string) $currentGroupNum;
            }
        }

        $feedback = [];

        foreach ($questions as $question) {
            $correctAnswer = $correctAnswersByQuestion->get($question->id);
            $userAnswerData = $userAnswersByQuestion->get($question->id);

            if (! $userAnswerData) {
                $feedback[] = [
                    'question_id' => $question->id,
                    'display_number' => $displayNumbersByQuestion[$question->id] ?? null,
                    'status' => 'unanswered',
                    'user_answer' => ['name' => $question->id, 'value' => null],
                    'correct_answer' => $correctAnswer,
                ];
            } else {
                $key = $userAnswerData['name'].'-'.$userAnswerData['value'];
                if ($correctAnswersById->has($key)) {
                    $feedback[] = [
                        'question_id' => $question->id,
                        'display_number' => $displayNumbersByQuestion[$question->id] ?? null,
                        'status' => 'correct',
                        'user_answer' => $userAnswerData,
                        'correct_answer' => $correctAnswer,
                    ];
                } else {
                    $feedback[] = [
                        'question_id' => $question->id,
                        'display_number' => $displayNumbersByQuestion[$question->id] ?? null,
                        'status' => 'incorrect',
                        'user_answer' => $userAnswerData,
                        'correct_answer' => $correctAnswer,
                    ];
                }
            }
        }

        $filteredFeedback = match ($feedbackScope) {
            'all' => $feedback,
            'correct_only' => array_values(array_filter($feedback, fn ($item) => $item['status'] === 'correct')),
            'none' => [],
            default => array_values(array_filter($feedback, fn ($item) => $item['status'] !== 'correct')),
        };

        $allowedQuestionIds = collect($filteredFeedback)->pluck('question_id')->flip();
        $filteredQuestions = $questions->filter(fn (Question $q) => $allowedQuestionIds->has($q->id))->values();

        return Inertia::render('User/Exams/Feedback', [
            'course_title' => $exam->quiz?->lesson?->course?->titulo ?? $exam->quiz?->lesson?->course?->title ?? null,
            'exam' => $exam,
            'feedback' => $filteredFeedback,
            'questions' => $filteredQuestions,
            'feedbackScope' => $feedbackScope,
            'timeLeft' => $availability['time_left'] ?? 0,
            'scheduled_course_id' => $scheduledCourseId,
            'examCriteria' => ExamCriteriaService::getAll(),
        ]);
    }

    // === Eventos Antifraude y Cierre de Emergencia ===

    /**
     * Registra un evento anti-trampas (cambio de pestaña, pérdida de foco, etc.).
     */
    public function registrarEvento(Request $request, $exam_id)
    {
        $exam = $this->accessService->requireExamOwnership($request->user(), (int) $exam_id);

        if ($exam->finalizado === 'si') {
            return response()->json(['success' => false, 'message' => 'Examen finalizado.']);
        }

        $events = is_array($exam->eventos) ? $exam->eventos : [];
        $events[] = [
            'fecha_hora' => now()->format('Y-m-d H:i:s'),
            'observacion' => mb_substr((string) $request->input('observacion', 'Cambio de pestaña o pérdida de foco'), 0, 255),
            'tecla' => mb_substr((string) $request->input('tecla', ''), 0, 100),
            'lugar' => mb_substr((string) $request->input('lugar', 'Navegador Web'), 0, 100),
        ];

        $exam->eventos = $events;
        $exam->save();

        return response()->json(['success' => true]);
    }

    /**
     * Finaliza por imprevisto o infracción, calificando respuestas guardadas y evaluando is_late.
     */
    public function finalizarImprevisto(Request $request, $exam_id)
    {
        $examRef = $this->accessService->requireExamOwnership($request->user(), (int) $exam_id);

        return DB::transaction(function () use ($request, $examRef) {
            $exam = Exam::with(['quiz', 'enrollment'])->lockForUpdate()->findOrFail($examRef->id);

            if ($exam->finalizado === 'si') {
                return response()->json(['success' => false, 'message' => 'Examen finalizado.']);
            }

            $observacion = (string) $request->input('observacion', 'Finalización por imprevisto (tiempo expirado o cierre forzoso)');
            $tecla = (string) $request->input('tecla', '');

            $events = is_array($exam->eventos) ? $exam->eventos : [];
            $events[] = [
                'fecha_hora' => now()->format('Y-m-d H:i:s'),
                'observacion' => mb_substr($observacion, 0, 255),
                'tecla' => mb_substr($tecla, 0, 100),
                'lugar' => mb_substr((string) $request->input('lugar', 'Navegador Web'), 0, 100),
            ];
            $exam->eventos = $events;

            if ($request->has('answers') && ! $this->isTimeExpired($exam, 15)) {
                $answersInput = $request->input('answers', []);
                if (is_string($answersInput)) {
                    $answersInput = json_decode($answersInput, true) ?: [];
                }
                if (is_array($answersInput)) {
                    $merged = $this->mergeAndDeduplicateAnswers($exam, $answersInput);
                    $exam->respuestas_json = json_encode($merged);
                }
            }

            $user = $request->user();
            $obsLower = mb_strtolower($observacion);
            $isInfraction = $request->boolean('infraction')
                || $request->boolean('infraccion')
                || $request->boolean('is_infraction')
                || $tecla !== ''
                || (bool) $user->is_blocked
                || (int) ($user->strikes ?? 0) >= 100
                || str_contains($obsLower, 'infracc')
                || str_contains($obsLower, 'normas')
                || str_contains($obsLower, 'strike')
                || str_contains($obsLower, 'bloque');

            $this->gradeExam($exam);

            if ($isInfraction) {
                $exam->timestamps = false;
                $exam->retro_visualizado = 'si';
                $exam->updated_at = Carbon::create(2000, 1, 1, 0, 0, 0);
                $exam->save();
                $exam->timestamps = true;
            }

            return response()->json([
                'success' => true,
                'score' => (float) $exam->score_total,
                'total_correctas' => (int) $exam->total_correctas,
            ]);
        });
    }

    // === Calificación Centralizada ===

    /**
     * Califica un examen de manera centralizada (reutilizado por finish y finalizarImprevisto).
     */
    protected function gradeExam(Exam $exam): Exam
    {
        $exam->loadMissing(['quiz', 'enrollment']);

        $answers = collect($this->decodeAnswersSnapshot($exam))->keyBy('name');

        $quizType = strtoupper((string) ($exam->quiz?->tipo ?? $exam->quiz?->type ?? 'EXANI'));
        $score = str_contains($quizType, 'ENARM') ? 0.0 : 700.0;
        $correctCount = 0;

        $correctAnswers = Answer::with('question')
            ->whereHas('question', fn ($q) => $q->where('prueba_id', $exam->prueba_id)->where('activo', 'si'))
            ->where('correcto', 1)
            ->where('activo', 'si')
            ->get()
            ->keyBy(fn (Answer $item) => $item->pregunta_id.'-'.$item->id);

        foreach ($answers as $qId => $ans) {
            $key = $qId.'-'.$ans['value'];
            if ($correctAnswers->has($key)) {
                $correct = $correctAnswers->get($key);
                $correctCount++;
                $score += (float) ($correct->question?->score ?? 0);
            }
        }

        $isLate = false;
        if ($exam->enrollment && $exam->quiz && $exam->quiz->leccion_id) {
            $lesson = Lesson::withoutGlobalScopes()->find($exam->quiz->leccion_id);
            if ($lesson) {
                $isModule = empty($lesson->leccion_id) || (int) $lesson->leccion_id === 0;
                $schedule = $this->accessService->evaluateSchedule(
                    (int) $exam->enrollment->curso_programado_id,
                    (int) $exam->enrollment->user_id,
                    (int) $lesson->id,
                    $isModule ? null : (int) $lesson->leccion_id,
                    null,
                    $exam->created_at ? Carbon::parse($exam->created_at) : now()
                );
                $isLate = (bool) ($schedule['is_late'] ?? false);
            }
        }

        $exam->total_preguntas = Question::where('prueba_id', $exam->prueba_id)
            ->where('activo', 'si')
            ->count();
        $exam->total_correctas = $correctCount;
        $exam->score_total = round($score, 2);
        $exam->finalizado = 'si';
        $exam->is_late = $isLate ? 1 : 0;
        $exam->save();

        return $exam;
    }

    // === Helpers de Tiempo, Snapshots y Feedback ===

    protected function parseDurationSeconds($raw): int
    {
        if ($raw === null || $raw === '' || $raw === 0 || $raw === '0') {
            return 0;
        }

        $value = trim((string) $raw);
        if (str_contains($value, ':')) {
            $parts = explode(':', $value);
            if (count($parts) === 3) {
                return max(0, ((int) $parts[0] * 3600) + ((int) $parts[1] * 60) + (int) $parts[2]);
            }
            if (count($parts) === 2) {
                return max(0, ((int) $parts[0] * 3600) + ((int) $parts[1] * 60));
            }
        }

        if (is_numeric($value)) {
            return max(0, (int) $value * 60);
        }

        return 0;
    }

    protected function formatSecondsToHms(int $seconds): string
    {
        $valid = max(0, $seconds);
        $h = (int) floor($valid / 3600);
        $m = (int) floor(($valid % 3600) / 60);
        $s = $valid % 60;

        return sprintf('%02d:%02d:%02d', $h, $m, $s);
    }

    protected function isTimeExpired(Exam $exam, int $graceSeconds = 15): bool
    {
        $exam->loadMissing('quiz');
        $timeLimitSeconds = $this->parseDurationSeconds($exam->quiz?->tiempo ?? $exam->quiz?->time_limit);
        if ($timeLimitSeconds <= 0 || ! $exam->created_at) {
            return false;
        }

        $deadline = Carbon::parse($exam->created_at)->addSeconds($timeLimitSeconds + $graceSeconds);

        return now()->gt($deadline);
    }

    protected function decodeAnswersSnapshot(Exam $exam): array
    {
        $raw = $exam->respuestas_json;
        $decoded = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : []);

        if (! is_array($decoded)) {
            return [];
        }

        return collect($decoded)
            ->filter(fn ($item) => is_array($item) && isset($item['name'], $item['value']))
            ->keyBy(fn ($item) => (int) $item['name'])
            ->map(fn ($item, $qId) => [
                'name' => (int) $qId,
                'value' => (int) $item['value'],
            ])
            ->values()
            ->all();
    }

    protected function buildOrderedQuestionGroups(int $userId, int $quizId, int $examId = 0, ?Quiz $quiz = null)
    {
        $quiz ??= Quiz::find($quizId);
        $randomizer = app(ExamRandomizerService::class);
        $shuffleQuestions = $randomizer->shouldShuffleQuestions($quiz);
        $shuffleAnswers = $randomizer->shouldShuffleAnswers($quiz);

        $allQuestions = Question::with(['answers' => function ($q) {
            $q->where('activo', 'si')
                ->orderBy('posicion', 'asc')
                ->orderBy('id', 'asc');
        }])
            ->where('prueba_id', $quizId)
            ->where('activo', 'si')
            ->orderBy('id', 'asc')
            ->get();

        $allQuestions->each(function (Question $q) use ($randomizer, $userId, $quizId, $examId, $shuffleAnswers) {
            $q->setRelation(
                'answers',
                $randomizer->orderAnswersForQuestion(
                    $q->answers,
                    $userId,
                    $quizId,
                    $examId,
                    (int) $q->id,
                    $shuffleAnswers
                )
            );
        });

        return $randomizer->orderQuestionGroups($allQuestions, $userId, $quizId, $examId, $shuffleQuestions);
    }

    protected function mergeAndDeduplicateAnswers(Exam $exam, array $newAnswers): array
    {
        $exam->loadMissing(['quiz', 'enrollment']);

        $validAnswersById = Answer::whereHas('question', fn ($q) => $q->where('prueba_id', $exam->prueba_id)->where('activo', 'si'))
            ->where('activo', 'si')
            ->get(['id', 'pregunta_id'])
            ->keyBy('id');

        $lockedQuestionIds = [];
        if ((bool) ($exam->quiz?->prevent_backtrack ?? false) && $exam->enrollment) {
            $activeGroupIndex = max(0, (int) ($exam->current_group_index ?? 0));
            $orderedGroups = $this->buildOrderedQuestionGroups((int) $exam->enrollment->user_id, (int) $exam->prueba_id, (int) $exam->id, $exam->quiz);
            foreach ($orderedGroups as $groupIdx => $groupQuestions) {
                if ($groupIdx !== $activeGroupIndex) {
                    foreach ($groupQuestions as $q) {
                        $lockedQuestionIds[(int) $q->id] = true;
                    }
                }
            }
        }

        $existingMap = collect($this->decodeAnswersSnapshot($exam))->keyBy('name');

        $incomingMap = collect($newAnswers)
            ->filter(function ($item) use ($validAnswersById, $lockedQuestionIds) {
                if (! is_array($item) || ! isset($item['name'], $item['value'])) {
                    return false;
                }
                $qId = (int) $item['name'];
                if (isset($lockedQuestionIds[$qId])) {
                    return false;
                }
                $ansId = (int) $item['value'];
                $answerRow = $validAnswersById->get($ansId);

                return $answerRow && (int) $answerRow->pregunta_id === $qId;
            })
            ->keyBy(fn ($item) => (int) $item['name'])
            ->map(fn ($item) => [
                'name' => (int) $item['name'],
                'value' => (int) $item['value'],
            ]);

        return $existingMap->replace($incomingMap)->values()->all();
    }

    /**
     * Evalúa disponibilidad y vigencia de retroalimentación según finalizado, retro_visualizado y tiempo_caducidad.
     *
     * @return array{available: bool, status: string, time_left: ?int}
     */
    protected function evaluateFeedbackAvailability(Exam $exam): array
    {
        if ($exam->finalizado !== 'si') {
            return ['available' => false, 'status' => 'unfinished', 'time_left' => null];
        }

        $exam->loadMissing('quiz');
        $vigenciaRaw = $exam->quiz?->tiempo_vigencia;
        $vigenciaSeconds = ($vigenciaRaw !== null && trim((string) $vigenciaRaw) !== '')
            ? $this->parseDurationSeconds((string) $vigenciaRaw)
            : 0;

        if ($exam->retro_visualizado === 'si') {
            if ($vigenciaSeconds > 0 && $exam->updated_at) {
                $elapsed = max(0, (int) Carbon::parse($exam->updated_at)->diffInSeconds(now(), false));
                $remaining = $vigenciaSeconds - $elapsed;
                if ($remaining > 0) {
                    return ['available' => true, 'status' => 'in_progress', 'time_left' => $remaining];
                }
            }

            return ['available' => false, 'status' => 'consumed', 'time_left' => 0];
        }

        $timerSeconds = $vigenciaSeconds > 0 ? $vigenciaSeconds : null;
        $caducidadRaw = $exam->quiz?->tiempo_caducidad;

        if ($caducidadRaw !== null && trim((string) $caducidadRaw) !== '') {
            $caducidadStr = trim((string) $caducidadRaw);
            $finishedAt = Carbon::parse($exam->updated_at ?? $exam->created_at ?? now());

            if (preg_match('/^\d{4}-\d{2}-\d{2}/', $caducidadStr)) {
                try {
                    $expiresAt = Carbon::parse($caducidadStr);
                    if (now()->gt($expiresAt)) {
                        return ['available' => false, 'status' => 'expired', 'time_left' => 0];
                    }
                } catch (\Throwable $e) {
                    // Fallback below
                }
            } elseif (is_numeric($caducidadStr)) {
                $days = (int) $caducidadStr;
                if ($days > 0) {
                    $expiresAt = $finishedAt->copy()->addDays($days);
                    if (now()->gt($expiresAt)) {
                        return ['available' => false, 'status' => 'expired', 'time_left' => 0];
                    }
                }
            } elseif (str_contains($caducidadStr, ':')) {
                $caducidadSeconds = $this->parseDurationSeconds($caducidadStr);
                if ($caducidadSeconds > 0) {
                    $expiresAt = $finishedAt->copy()->addSeconds($caducidadSeconds);
                    if (now()->gt($expiresAt)) {
                        return ['available' => false, 'status' => 'expired', 'time_left' => 0];
                    }
                    if ($timerSeconds === null) {
                        $timerSeconds = max(0, (int) now()->diffInSeconds($expiresAt, false));
                    }
                }
            }
        }

        return ['available' => true, 'status' => 'available', 'time_left' => $timerSeconds];
    }
}
