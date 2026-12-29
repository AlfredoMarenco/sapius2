<?php

use App\Models\Answer;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\ScheduledCourse;
use App\Models\User;
use App\Services\ExamRandomizerService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('exam randomizer produces distinct deterministic orders per student and attempt while keeping clinical cases and pedagogical guards', function () {
    $service = app(ExamRandomizerService::class);

    $questions = collect([
        (object) ['id' => 1, 'slug' => 'q-1'],
        (object) ['id' => 2, 'slug' => 'caso-clinico-a'],
        (object) ['id' => 3, 'slug' => 'caso-clinico-a'],
        (object) ['id' => 4, 'slug' => 'q-4'],
        (object) ['id' => 5, 'slug' => 'q-5'],
        (object) ['id' => 6, 'slug' => 'q-6'],
    ]);

    $orderUser1Attempt1 = $service->orderQuestionGroups($questions, 10, 99, 1, true)->flatten(1)->pluck('id')->all();
    $orderUser1Reload = $service->orderQuestionGroups($questions, 10, 99, 1, true)->flatten(1)->pluck('id')->all();
    $orderUser1Attempt2 = $service->orderQuestionGroups($questions, 10, 99, 2, true)->flatten(1)->pluck('id')->all();
    $orderUser2Attempt1 = $service->orderQuestionGroups($questions, 20, 99, 1, true)->flatten(1)->pluck('id')->all();

    expect($orderUser1Attempt1)->toBe($orderUser1Reload);
    expect($orderUser1Attempt1)->not->toBe($orderUser1Attempt2);
    expect($orderUser1Attempt1)->not->toBe($orderUser2Attempt1);

    // Clinical case [2, 3] must stay together in internal order [2, 3]
    $pos2 = array_search(2, $orderUser1Attempt1, true);
    $pos3 = array_search(3, $orderUser1Attempt1, true);
    expect($pos3)->toBe($pos2 + 1);

    // Answer randomization + prefix stripping + "Todas las anteriores" pinned last + scientific names preserved
    $answers = collect([
        (object) ['id' => 101, 'respuesta' => "a)\tE. coli"],
        (object) ['id' => 102, 'respuesta' => 'b) B. cereus'],
        (object) ['id' => 103, 'respuesta' => 'c) Salmonella'],
        (object) ['id' => 104, 'respuesta' => 'd) Todas las anteriores'],
    ]);

    $orderedAns = $service->orderAnswersForQuestion($answers, 10, 99, 1, 1, true);
    expect($orderedAns->last()->id)->toBe(104);
    expect($orderedAns->pluck('respuesta')->all())->toContain('E. coli', 'B. cereus', 'Salmonella', 'Todas las anteriores');
});

test('web and electron exam endpoints honor randomization flags and grade accurately', function () {
    $student = User::factory()->create(['rol' => 'alumno', 'activo' => 'si']);
    $course = Course::create(['titulo' => 'Curso Random', 'activo' => 'si']);
    $module = Module::create(['curso_id' => $course->id, 'leccion_id' => 0, 'titulo' => 'M1', 'activo' => 'si']);
    $lesson = Lesson::create(['curso_id' => $course->id, 'leccion_id' => $module->id, 'titulo' => 'L1', 'activo' => 'si']);
    $scheduled = ScheduledCourse::create([
        'curso_id' => $course->id,
        'identificador' => 'RAND-01',
        'activo' => 'si',
    ]);
    $enrollment = Enrollment::create([
        'user_id' => $student->id,
        'curso_programado_id' => $scheduled->id,
        'aceptado' => 'si',
    ]);

    $quiz = Quiz::create([
        'course_id' => $course->id,
        'lesson_id' => $lesson->id,
        'title' => 'Simulador Aleatorio',
        'type' => 'EGEL',
        'attempts_allowed' => 2,
        'is_active' => true,
        'shuffle_questions' => false,
        'shuffle_answers' => false,
    ]);

    $q1 = Question::create(['prueba_id' => $quiz->id, 'slug' => 'q-1', 'pregunta' => 'P1', 'score' => 300, 'activo' => 'si']);
    $a1 = Answer::create(['pregunta_id' => $q1->id, 'respuesta' => 'Opt 1', 'correcto' => 1, 'posicion' => 1, 'activo' => 'si']);
    $a2 = Answer::create(['pregunta_id' => $q1->id, 'respuesta' => 'Opt 2', 'correcto' => 0, 'posicion' => 2, 'activo' => 'si']);

    $q2 = Question::create(['prueba_id' => $quiz->id, 'slug' => 'q-2', 'pregunta' => 'P2', 'score' => 300, 'activo' => 'si']);
    $b1 = Answer::create(['pregunta_id' => $q2->id, 'respuesta' => 'Opt B1', 'correcto' => 1, 'posicion' => 1, 'activo' => 'si']);
    $b2 = Answer::create(['pregunta_id' => $q2->id, 'respuesta' => 'Opt B2', 'correcto' => 0, 'posicion' => 2, 'activo' => 'si']);

    $this->actingAs($student)->get("/alumno/exams/{$quiz->id}/take/{$enrollment->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('quiz.shuffle_questions', false)
            ->where('quiz.shuffle_answers', false)
            ->where('questions.0.id', $q1->id)
            ->where('questions.0.answers.0.id', $a1->id)
        );

    $exam = Exam::where('inscripcion_id', $enrollment->id)->where('prueba_id', $quiz->id)->firstOrFail();

    $this->actingAs($student)->post("/alumno/exams/{$exam->id}/finish", [
        'answers' => [
            ['name' => $q1->id, 'value' => $a1->id],
            ['name' => $q2->id, 'value' => $b1->id],
        ],
    ])->assertRedirect();

    $exam->refresh();
    expect($exam->finalizado)->toBe('si');
    expect((float) $exam->score_total)->toBe(1300.0);
});
