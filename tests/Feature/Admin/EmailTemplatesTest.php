<?php

use App\Mail\AutoAceptacionEmail;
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
    $this->seedLegacyRoles();
});

test('AutoAceptacionEmail for Guia Digital has no descarga wording, no raw asterisks, no duplicated Curso prefix, and shows Sapius logo', function () {
    config()->set('app.name', 'Sapius2');

    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $student = $this->assignLegacyRole(User::factory()->create([
        'nombre' => 'Martin',
        'apellido' => 'Gonzalez',
        'username' => 'Martin',
        'email' => 'martin@sapius.com.mx',
    ]), 'alumno');

    $cat = Category::create(['name' => 'Guías', 'slug' => 'guias']);
    $course = Course::create(['user_id' => $admin->id, 'titulo' => 'Guía digital EGEL Plus Nutrición 2027 (Marzo)', 'activo' => 'si']);
    $scheduled = ScheduledCourse::create([
        'curso_id' => $course->id,
        'user_id' => $admin->id,
        'category_id' => $cat->id,
        'identificador' => 'GUIA-2027',
        'fecha_inicio' => now(),
        'fecha_fin' => now()->addMonths(3),
        'precio' => 990,
        'activo' => 'si',
    ]);

    $enrollment = Enrollment::create([
        'curso_programado_id' => $scheduled->id,
        'user_id' => $student->id,
        'aceptado' => 'si',
    ]);

    $html = (new AutoAceptacionEmail($enrollment))->render();

    expect($html)
        ->not->toContain('descarga')
        ->not->toContain('descargar')
        ->not->toContain('**')
        ->not->toContain('Curso Guía digital')
        ->toContain('Guía digital EGEL Plus Nutrición 2027 (Marzo)')
        ->toContain('consulta inmediata en línea')
        ->toContain('logo-sapius-light.png');
});

test('admin can update, preview, send test email, and reset email templates', function () {
    Mail::fake();

    $admin = $this->assignLegacyRole(User::factory()->create(['email' => 'vero@sapius.com.mx']), 'admin');
    $cat = Category::create(['name' => 'Guías', 'slug' => 'guias']);
    $course = Course::create(['user_id' => $admin->id, 'titulo' => 'Guía digital EGEL Plus', 'activo' => 'si']);
    $scheduled = ScheduledCourse::create([
        'curso_id' => $course->id,
        'user_id' => $admin->id,
        'category_id' => $cat->id,
        'identificador' => 'GUIA-TEST',
        'fecha_inicio' => now(),
        'fecha_fin' => now()->addMonths(2),
        'precio' => 990,
        'activo' => 'si',
    ]);

    $this->actingAs($admin)->get('/admin/correos')->assertOk();

    $this->actingAs($admin)
        ->put('/admin/correos/auto_aceptacion_guia', [
            'fields' => [
                'subject' => 'Acceso listo: {curso}',
                'banner_quote' => 'Frase personalizada de prueba.',
                'intro_text' => 'Hola {alumno}, ya tienes acceso.',
                'body_text' => 'Consulta tu guía en línea.',
                'rules_text' => 'Regla única.',
                'cta_label' => 'Entrar ahora',
                'closing_text' => 'Éxito total.',
            ],
        ])
        ->assertRedirect();

    $preview = $this->actingAs($admin)
        ->postJson('/admin/correos/preview', [
            'key' => 'auto_aceptacion_guia',
            'cohort_id' => $scheduled->id,
        ])
        ->assertOk()
        ->json();

    expect($preview['subject'])->toContain('Guía digital EGEL Plus');
    expect($preview['html'])->toContain('Frase personalizada de prueba.');

    $this->actingAs($admin)
        ->post('/admin/correos/auto_aceptacion_guia/send-test', [
            'cohort_id' => $scheduled->id,
        ])
        ->assertRedirect();

    Mail::assertSent(AutoAceptacionEmail::class, function ($mail) use ($admin) {
        return $mail->hasTo($admin->email);
    });

    $this->actingAs($admin)
        ->post('/admin/correos/auto_aceptacion_guia/reset')
        ->assertRedirect();
});

test('instructor can preview their cohort emails but cannot modify global templates', function () {
    $instructor = $this->assignLegacyRole(User::factory()->create(), 'instructor');
    $course = Course::create(['user_id' => $instructor->id, 'titulo' => 'Curso Nutrición', 'activo' => 'si']);
    $scheduled = ScheduledCourse::create([
        'curso_id' => $course->id,
        'user_id' => $instructor->id,
        'identificador' => 'NUT-2027',
        'fecha_inicio' => now(),
        'fecha_fin' => now()->addMonths(2),
        'precio' => 1500,
        'activo' => 'si',
    ]);

    $this->actingAs($instructor)->get('/instructor/correos')->assertOk();

    $this->actingAs($instructor)
        ->postJson('/instructor/correos/preview', [
            'key' => 'auto_aceptacion_curso',
            'cohort_id' => $scheduled->id,
        ])
        ->assertOk()
        ->assertJsonStructure(['subject', 'html']);

    $this->actingAs($instructor)
        ->put('/admin/correos/auto_aceptacion_curso', [
            'fields' => ['subject' => 'Intento no autorizado'],
        ])
        ->assertRedirect();
});
