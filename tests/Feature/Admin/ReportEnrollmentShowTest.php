<?php

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ScheduledCourse;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesLegacySchema;

uses(CreatesLegacySchema::class);

beforeEach(function () {
    $this->setUpAcademicSchema();
    $this->seedLegacyRoles();
});

test('showInscription renders legacy Conekta ord_* reference without calling OpenPay or showing error', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $student = $this->assignLegacyRole(User::factory()->create(), 'alumno');
    $course = Course::create(['user_id' => $admin->id, 'titulo' => 'EGEL Nutrición', 'activo' => 'si']);
    $scheduled = ScheduledCourse::create([
        'curso_id' => $course->id,
        'identificador' => '12 de marzo',
        'precio' => 6000.00,
        'activo' => 'si',
    ]);

    $enrollment = Enrollment::create([
        'user_id' => $student->id,
        'curso_programado_id' => $scheduled->id,
        'aceptado' => 'si',
        'tipo_pago' => 'tarjeta',
        'referencia' => 'ord_2p7k7gKmeaCMSwUBg',
    ]);

    $this->actingAs($admin)
        ->get("/admin/reports/inscriptions/{$enrollment->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Reports/ShowEnrollment')
            ->where('openpayError', null)
            ->where('openpayErrorHint', null)
            ->where('charge.source', 'conekta_legacy')
            ->where('charge.id', 'ord_2p7k7gKmeaCMSwUBg')
            ->where('charge.amount', 6000)
        );
});

test('showInscription renders administrative enrollment without calling OpenPay or showing error', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $student = $this->assignLegacyRole(User::factory()->create(), 'alumno');
    $course = Course::create(['user_id' => $admin->id, 'titulo' => 'EGEL Medicina', 'activo' => 'si']);
    $scheduled = ScheduledCourse::create([
        'curso_id' => $course->id,
        'identificador' => 'Cohorte Admin',
        'precio' => 4500.00,
        'activo' => 'si',
    ]);

    $enrollment = Enrollment::create([
        'user_id' => $student->id,
        'curso_programado_id' => $scheduled->id,
        'aceptado' => 'si',
        'tipo_pago' => 'Administrativo',
        'referencia' => 'Inscripción manual por Administrador',
    ]);

    $this->actingAs($admin)
        ->get("/admin/reports/inscriptions/{$enrollment->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Reports/ShowEnrollment')
            ->where('openpayError', null)
            ->where('charge.source', 'administrative')
            ->where('charge.amount', null)
        );
});

test('showInscription renders 100% coupon enrollment without error', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $student = $this->assignLegacyRole(User::factory()->create(), 'alumno');
    $course = Course::create(['user_id' => $admin->id, 'titulo' => 'EGEL Cupón', 'activo' => 'si']);
    $scheduled = ScheduledCourse::create([
        'curso_id' => $course->id,
        'identificador' => 'Cohorte Cupón',
        'precio' => 3000.00,
        'activo' => 'si',
    ]);

    $enrollment = Enrollment::create([
        'user_id' => $student->id,
        'curso_programado_id' => $scheduled->id,
        'aceptado' => 'si',
        'tipo_pago' => 'Cupon de 100%',
        'referencia' => 'Cupon de descuento',
    ]);

    $this->actingAs($admin)
        ->get("/admin/reports/inscriptions/{$enrollment->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Reports/ShowEnrollment')
            ->where('openpayError', null)
            ->where('charge.source', 'coupon')
            ->where('charge.amount', 0)
        );
});

test('showInscription reports missing credentials only for OpenPay transaction IDs', function () {
    config([
        'openpay.merchant_id' => '',
        'openpay.private_key' => '',
    ]);

    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $student = $this->assignLegacyRole(User::factory()->create(), 'alumno');
    $course = Course::create(['user_id' => $admin->id, 'titulo' => 'EGEL OpenPay', 'activo' => 'si']);
    $scheduled = ScheduledCourse::create([
        'curso_id' => $course->id,
        'identificador' => 'Cohorte OpenPay',
        'precio' => 1499.00,
        'activo' => 'si',
    ]);

    $enrollment = Enrollment::create([
        'user_id' => $student->id,
        'curso_programado_id' => $scheduled->id,
        'aceptado' => 'si',
        'tipo_pago' => 'Pasarela Openpay',
        'referencia' => 'tr4lmgsxx3a6ffwnsyga',
    ]);

    $this->actingAs($admin)
        ->get("/admin/reports/inscriptions/{$enrollment->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Reports/ShowEnrollment')
            ->where('charge', null)
            ->where('openpayError', 'Las credenciales de OpenPay no están configuradas en este entorno.')
            ->where('openpayErrorHint', 'Configura OPENPAY_MERCHANT_ID y OPENPAY_PRIVATE_KEY en el archivo .env y limpia la caché de configuración.')
        );
});
