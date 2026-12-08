<?php

use App\Mail\RecordatorioDatosEmail;
use App\Models\Category;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ScheduledCourse;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesLegacySchema;

uses(CreatesLegacySchema::class);

beforeEach(function () {
    $this->setUpAcademicSchema();
    Mail::fake();
});

function createScheduledCourse(array $overrides = []): ScheduledCourse
{
    $category = Category::create([
        'name' => 'Cursos',
        'slug' => 'cursos-'.uniqid(),
    ]);

    $course = Course::create([
        'title' => 'Curso Test',
        'description' => 'Descripción',
        'activo' => 'si',
        'category_id' => $category->id,
    ]);

    return ScheduledCourse::create(array_merge([
        'identificador' => 'TEST-'.uniqid(),
        'curso_id' => $course->id,
        'category_id' => $category->id,
        'fecha_inicio' => now()->subDays(5)->startOfDay(),
        'fecha_fin' => now()->addDays(10)->startOfDay(),
        'precio' => 1000,
        'activo' => 'si',
    ], $overrides));
}

test('usuarios:verificar queues reminder for active non-blocked student enrolled in current active cohort missing documents', function () {
    $cohort = createScheduledCourse();

    $student = User::factory()->create([
        'email' => 'alumno.valido@example.com',
        'activo' => 'si',
        'is_blocked' => false,
        'documento_identificacion' => null,
        'pase_ingreso' => null,
    ]);

    Enrollment::create([
        'user_id' => $student->id,
        'curso_programado_id' => $cohort->id,
        'aceptado' => 'si',
    ]);

    $this->artisan('usuarios:verificar')->assertExitCode(0);

    Mail::assertQueued(RecordatorioDatosEmail::class, function ($mail) use ($student) {
        return $mail->hasTo($student->email);
    });
});

test('usuarios:verificar skips users without enrollments, expired/inactive cohorts, inactive/blocked users, complete docs, or invalid emails', function () {
    $activeCohort = createScheduledCourse();
    $expiredCohort = createScheduledCourse([
        'fecha_fin' => now()->subDay()->startOfDay(),
    ]);
    $inactiveCohort = createScheduledCourse();
    $inactiveCohort->activo = 'no';
    $inactiveCohort->save();

    // 1. Sin inscripciones
    User::factory()->create([
        'email' => 'sin.inscripcion@example.com',
        'activo' => 'si',
        'is_blocked' => false,
        'documento_identificacion' => null,
        'pase_ingreso' => null,
    ]);

    // 2. Inscrito solo en curso finalizado
    $expiredStudent = User::factory()->create([
        'email' => 'curso.expirado@example.com',
        'activo' => 'si',
        'is_blocked' => false,
        'documento_identificacion' => null,
        'pase_ingreso' => null,
    ]);
    Enrollment::create([
        'user_id' => $expiredStudent->id,
        'curso_programado_id' => $expiredCohort->id,
        'aceptado' => 'si',
    ]);

    // 3. Inscrito solo en curso inactivo
    $inactiveCohortStudent = User::factory()->create([
        'email' => 'curso.inactivo@example.com',
        'activo' => 'si',
        'is_blocked' => false,
        'documento_identificacion' => null,
        'pase_ingreso' => null,
    ]);
    Enrollment::create([
        'user_id' => $inactiveCohortStudent->id,
        'curso_programado_id' => $inactiveCohort->id,
        'aceptado' => 'si',
    ]);

    // 4. Usuario inactivo
    $inactiveUser = User::factory()->create([
        'email' => 'usuario.inactivo@example.com',
        'is_blocked' => false,
        'documento_identificacion' => null,
        'pase_ingreso' => null,
    ]);
    $inactiveUser->activo = 'no';
    $inactiveUser->save();
    Enrollment::create([
        'user_id' => $inactiveUser->id,
        'curso_programado_id' => $activeCohort->id,
        'aceptado' => 'si',
    ]);

    // 5. Usuario bloqueado
    $blockedUser = User::factory()->create([
        'email' => 'usuario.bloqueado@example.com',
        'documento_identificacion' => null,
        'pase_ingreso' => null,
    ]);
    $blockedUser->is_blocked = true;
    $blockedUser->save();
    Enrollment::create([
        'user_id' => $blockedUser->id,
        'curso_programado_id' => $activeCohort->id,
        'aceptado' => 'si',
    ]);

    // 6. Documentos completos
    $completeUser = User::factory()->create([
        'email' => 'docs.completos@example.com',
    ]);
    $completeUser->documento_identificacion = 'ine.pdf';
    $completeUser->pase_ingreso = 'pase.pdf';
    $completeUser->save();
    Enrollment::create([
        'user_id' => $completeUser->id,
        'curso_programado_id' => $activeCohort->id,
        'aceptado' => 'si',
    ]);

    // 7. Correo inválido
    $invalidEmailUser = User::factory()->create([
        'email' => 'correo-invalido',
        'activo' => 'si',
        'is_blocked' => false,
        'documento_identificacion' => null,
        'pase_ingreso' => null,
    ]);
    Enrollment::create([
        'user_id' => $invalidEmailUser->id,
        'curso_programado_id' => $activeCohort->id,
        'aceptado' => 'si',
    ]);

    $this->artisan('usuarios:verificar')->assertExitCode(0);

    Mail::assertNothingQueued();
});
