<?php

use App\Models\Course;
use App\Models\Homework;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\User;
use App\Support\SafeUploadValidator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesLegacySchema;

uses(CreatesLegacySchema::class);

beforeEach(function () {
    $this->setUpAcademicSchema();
    $this->seedLegacyRoles();
});

test('storeQuiz handles empty tiempo_caducidad and tiempo_vigencia without SQL 1048 and normalizes minutes', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $course = Course::create(['user_id' => $admin->id, 'titulo' => 'Curso EGEL Nutrición', 'activo' => 'si']);
    $module = Module::create(['curso_id' => $course->id, 'leccion_id' => 0, 'titulo' => 'Módulo 1', 'posicion' => 1, 'activo' => 'si']);
    $lesson = Lesson::create(['curso_id' => $course->id, 'leccion_id' => $module->id, 'titulo' => 'Primer Año', 'posicion' => 1, 'activo' => 'si']);

    $this->actingAs($admin)
        ->post("/admin/lessons/{$lesson->id}/quiz", [
            'title' => 'Evaluación de Lección',
            'type' => 'EGEL',
            'time_limit' => 30,
            'attempts_allowed' => 1,
            'passing_score' => 75,
            'tiempo_caducidad' => '',
            'tiempo_vigencia' => '',
        ])
        ->assertRedirect();

    $quiz = Quiz::where('leccion_id', $lesson->id)->first();
    expect($quiz)->not->toBeNull()
        ->and((int) $quiz->tiempo_caducidad)->toBe(20)
        ->and($quiz->tiempo_vigencia)->toBe('00:10:00')
        ->and((float) $quiz->passing_score)->toBe(75.0);

    // Passing integer minutes (e.g. "10") stores 00:10:00 (10 minutes), not 00:00:10 (10 seconds)
    $this->actingAs($admin)
        ->post("/admin/lessons/{$lesson->id}/quiz", [
            'quiz_id' => $quiz->id,
            'title' => 'Evaluación de Lección',
            'type' => 'EGEL',
            'time_limit' => 30,
            'attempts_allowed' => 1,
            'passing_score' => 75,
            'tiempo_caducidad' => '20',
            'tiempo_vigencia' => '10',
        ])
        ->assertRedirect();

    $quiz->refresh();
    expect((int) $quiz->tiempo_caducidad)->toBe(20)
        ->and($quiz->tiempo_vigencia)->toBe('00:10:00');
});

test('clearQuizQuestions deletes all questions and answers for a quiz', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $course = Course::create(['user_id' => $admin->id, 'titulo' => 'Curso Test', 'activo' => 'si']);
    $module = Module::create(['curso_id' => $course->id, 'leccion_id' => 0, 'titulo' => 'Módulo 1', 'posicion' => 1, 'activo' => 'si']);
    $lesson = Lesson::create(['curso_id' => $course->id, 'leccion_id' => $module->id, 'titulo' => 'Lección 1', 'posicion' => 1, 'activo' => 'si']);
    $quiz = Quiz::create(['curso_id' => $course->id, 'leccion_id' => $lesson->id, 'titulo' => 'Quiz', 'tipo' => 'EGEL', 'tiempo' => '00:30:00', 'oportunidades' => 1, 'activo' => 'si']);

    $q = Question::create(['prueba_id' => $quiz->id, 'pregunta' => '¿Pregunta?', 'score' => 30, 'activo' => 'si']);
    DB::table('respuestas')->insert(['pregunta_id' => $q->id, 'respuesta' => 'Opción A', 'correcto' => 1, 'posicion' => 1, 'activo' => 'si']);

    $this->actingAs($admin)
        ->delete("/admin/quizzes/{$quiz->id}/questions")
        ->assertRedirect();

    expect(Question::where('prueba_id', $quiz->id)->count())->toBe(0)
        ->and(DB::table('respuestas')->where('pregunta_id', $q->id)->count())->toBe(0);
});

test('storeHomework saves custom title and nullable points without forcing 100', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $course = Course::create(['user_id' => $admin->id, 'titulo' => 'Curso Test', 'activo' => 'si']);
    $module = Module::create(['curso_id' => $course->id, 'leccion_id' => 0, 'titulo' => 'Módulo 1', 'posicion' => 1, 'activo' => 'si']);
    $lesson = Lesson::create(['curso_id' => $course->id, 'leccion_id' => $module->id, 'titulo' => 'Primer año', 'posicion' => 1, 'activo' => 'si']);

    $this->actingAs($admin)
        ->post("/admin/lessons/{$lesson->id}/homework", [
            'title' => 'Tarea: "Primer año"',
            'description' => '<p>Sube tu PDF</p>',
            'has_points' => false,
            'points' => 0,
        ])
        ->assertRedirect();

    $lesson->refresh();
    expect($lesson->homework_title)->toBe('Tarea: "Primer año"')
        ->and($lesson->homework_points)->toBeNull();

    $this->actingAs($admin)
        ->post("/admin/lessons/{$lesson->id}/homework", [
            'title' => 'Tarea de refuerzo',
            'description' => '<p>Sube tu PDF</p>',
            'has_points' => true,
            'points' => 50,
        ])
        ->assertRedirect();

    $lesson->refresh();
    expect($lesson->homework_title)->toBe('Tarea de refuerzo')
        ->and($lesson->homework_points)->toBe(50);
});

test('SafeUploadValidator allows PDFs with random binary stream bytes but blocks active PDF JS dictionaries', function () {
    $safePdfContent = "%PDF-1.4\n1 0 obj\n<< /Length 30 >>\nstream\n"
        ."random <?= binary /JS \n"
        ."endstream\nendobj\n%%EOF";

    $safeFile = UploadedFile::fake()->createWithContent('guia.pdf', $safePdfContent);
    SafeUploadValidator::assertSafeOfficeOrPdf($safeFile, ['pdf'], 'file');

    $maliciousPdfContent = "%PDF-1.4\n1 0 obj\n<< /Type /Action /S /JavaScript /JS (app.alert(1)) >>\nendobj\n%%EOF";
    $maliciousFile = UploadedFile::fake()->createWithContent('evil.pdf', $maliciousPdfContent);

    expect(fn () => SafeUploadValidator::assertSafeOfficeOrPdf($maliciousFile, ['pdf'], 'file'))
        ->toThrow(ValidationException::class);
});

test('non-allowlisted admin does not receive qa-bot script or __SAPIUS_QA_ADMIN__ flag', function () {
    config()->set('elearning.qa_bot_enabled', true);
    config()->set('elearning.qa_bot_allowed_emails', ['allowed@sapius.com.mx']);

    $otherAdmin = $this->assignLegacyRole(User::factory()->create(['email' => 'vero@sapius.com.mx']), 'admin');

    $response = $this->actingAs($otherAdmin)->get(route('appearance.edit'));
    $response->assertOk();
    $response->assertDontSee('window.__SAPIUS_QA_ADMIN__ = true', false);
    $response->assertDontSee('/js/qa-bot.js', false);
});

test('dual role admin and instructor preserves primary admin role and appears in course instructors', function () {
    $adminRoleId = DB::table('roles')->where('slug', 'admin')->value('id');
    $instructorRoleId = DB::table('roles')->where('slug', 'instructor')->value('id');

    $vero = User::factory()->create(['nombre' => 'Vero', 'apellido' => 'Gonzalez', 'activo' => 'si']);
    $vero->roles()->sync([$instructorRoleId, $adminRoleId]);
    $vero->unsetRelation('roles');

    expect($vero->role)->toBe('admin');
    expect($vero->isInstructorCapable())->toBeTrue();

    $course = Course::create(['user_id' => $vero->id, 'titulo' => 'EGEL Nutrición', 'activo' => 'si']);

    $this->actingAs($vero)
        ->get("/admin/courses/{$course->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('instructors.0.id', $vero->id)
        );
});

test('new quiz defaults to 75 percent (1150 pts) and 20 days while legacy null keeps 1000 pts', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $course = Course::create(['user_id' => $admin->id, 'titulo' => 'EGEL', 'activo' => 'si']);
    $module = Module::create(['curso_id' => $course->id, 'leccion_id' => 0, 'titulo' => 'M1', 'posicion' => 1, 'activo' => 'si']);
    $lesson = Lesson::create(['curso_id' => $course->id, 'leccion_id' => $module->id, 'titulo' => 'L1', 'posicion' => 1, 'activo' => 'si']);

    $this->actingAs($admin)
        ->post("/admin/lessons/{$lesson->id}/quiz", [
            'title' => 'Examen Default 2027',
            'type' => 'EGEL',
            'time_limit' => 30,
            'attempts_allowed' => 1,
        ])
        ->assertRedirect();

    $newQuiz = Quiz::where('titulo', 'Examen Default 2027')->firstOrFail();
    expect((int) $newQuiz->tiempo_caducidad)->toBe(20);
    expect((float) $newQuiz->passing_score)->toBe(75.0);
    expect($newQuiz->resolveScaleThresholds())->toBe([1150.0, 1300.0]);

    $legacyQuiz = Quiz::create([
        'curso_id' => $course->id,
        'leccion_id' => $lesson->id,
        'titulo' => 'Examen Legacy',
        'tipo' => 'EGEL',
        'tiempo' => '00:30:00',
        'oportunidades' => 1,
        'activo' => 'si',
    ]);
    DB::table('pruebas')->where('id', $legacyQuiz->id)->update(['passing_score' => null]);
    $legacyQuiz->refresh();

    expect($legacyQuiz->resolveScaleThresholds())->toBe([1000.0, 1300.0]);
});

test('admin can grade student homework independently', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $student = $this->assignLegacyRole(User::factory()->create(), 'alumno');
    $course = Course::create(['user_id' => $admin->id, 'titulo' => 'EGEL', 'activo' => 'si']);
    $module = Module::create(['curso_id' => $course->id, 'leccion_id' => 0, 'titulo' => 'M1', 'posicion' => 1, 'activo' => 'si']);
    $lesson = Lesson::create([
        'curso_id' => $course->id,
        'leccion_id' => $module->id,
        'titulo' => 'Primer Año',
        'posicion' => 1,
        'activo' => 'si',
        'homework_title' => 'Tarea: Primer Año',
        'homework_points' => 20,
    ]);

    $hw = Homework::create([
        'leccion_id' => $lesson->id,
        'user_id' => $student->id,
        'is_late' => false,
        'file_path' => 'tareas/demo.pdf',
    ]);

    $this->actingAs($admin)
        ->post("/admin/homework/{$hw->id}/grade", [
            'score' => 18.5,
            'teacher_feedback' => 'Excelente resumen clínico.',
        ])
        ->assertRedirect();

    $hw->refresh();
    expect((float) $hw->score)->toBe(18.5);
    expect($hw->teacher_feedback)->toBe('Excelente resumen clínico.');
    expect($hw->graded_by)->toBe($admin->id);
});

test('admin can create new instructors, pure admins, and dual admin-instructors via users store', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $adminRoleId = DB::table('roles')->where('slug', 'admin')->value('id');
    $instructorRoleId = DB::table('roles')->where('slug', 'instructor')->value('id');

    $this->actingAs($admin)->post('/admin/users/store', [
        'nombre' => 'Nuevo',
        'apellido' => 'Instructor',
        'username' => 'nuevo_inst',
        'email' => 'nuevo.inst@sapius.com.mx',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'rol_id' => $instructorRoleId,
    ])->assertRedirect();

    $this->actingAs($admin)->post('/admin/users/store', [
        'nombre' => 'Nuevo',
        'apellido' => 'AdminPuro',
        'username' => 'nuevo_admin_puro',
        'email' => 'nuevo.admin@sapius.com.mx',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'rol_id' => $adminRoleId,
        'also_instructor' => false,
    ])->assertRedirect();

    $this->actingAs($admin)->post('/admin/users/store', [
        'nombre' => 'Nuevo',
        'apellido' => 'AdminDocente',
        'username' => 'nuevo_admin_doc',
        'email' => 'nuevo.admindoc@sapius.com.mx',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'rol_id' => $adminRoleId,
        'also_instructor' => true,
    ])->assertRedirect();

    $inst = User::where('email', 'nuevo.inst@sapius.com.mx')->firstOrFail();
    $adminPuro = User::where('email', 'nuevo.admin@sapius.com.mx')->firstOrFail();
    $adminDoc = User::where('email', 'nuevo.admindoc@sapius.com.mx')->firstOrFail();

    expect($inst->role)->toBe('instructor');
    expect($adminPuro->role)->toBe('admin')->and($adminPuro->isInstructorCapable())->toBeFalse();
    expect($adminDoc->role)->toBe('admin')->and($adminDoc->isInstructorCapable())->toBeTrue();

    $course = Course::create(['user_id' => $admin->id, 'titulo' => 'Curso Test', 'activo' => 'si']);
    $this->actingAs($admin)
        ->get("/admin/courses/{$course->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('instructors', function ($list) use ($inst, $adminPuro, $adminDoc) {
                $ids = collect($list)->pluck('id')->all();

                return in_array($inst->id, $ids, true)
                    && in_array($adminDoc->id, $ids, true)
                    && ! in_array($adminPuro->id, $ids, true);
            })
        );
});
