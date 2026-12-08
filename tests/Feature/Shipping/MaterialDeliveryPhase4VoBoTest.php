<?php

use App\Mail\MaterialDeliveryReminderEmail;
use App\Mail\MaterialShipmentAlertEmail;
use App\Models\CohortDeliveryRound;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\MaterialShipment;
use App\Models\ScheduledCourse;
use App\Models\ShippingPackagePreset;
use App\Models\ShippingPickup;
use App\Models\User;
use App\Models\YucatanDeliveryUniversity;
use App\Services\MaterialDeliveryProvisionService;
use App\Services\Shipping\ShippingManagerService;
use App\Services\Shipping\ShippingOriginService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesLegacySchema;

uses(CreatesLegacySchema::class);

beforeEach(function () {
    $this->setUpAcademicSchema();
    $this->seedLegacyRoles();

    Artisan::call('migrate', [
        '--path' => 'database/migrations/2026_12_07_100000_create_scheduled_course_settings_table.php',
        '--force' => true,
    ]);
    Artisan::call('migrate', [
        '--path' => 'database/migrations/2026_12_07_110000_create_phase2_material_delivery_tables.php',
        '--force' => true,
    ]);
    Artisan::call('migrate', [
        '--path' => 'database/migrations/2026_12_08_010000_create_phase4_vobo_shipping_enhancements.php',
        '--force' => true,
    ]);

    config([
        'shipping.default_provider' => 'skydropx',
        'shipping.skydropx.client_id' => 'fake_id',
        'shipping.skydropx.client_secret' => 'fake_secret',
        'shipping.skydropx.sandbox' => true,
        'shipping.allowed_carriers' => ['fedex', 'dhl', 'estafeta'],
        'shipping.max_recommended_cost' => 220.00,
        'shipping.max_recommended_days' => 5,
        'shipping.reship_markup_percent' => 10.0,
    ]);

    Cache::forget('shipping.skydropx.token.sandbox');
    Mail::fake();
});

test('student from UADY or CERT Ticul is automatically provisioned for university personal delivery in Yucatan', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $student = $this->assignLegacyRole(User::factory()->create([
        'universidad_procedencia' => 'UADY',
    ]), 'alumno');

    $course = Course::create(['user_id' => $admin->id, 'title' => 'Curso Completo Medicina', 'slug' => 'curso-med', 'activo' => 'si']);
    $cohort = ScheduledCourse::create(['curso_id' => $course->id, 'user_id' => $admin->id, 'fecha_inicio' => now(), 'fecha_fin' => now()->addDays(30), 'precio' => 4000, 'activo' => 'si']);
    $cohort->setting()->create(['modality' => 'synchronous', 'includes_physical_material' => true]);

    $enrollment = Enrollment::create(['user_id' => $student->id, 'curso_programado_id' => $cohort->id, 'aceptado' => 'si']);
    $shipment = app(MaterialDeliveryProvisionService::class)->provisionForEnrollment($enrollment);

    expect($shipment)->not->toBeNull()
        ->and($shipment->delivery_mode)->toBe('classroom')
        ->and($shipment->status)->toBe('ready_for_classroom')
        ->and($shipment->yucatan_university_id)->not->toBeNull();
});

test('confirming home address requires disclaimer_accepted and saves disclaimer_accepted_at', function () {
    $student = $this->assignLegacyRole(User::factory()->create(), 'alumno');
    $course = Course::create(['user_id' => 1, 'title' => 'Curso Foráneo', 'slug' => 'curso-foraneo', 'activo' => 'si']);
    $cohort = ScheduledCourse::create(['curso_id' => $course->id, 'user_id' => 1, 'fecha_inicio' => now(), 'fecha_fin' => now()->addDays(30), 'precio' => 4000, 'activo' => 'si']);
    $enrollment = Enrollment::create(['user_id' => $student->id, 'curso_programado_id' => $cohort->id, 'aceptado' => 'si']);

    $shipment = MaterialShipment::create([
        'inscripcion_id' => $enrollment->id,
        'user_id' => $student->id,
        'curso_programado_id' => $cohort->id,
        'delivery_mode' => 'pending_choice',
        'status' => 'pending_student',
    ]);

    $payload = [
        'delivery_mode' => 'home',
        'recipient_name' => 'Ana López',
        'phone' => '5511223344',
        'street' => 'Reforma',
        'exterior_number' => '100',
        'neighborhood' => 'Juárez',
        'postal_code' => '06600',
        'city' => 'CDMX',
        'state' => 'CDMX',
    ];

    $this->actingAs($student)->post("/alumno/envios/{$shipment->id}/confirm", $payload)
        ->assertSessionHasErrors('disclaimer_accepted');

    $this->actingAs($student)->post("/alumno/envios/{$shipment->id}/confirm", array_merge($payload, ['disclaimer_accepted' => true]))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($shipment->fresh()->disclaimer_accepted_at)->not->toBeNull();
});

test('payment_settled=false blocks emit-label until admin toggles payment_settled', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $student = $this->assignLegacyRole(User::factory()->create(), 'alumno');
    $course = Course::create(['user_id' => $admin->id, 'title' => 'Curso Anticipo', 'slug' => 'curso-anticipo', 'activo' => 'si']);
    $cohort = ScheduledCourse::create(['curso_id' => $course->id, 'user_id' => $admin->id, 'fecha_inicio' => now(), 'fecha_fin' => now()->addDays(30), 'precio' => 4000, 'activo' => 'si']);
    $enrollment = Enrollment::create(['user_id' => $student->id, 'curso_programado_id' => $cohort->id, 'aceptado' => 'si']);

    $shipment = MaterialShipment::create([
        'inscripcion_id' => $enrollment->id,
        'user_id' => $student->id,
        'curso_programado_id' => $cohort->id,
        'delivery_mode' => 'home_shipping',
        'status' => 'ready_to_quote',
        'payment_settled' => false,
    ]);

    $this->actingAs($admin)
        ->post("/admin/envios/{$shipment->id}/emit-label", [
            'provider' => 'skydropx',
            'rate_id' => 'rate_1',
        ])
        ->assertSessionHasErrors('shipping');

    $this->actingAs($admin)->post("/admin/envios/{$shipment->id}/toggle-settled")->assertRedirect();
    expect($shipment->fresh()->payment_settled)->toBeTrue();
});

test('quote filters strictly to FedEx, DHL, Estafeta and flags cost cap and slow delivery', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $student = $this->assignLegacyRole(User::factory()->create(), 'alumno');
    $course = Course::create(['user_id' => $admin->id, 'title' => 'Curso Filtro', 'slug' => 'curso-filtro', 'activo' => 'si']);
    $cohort = ScheduledCourse::create(['curso_id' => $course->id, 'user_id' => $admin->id, 'fecha_inicio' => now(), 'fecha_fin' => now()->addDays(30), 'precio' => 4000, 'activo' => 'si']);
    $enrollment = Enrollment::create(['user_id' => $student->id, 'curso_programado_id' => $cohort->id, 'aceptado' => 'si']);
    app(ShippingOriginService::class)->saveOrigin(['name' => 'Sapius', 'phone' => '9991112233', 'email' => 'a@b.c', 'street' => 'C1', 'neighborhood' => 'Centro', 'postal_code' => '97000', 'city' => 'Mérida', 'state' => 'Yucatán']);
    $preset = ShippingPackagePreset::ensureDefaultExists();

    $shipment = MaterialShipment::create([
        'inscripcion_id' => $enrollment->id,
        'user_id' => $student->id,
        'curso_programado_id' => $cohort->id,
        'package_preset_id' => $preset->id,
        'delivery_mode' => 'home_shipping',
        'status' => 'ready_to_quote',
        'address_snapshot' => ['postal_code' => '06600', 'city' => 'CDMX', 'state' => 'CDMX', 'neighborhood' => 'Juárez'],
    ]);

    Http::fake([
        'https://sb-pro.skydropx.com/api/v1/oauth/token' => Http::response(['access_token' => 'tok'], 200),
        'https://sb-pro.skydropx.com/api/v1/quotations' => Http::response([
            'id' => 'q1',
            'is_completed' => true,
            'rates' => [
                ['id' => 'r_99', 'provider_name' => '99minutos', 'provider_service_name' => 'Eco', 'total' => '95.00', 'days' => 2],
                ['id' => 'r_est_slow', 'provider_name' => 'Estafeta', 'provider_service_name' => 'Terrestre', 'total' => '150.00', 'days' => 8],
                ['id' => 'r_dhl_ok', 'provider_name' => 'DHL', 'provider_service_name' => 'Express', 'total' => '210.00', 'days' => 2],
                ['id' => 'r_fedex_cap', 'provider_name' => 'FedEx', 'provider_service_name' => 'Priority', 'total' => '280.00', 'days' => 1],
            ],
        ], 201),
    ]);

    $this->actingAs($admin)->postJson("/admin/envios/{$shipment->id}/quote")
        ->assertOk()
        ->assertJsonCount(3, 'rates')
        ->assertJsonPath('rates.0.rate_id', 'r_est_slow')
        ->assertJsonPath('rates.0.is_slow_delivery', true)
        ->assertJsonPath('rates.1.rate_id', 'r_dhl_ok')
        ->assertJsonPath('rates.1.is_recommended', true)
        ->assertJsonPath('rates.2.rate_id', 'r_fedex_cap')
        ->assertJsonPath('rates.2.exceeds_cost_cap', true);
});

test('enable-reship calculates +10% hidden markup and student view hides base cost', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $student = $this->assignLegacyRole(User::factory()->create(), 'alumno');
    $course = Course::create(['user_id' => $admin->id, 'title' => 'Curso Reenvío', 'slug' => 'curso-reenvio', 'activo' => 'si']);
    $cohort = ScheduledCourse::create(['curso_id' => $course->id, 'user_id' => $admin->id, 'fecha_inicio' => now(), 'fecha_fin' => now()->addDays(30), 'precio' => 4000, 'activo' => 'si']);
    $enrollment = Enrollment::create(['user_id' => $student->id, 'curso_programado_id' => $cohort->id, 'aceptado' => 'si']);

    $shipment = MaterialShipment::create([
        'inscripcion_id' => $enrollment->id,
        'user_id' => $student->id,
        'curso_programado_id' => $cohort->id,
        'delivery_mode' => 'home_shipping',
        'status' => 'returned_to_origin',
    ]);

    $this->actingAs($admin)->post("/admin/envios/{$shipment->id}/enable-reship", ['base_cost' => 200])
        ->assertRedirect();

    $shipment->refresh();
    expect((float) $shipment->reship_base_cost)->toBe(200.0)
        ->and((float) $shipment->reship_charge_amount)->toBe(220.0)
        ->and($shipment->status)->toBe('awaiting_reship_payment');

    $this->actingAs($student)->get('/alumno/envios')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('shipments.0.requires_shipping_payment', true)
            ->where('shipments.0.shipping_payment_amount', 220)
            ->missing('shipments.0.reship_base_cost')
        );
});

test('admin can export university delivery list in PDF and Excel and schedule pickup', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $student = $this->assignLegacyRole(User::factory()->create(['universidad_procedencia' => 'UADY']), 'alumno');
    YucatanDeliveryUniversity::ensureDefaultUniversitiesExist();
    $uady = YucatanDeliveryUniversity::matchByName('UADY');

    $course = Course::create(['user_id' => $admin->id, 'title' => 'Curso UADY', 'slug' => 'curso-uady', 'activo' => 'si']);
    $cohort = ScheduledCourse::create(['curso_id' => $course->id, 'user_id' => $admin->id, 'fecha_inicio' => now(), 'fecha_fin' => now()->addDays(30), 'precio' => 4000, 'activo' => 'si']);
    $enrollment = Enrollment::create(['user_id' => $student->id, 'curso_programado_id' => $cohort->id, 'aceptado' => 'si']);

    $shipment = MaterialShipment::create([
        'inscripcion_id' => $enrollment->id,
        'user_id' => $student->id,
        'curso_programado_id' => $cohort->id,
        'yucatan_university_id' => $uady->id,
        'delivery_mode' => 'classroom',
        'status' => 'ready_for_classroom',
        'provider' => 'skydropx',
        'carrier' => 'DHL',
    ]);

    $this->actingAs($admin)->get("/admin/envios/universities/export?format=pdf&university_id={$uady->id}")
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $this->actingAs($admin)->get("/admin/envios/universities/export?format=excel&university_id={$uady->id}")
        ->assertOk();

    $this->actingAs($admin)->post('/admin/envios/pickups', [
        'shipment_ids' => [$shipment->id],
        'scheduled_date' => '2026-01-08',
    ])->assertRedirect();

    expect(ShippingPickup::count())->toBe(1)
        ->and($shipment->fresh()->pickup_scheduled_date->format('Y-m-d'))->toBe('2026-01-08');
});

test('syncTracking sends alert on failed delivery attempt and deadline command sends reminder', function () {
    $student = $this->assignLegacyRole(User::factory()->create(), 'alumno');
    $course = Course::create(['user_id' => 1, 'title' => 'Curso Alertas', 'slug' => 'curso-alertas', 'activo' => 'si']);
    $cohort = ScheduledCourse::create(['curso_id' => $course->id, 'user_id' => 1, 'fecha_inicio' => now(), 'fecha_fin' => now()->addDays(30), 'precio' => 4000, 'activo' => 'si']);
    $round = CohortDeliveryRound::create(['curso_programado_id' => $cohort->id, 'round_number' => 1, 'title' => 'Ronda 1', 'confirmation_deadline' => now()->addDay()]);
    $enrollment = Enrollment::create(['user_id' => $student->id, 'curso_programado_id' => $cohort->id, 'aceptado' => 'si']);

    $shipment = MaterialShipment::create([
        'inscripcion_id' => $enrollment->id,
        'user_id' => $student->id,
        'curso_programado_id' => $cohort->id,
        'delivery_round_id' => $round->id,
        'delivery_mode' => 'pending_choice',
        'status' => 'pending_student',
    ]);

    Artisan::call('shipping:send-deadline-reminders');
    Mail::assertSent(MaterialDeliveryReminderEmail::class);
    expect($shipment->fresh()->deadline_reminder_sent_at)->not->toBeNull();

    $shipment->update(['delivery_mode' => 'home_shipping', 'status' => 'in_transit', 'provider' => 'skydropx', 'tracking_number' => 'TRK-ALERT-1']);
    Http::fake([
        'https://sb-pro.skydropx.com/api/v1/oauth/token' => Http::response(['access_token' => 'tok'], 200),
        'https://sb-pro.skydropx.com/api/v1/shipments/tracking/TRK-ALERT-1' => Http::response([
            'data' => ['attributes' => ['status' => 'in_transit', 'events' => [['description' => '1er intento fallido - destinatario ausente']]]],
        ], 200),
    ]);

    app(ShippingManagerService::class)->syncTracking($shipment);
    Mail::assertSent(MaterialShipmentAlertEmail::class);
    expect($shipment->fresh()->incident_notified_at)->not->toBeNull();
});

it('retroactively provisions shipments for historical enrollments when physical material is enabled or synced', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $uadyStudent = User::factory()->create(['universidad_procedencia' => 'UADY']);
    $unamStudent = User::factory()->create(['universidad_procedencia' => 'UNAM']);

    $course = Course::create(['titulo' => 'Curso Histórico', 'identificador' => 'HIST-1', 'precio' => 1000]);
    $cohort = ScheduledCourse::create([
        'curso_id' => $course->id,
        'identificador' => 'HIST-C1',
        'fecha_inicio' => now()->subMonth(),
        'fecha_fin' => now()->addMonth(),
        'precio' => 1000,
        'activo' => 'si',
    ]);

    Enrollment::create([
        'user_id' => $uadyStudent->id,
        'curso_programado_id' => $cohort->id,
        'aceptado' => 'si',
        'estatus' => 'pagado',
        'fecha_inscripcion' => now()->subDays(20),
    ]);
    Enrollment::create([
        'user_id' => $unamStudent->id,
        'curso_programado_id' => $cohort->id,
        'aceptado' => 'si',
        'estatus' => 'pagado',
        'fecha_inscripcion' => now()->subDays(20),
    ]);

    expect(MaterialShipment::count())->toBe(0);

    $this->actingAs($admin)->patch("/admin/schedules/{$cohort->id}/settings", [
        'modality' => 'synchronous',
        'includes_physical_material' => true,
        'shipping_payment_mode' => 'included',
    ])->assertRedirect();

    expect(MaterialShipment::count())->toBe(2);
    expect(MaterialShipment::where('user_id', $uadyStudent->id)->first()->delivery_mode)->toBe('classroom');
    expect(MaterialShipment::where('user_id', $unamStudent->id)->first()->delivery_mode)->toBe('pending_choice');

    // Re-running sync endpoint must be idempotent (no duplicates)
    $this->actingAs($admin)->post('/admin/envios/sync-enrollments', [
        'scheduled_course_id' => $cohort->id,
    ])->assertRedirect();

    expect(MaterialShipment::count())->toBe(2);
});

it('allows updating a scheduled course with a long internal_id up to 255 chars', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $instructor = User::factory()->create();

    $course = Course::create(['titulo' => 'Curso Largo', 'identificador' => 'LONG-1', 'precio' => 6750]);
    $cohort = ScheduledCourse::create([
        'curso_id' => $course->id,
        'user_id' => $instructor->id,
        'identificador' => 'Inicial',
        'fecha_inicio' => now(),
        'fecha_fin' => now()->addMonths(2),
        'precio' => 6750,
        'activo' => 'si',
    ]);

    $longId = 'Curso EGEL Plus - Nutrición (Diciembre - Nacional - 2026) Grupo A';

    $this->actingAs($admin)->put("/admin/schedules/{$cohort->id}", [
        'instructor_id' => $instructor->id,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addMonths(2)->toDateString(),
        'price' => 6750,
        'internal_id' => $longId,
        'is_active' => '1',
        'msi_enabled' => '0',
        'msi_allow_with_coupons' => '1',
        'modality' => 'synchronous',
        'includes_physical_material' => true,
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($cohort->fresh()->identificador)->toBe($longId);
});

it('syncs unshipped shipments and clears exception fee when user university changes from Yucatan to outside Yucatan', function () {
    YucatanDeliveryUniversity::ensureDefaultUniversitiesExist();
    $uady = YucatanDeliveryUniversity::where('short_name', 'UADY')->first();

    $student = User::factory()->create(['universidad_procedencia' => $uady->name]);
    $student->assignRole('alumno');

    $course = Course::create(['titulo' => 'Curso Sync Uni', 'identificador' => 'SYNC-1', 'precio' => 1000]);
    $cohort = ScheduledCourse::create([
        'curso_id' => $course->id,
        'identificador' => 'SYNC-C1',
        'fecha_inicio' => now(),
        'fecha_fin' => now()->addMonth(),
        'precio' => 1000,
        'activo' => 'si',
    ]);
    $round = CohortDeliveryRound::create([
        'curso_programado_id' => $cohort->id,
        'round_number' => 1,
        'title' => 'Ronda 1',
        'is_active' => true,
    ]);
    $enrollment = Enrollment::create([
        'user_id' => $student->id,
        'curso_programado_id' => $cohort->id,
        'aceptado' => 'si',
        'estatus' => 'pagado',
        'fecha_inscripcion' => now(),
    ]);

    $shipment = MaterialShipment::create([
        'inscripcion_id' => $enrollment->id,
        'user_id' => $student->id,
        'curso_programado_id' => $cohort->id,
        'delivery_round_id' => $round->id,
        'university_name' => $uady->name,
        'yucatan_university_id' => $uady->id,
        'is_local_exception_shipping' => true,
        'delivery_mode' => MaterialShipment::MODE_HOME_SHIPPING,
        'status' => MaterialShipment::STATUS_AWAITING_EXCEPTION_PAYMENT,
        'reship_base_cost' => 182.70,
        'reship_charge_amount' => 200.97,
        'paid_by' => 'student',
        'address_snapshot' => ['postal_code' => '27000', 'city' => 'Torreon', 'state' => 'Coahuila'],
    ]);

    $this->actingAs($student)->put("/alumno/users/{$student->id}/updateComplete", [
        'nombre' => $student->nombre ?? 'Test',
        'apellido' => $student->apellido ?? 'User',
        'universidad_procedencia' => 'UNAM',
    ])->assertRedirect();

    $fresh = $shipment->fresh();
    expect($fresh->yucatan_university_id)->toBeNull()
        ->and($fresh->university_name)->toBe('UNAM')
        ->and($fresh->is_local_exception_shipping)->toBeFalse()
        ->and($fresh->reship_charge_amount)->toBeNull()
        ->and($fresh->paid_by)->toBe('sapius')
        ->and($fresh->delivery_mode)->toBe(MaterialShipment::MODE_HOME_SHIPPING)
        ->and($fresh->status)->toBe(MaterialShipment::STATUS_READY_TO_QUOTE);
});
