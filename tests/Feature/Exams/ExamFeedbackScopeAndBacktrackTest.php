<?php

use App\Models\Answer;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\Lesson;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\ScheduledCourse;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesLegacySchema;

uses(CreatesLegacySchema::class);

beforeEach(function () {
    $this->setUpAcademicSchema();
    $this->seedLegacyRoles();
    $this->withoutMiddleware(PreventRequestForgery::class);
});

function createExamTestFixture(array $quizOverrides = []): array
{
    $admin = User::factory()->create(['activo' => 'si', 'validado' => 'si']);
    $student = User::factory()->create(['activo' => 'si', 'validado' => 'si', 'mac_address' => 'AA:BB:CC:DD:EE:FF']);

    $adminRoleId = DB::table('roles')->where('slug', 'admin')->value('id');
    $alumnoRoleId = DB::table('roles')->where('slug', 'alumno')->value('id');
    DB::table('role_user')->insert([
        ['role_id' => $adminRoleId, 'user_id' => $admin->id],
        ['role_id' => $alumnoRoleId, 'user_id' => $student->id],
    ]);

    $course = Course::create(['titulo' => 'Curso Simulador', 'activo' => 'si']);
    $scheduled = ScheduledCourse::create([
        'curso_id' => $course->id,
        'user_id' => $admin->id,
        'precio' => 0,
        'activo' => 'si',
    ]);
    $enrollment = Enrollment::create([
        'user_id' => $student->id,
        'curso_programado_id' => $scheduled->id,
        'aceptado' => 'si',
    ]);
    $lesson = Lesson::withoutGlobalScopes()->create([
        'course_id' => $course->id,
        'leccion_id' => 1,
        'title' => 'Lección 1',
        'is_active' => true,
    ]);

    $quiz = Quiz::create(array_merge([
        'course_id' => $course->id,
        'lesson_id' => $lesson->id,
        'title' => 'Simulador Test',
        'type' => 'EGEL',
        'time_limit' => '01:00:00',
        'attempts_allowed' => 3,
        'is_active' => true,
    ], $quizOverrides));

    $q1 = Question::create([
        'prueba_id' => $quiz->id,
        'pregunta' => 'Pregunta 1',
        'slug' => 'slug-1',
        'score' => 10,
        'activo' => 'si',
    ]);
    $q1Correct = Answer::create(['pregunta_id' => $q1->id, 'respuesta' => 'Correcta 1', 'correcto' => 1, 'posicion' => 1, 'activo' => 'si']);
    $q1Wrong = Answer::create(['pregunta_id' => $q1->id, 'respuesta' => 'Incorrecta 1', 'correcto' => 0, 'posicion' => 2, 'activo' => 'si']);

    $q2 = Question::create([
        'prueba_id' => $quiz->id,
        'pregunta' => 'Pregunta 2',
        'slug' => 'slug-2',
        'score' => 10,
        'activo' => 'si',
    ]);
    $q2Correct = Answer::create(['pregunta_id' => $q2->id, 'respuesta' => 'Correcta 2', 'correcto' => 1, 'posicion' => 1, 'activo' => 'si']);
    $q2Wrong = Answer::create(['pregunta_id' => $q2->id, 'respuesta' => 'Incorrecta 2', 'correcto' => 0, 'posicion' => 2, 'activo' => 'si']);

    return compact('admin', 'student', 'course', 'scheduled', 'enrollment', 'lesson', 'quiz', 'q1', 'q1Correct', 'q1Wrong', 'q2', 'q2Correct', 'q2Wrong');
}

test('admin can save feedback_scope and prevent_backtrack in storeQuiz', function () {
    $f = createExamTestFixture();

    $this->actingAs($f['admin'])
        ->post("/admin/lessons/{$f['lesson']->id}/quiz", [
            'quiz_id' => $f['quiz']->id,
            'title' => 'Simulador Configurado',
            'type' => 'EGEL',
            'time_limit' => 60,
            'attempts_allowed' => 2,
            'feedback_scope' => 'all',
            'prevent_backtrack' => true,
        ])
        ->assertRedirect();

    $f['quiz']->refresh();
    expect($f['quiz']->feedback_scope)->toBe('all');
    expect((bool) $f['quiz']->prevent_backtrack)->toBeTrue();
});

test('web feedback filters questions and feedback items on server according to feedback_scope', function () {
    $f = createExamTestFixture(['feedback_scope' => 'incorrect_only']);

    $exam = Exam::create([
        'enrollment_id' => $f['enrollment']->id,
        'quiz_id' => $f['quiz']->id,
        'total_preguntas' => 2,
        'total_correctas' => 1,
        'score' => 710,
        'status' => 'si',
        'retro_visualizado' => 'no',
        'respuestas_json' => json_encode([
            ['name' => $f['q1']->id, 'value' => $f['q1Correct']->id],
            ['name' => $f['q2']->id, 'value' => $f['q2Wrong']->id],
        ]),
    ]);

    // 1. incorrect_only (solo q2)
    $res = $this->actingAs($f['student'])->get("/alumno/exams/{$exam->id}/feedback");
    $res->assertOk();
    $props = $res->original->getData()['page']['props'];
    expect($props['feedbackScope'])->toBe('incorrect_only');
    expect(collect($props['feedback'])->pluck('question_id')->all())->toBe([$f['q2']->id]);
    expect(collect($props['questions'])->pluck('id')->all())->toBe([$f['q2']->id]);

    // 2. correct_only (solo q1)
    $f['quiz']->update(['feedback_scope' => 'correct_only']);
    DB::table('examenes')->where('id', $exam->id)->update(['retro_visualizado' => 'no']);
    $res2 = $this->actingAs($f['student'])->get("/alumno/exams/{$exam->id}/feedback");
    $res2->assertOk();
    $props2 = $res2->original->getData()['page']['props'];
    expect($props2['feedbackScope'])->toBe('correct_only');
    expect(collect($props2['feedback'])->pluck('question_id')->all())->toBe([$f['q1']->id]);
    expect(collect($props2['questions'])->pluck('id')->all())->toBe([$f['q1']->id]);

    // 3. none (sin detalle de reactivos)
    $f['quiz']->update(['feedback_scope' => 'none']);
    DB::table('examenes')->where('id', $exam->id)->update(['retro_visualizado' => 'no']);
    $res3 = $this->actingAs($f['student'])->get("/alumno/exams/{$exam->id}/feedback");
    $res3->assertOk();
    $props3 = $res3->original->getData()['page']['props'];
    expect($props3['feedbackScope'])->toBe('none');
    expect($props3['feedback'])->toBe([]);
    expect($props3['questions'])->toBe([]);

    // 4. all (completa)
    $f['quiz']->update(['feedback_scope' => 'all']);
    DB::table('examenes')->where('id', $exam->id)->update(['retro_visualizado' => 'no']);
    $res4 = $this->actingAs($f['student'])->get("/alumno/exams/{$exam->id}/feedback");
    $res4->assertOk();
    $props4 = $res4->original->getData()['page']['props'];
    expect($props4['feedbackScope'])->toBe('all');
    expect(count($props4['feedback']))->toBe(2);
});

test('web prevent_backtrack locks previous groups on server when advancing', function () {
    $f = createExamTestFixture(['prevent_backtrack' => true]);

    $this->actingAs($f['student'])
        ->get("/alumno/exams/{$f['quiz']->id}/take/{$f['enrollment']->id}")
        ->assertOk();

    $exam = Exam::where('inscripcion_id', $f['enrollment']->id)->firstOrFail();

    // Determinar cuál pregunta está en grupo 0 y cuál en grupo 1
    $takeProps = $this->actingAs($f['student'])
        ->get("/alumno/exams/{$f['quiz']->id}/take/{$f['enrollment']->id}")
        ->original->getData()['page']['props'];
    $firstQId = (int) $takeProps['questions'][0]['id'];
    $secondQId = (int) $takeProps['questions'][1]['id'];
    $secondCorrectId = $secondQId === $f['q1']->id ? $f['q1Correct']->id : $f['q2Correct']->id;
    $firstCorrectId = $firstQId === $f['q1']->id ? $f['q1Correct']->id : $f['q2Correct']->id;

    // Avanzar al grupo 1 dejando el grupo 0 sin responder
    $this->actingAs($f['student'])
        ->postJson("/alumno/exams/{$exam->id}/advance", ['next_group_index' => 1])
        ->assertOk()
        ->assertJsonPath('current_group_index', 1);

    // No se puede retroceder
    $this->actingAs($f['student'])
        ->postJson("/alumno/exams/{$exam->id}/advance", ['next_group_index' => 0])
        ->assertStatus(422);

    // Intentar inyectar respuesta para el grupo 0 ya bloqueado debe ser ignorado, mientras grupo 1 sí se guarda
    $this->actingAs($f['student'])
        ->postJson("/alumno/exams/{$exam->id}/save-answer", [
            'answers' => [
                ['name' => $firstQId, 'value' => $firstCorrectId],
                ['name' => $secondQId, 'value' => $secondCorrectId],
            ],
        ])
        ->assertOk();

    $exam->refresh();
    $savedIds = collect(json_decode($exam->respuestas_json, true))->pluck('name')->all();
    expect($savedIds)->not->toContain($firstQId);
    expect($savedIds)->toContain($secondQId);
});
