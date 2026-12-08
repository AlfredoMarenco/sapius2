<?php

use App\Models\CohortDeliveryRound;
use App\Models\Course;
use App\Models\CourseDefaultSetting;
use App\Models\Enrollment;
use App\Models\MaterialShipment;
use App\Models\ScheduledCourse;
use App\Models\ShippingPackagePreset;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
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
});

test('admin can save course_default_settings on course store and update and ScheduledCourseController exposes courseDefaults', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');

    $this->actingAs($admin)
        ->post('/admin/cursos', [
            'title' => 'Curso Con Material',
            'slug' => 'curso-con-material',
            'default_modality' => 'synchronous',
            'default_includes_physical_material' => true,
            'default_shipping_payment_mode' => 'capped',
            'default_shipping_max_covered_amount' => 250.50,
            'default_physical_material_notes' => 'Incluye 2 manuales impresos',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $course = Course::where('titulo', 'Curso Con Material')->firstOrFail();
    $defaults = CourseDefaultSetting::where('curso_id', $course->id)->first();

    expect($defaults)->not->toBeNull()
        ->and($defaults->default_modality)->toBe('synchronous')
        ->and($defaults->default_includes_physical_material)->toBeTrue()
        ->and($defaults->default_shipping_payment_mode)->toBe('capped')
        ->and((float) $defaults->default_shipping_max_covered_amount)->toBe(250.50)
        ->and($defaults->default_physical_material_notes)->toBe('Incluye 2 manuales impresos');

    $this->actingAs($admin)
        ->put("/admin/cursos/{$course->id}", [
            'title' => 'Curso Con Material Actualizado',
            'slug' => 'curso-con-material',
            'default_modality' => 'asynchronous',
            'default_includes_physical_material' => true,
            'default_shipping_payment_mode' => 'included',
            'default_shipping_max_covered_amount' => null,
            'default_physical_material_notes' => 'Guía actualizada',
        ])
        ->assertRedirect();

    $defaults->refresh();
    expect($defaults->default_modality)->toBe('asynchronous')
        ->and($defaults->default_shipping_payment_mode)->toBe('included');

    $this->actingAs($admin)
        ->get('/admin/registro/programacion')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('courseDefaults.'.$course->id)
            ->where('courseDefaults.'.$course->id.'.default_modality', 'asynchronous')
            ->where('courseDefaults.'.$course->id.'.default_includes_physical_material', true)
        );
});

test('creating cohort with includes_physical_material creates default CohortDeliveryRound and PATCH settings syncs rounds', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $instructor = $this->assignLegacyRole(User::factory()->create(), 'instructor');

    $course = Course::create([
        'user_id' => $admin->id,
        'title' => 'EGEL Derecho',
        'slug' => 'egel-derecho',
        'activo' => 'si',
    ]);

    $this->actingAs($admin)
        ->post("/admin/courses/{$course->id}/schedules", [
            'curso_id' => $course->id,
            'instructor_id' => $instructor->id,
            'start_date' => '2026-06-01',
            'end_date' => '2026-07-01',
            'price' => 4500,
            'is_active' => true,
            'modality' => 'synchronous',
            'has_zoom_advisories' => true,
            'includes_physical_material' => true,
            'shipping_payment_mode' => 'included',
        ])
        ->assertRedirect();

    $schedule = ScheduledCourse::latest('id')->firstOrFail();
    $rounds = CohortDeliveryRound::where('curso_programado_id', $schedule->id)->get();

    expect($rounds)->toHaveCount(1)
        ->and($rounds->first()->round_number)->toBe(1)
        ->and($rounds->first()->title)->toBe('Entrega Inicial');

    $firstRoundId = $rounds->first()->id;

    $this->actingAs($admin)
        ->patch("/admin/schedules/{$schedule->id}/settings", [
            'modality' => 'synchronous',
            'has_zoom_advisories' => true,
            'includes_physical_material' => true,
            'shipping_payment_mode' => 'included',
            'delivery_rounds' => [
                [
                    'id' => $firstRoundId,
                    'round_number' => 1,
                    'title' => 'Primera Entrega (Guía)',
                    'confirmation_deadline' => '2026-06-10 18:00:00',
                    'scheduled_dispatch_date' => '2026-06-12',
                    'notes' => 'Envío inicial',
                ],
                [
                    'round_number' => 2,
                    'title' => 'Segunda Entrega (Simulador)',
                    'confirmation_deadline' => '2026-06-20 18:00:00',
                    'scheduled_dispatch_date' => '2026-06-22',
                    'notes' => 'Segundo envío',
                ],
            ],
        ])
        ->assertRedirect();

    $synced = CohortDeliveryRound::where('curso_programado_id', $schedule->id)
        ->orderBy('round_number')
        ->get();

    expect($synced)->toHaveCount(2)
        ->and($synced[0]->id)->toBe($firstRoundId)
        ->and($synced[0]->title)->toBe('Primera Entrega (Guía)')
        ->and($synced[1]->round_number)->toBe(2)
        ->and($synced[1]->title)->toBe('Segunda Entrega (Simulador)');
});

test('manualEnroll with home, classroom, none and custom package_preset_id creates MaterialShipment and updateEnrollmentDelivery updates it', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $studentHome = $this->assignLegacyRole(User::factory()->create(), 'alumno');
    $studentClassroom = $this->assignLegacyRole(User::factory()->create(), 'alumno');
    $studentNone = $this->assignLegacyRole(User::factory()->create(), 'alumno');

    $course = Course::create([
        'user_id' => $admin->id,
        'title' => 'Curso Kits',
        'slug' => 'curso-kits',
        'activo' => 'si',
    ]);

    $schedule = ScheduledCourse::create([
        'curso_id' => $course->id,
        'user_id' => $admin->id,
        'fecha_inicio' => now(),
        'fecha_fin' => now()->addDays(30),
        'precio' => 3500,
        'activo' => 'si',
    ]);

    $schedule->setting()->create([
        'modality' => 'synchronous',
        'has_zoom_advisories' => true,
        'includes_physical_material' => true,
        'shipping_payment_mode' => 'included',
    ]);

    $round = CohortDeliveryRound::create([
        'curso_programado_id' => $schedule->id,
        'round_number' => 1,
        'title' => 'Entrega 1',
    ]);

    $preset = ShippingPackagePreset::create([
        'name' => 'Kit Premium',
        'weight_kg' => 2.5,
        'length_cm' => 30,
        'width_cm' => 25,
        'height_cm' => 10,
        'is_default' => false,
    ]);

    $this->actingAs($admin)
        ->post("/admin/curso-programado/{$schedule->id}/manual-enroll", [
            'user_id' => $studentHome->id,
            'payment_method' => 'transfer',
            'amount' => 3500,
            'delivery_mode' => 'home',
            'package_preset_id' => $preset->id,
        ])
        ->assertRedirect();

    $enrollmentHome = Enrollment::where('user_id', $studentHome->id)->firstOrFail();
    $shipmentHome = MaterialShipment::where('inscripcion_id', $enrollmentHome->id)->firstOrFail();

    expect($shipmentHome->delivery_mode)->toBe('home')
        ->and($shipmentHome->status)->toBe('pending_student')
        ->and($shipmentHome->package_preset_id)->toBe($preset->id)
        ->and($shipmentHome->delivery_round_id)->toBe($round->id);

    $this->actingAs($admin)
        ->post("/admin/curso-programado/{$schedule->id}/manual-enroll", [
            'user_id' => $studentClassroom->id,
            'payment_method' => 'cash',
            'amount' => 3500,
            'delivery_mode' => 'classroom',
        ])
        ->assertRedirect();

    $enrollmentClassroom = Enrollment::where('user_id', $studentClassroom->id)->firstOrFail();
    $shipmentClassroom = MaterialShipment::where('inscripcion_id', $enrollmentClassroom->id)->firstOrFail();

    expect($shipmentClassroom->delivery_mode)->toBe('classroom')
        ->and($shipmentClassroom->status)->toBe('ready_for_classroom');

    $this->actingAs($admin)
        ->post("/admin/curso-programado/{$schedule->id}/manual-enroll", [
            'user_id' => $studentNone->id,
            'payment_method' => 'cash',
            'amount' => 3500,
            'delivery_mode' => 'none',
        ])
        ->assertRedirect();

    $enrollmentNone = Enrollment::where('user_id', $studentNone->id)->firstOrFail();
    $shipmentNone = MaterialShipment::where('inscripcion_id', $enrollmentNone->id)->firstOrFail();

    expect($shipmentNone->delivery_mode)->toBe('none')
        ->and($shipmentNone->status)->toBe('pending_student');

    // Update enrollment delivery mode and preset
    $this->actingAs($admin)
        ->post("/admin/curso-programado/{$schedule->id}/enrollments/{$enrollmentNone->id}/delivery", [
            'delivery_mode' => 'home_shipping',
            'package_preset_id' => $preset->id,
        ])
        ->assertRedirect();

    $shipmentNone->refresh();
    expect($shipmentNone->delivery_mode)->toBe('home_shipping')
        ->and($shipmentNone->status)->toBe('ready_to_quote')
        ->and($shipmentNone->package_preset_id)->toBe($preset->id);
});

test('student confirms home address before and after confirmation_deadline', function () {
    $studentOnTime = $this->assignLegacyRole(User::factory()->create(), 'alumno');
    $studentLate = $this->assignLegacyRole(User::factory()->create(), 'alumno');

    $course = Course::create([
        'user_id' => 1,
        'title' => 'Curso Envíos',
        'slug' => 'curso-envios',
        'activo' => 'si',
    ]);

    $schedule = ScheduledCourse::create([
        'curso_id' => $course->id,
        'user_id' => 1,
        'fecha_inicio' => now(),
        'fecha_fin' => now()->addDays(30),
        'precio' => 3000,
        'activo' => 'si',
    ]);

    $roundOnTime = CohortDeliveryRound::create([
        'curso_programado_id' => $schedule->id,
        'round_number' => 1,
        'title' => 'Ronda En Tiempo',
        'confirmation_deadline' => now()->addDays(3),
    ]);

    $roundLate = CohortDeliveryRound::create([
        'curso_programado_id' => $schedule->id,
        'round_number' => 2,
        'title' => 'Ronda Fuera de Corte',
        'confirmation_deadline' => now()->subDays(2),
    ]);

    $enrollOnTime = Enrollment::create([
        'user_id' => $studentOnTime->id,
        'curso_programado_id' => $schedule->id,
        'status' => 'active',
        'payment_status' => 'paid',
    ]);

    $enrollLate = Enrollment::create([
        'user_id' => $studentLate->id,
        'curso_programado_id' => $schedule->id,
        'status' => 'active',
        'payment_status' => 'paid',
    ]);

    $shipmentOnTime = MaterialShipment::create([
        'inscripcion_id' => $enrollOnTime->id,
        'user_id' => $studentOnTime->id,
        'curso_programado_id' => $schedule->id,
        'delivery_round_id' => $roundOnTime->id,
        'delivery_mode' => 'home',
        'status' => 'pending_confirmation',
    ]);

    $shipmentLate = MaterialShipment::create([
        'inscripcion_id' => $enrollLate->id,
        'user_id' => $studentLate->id,
        'curso_programado_id' => $schedule->id,
        'delivery_round_id' => $roundLate->id,
        'delivery_mode' => 'home',
        'status' => 'pending_confirmation',
    ]);

    // Student sees scheduled round on /alumno/envios
    $this->actingAs($studentOnTime)
        ->get('/alumno/envios')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('shipments', 1)
            ->where('shipments.0.id', $shipmentOnTime->id)
            ->where('shipments.0.delivery_round.title', 'Ronda En Tiempo')
        );

    $addressPayload = [
        'delivery_mode' => 'home_shipping',
        'disclaimer_accepted' => true,
        'recipient_name' => 'Ana López',
        'phone' => '5512345678',
        'street' => 'Av. Reforma',
        'ext_number' => '123',
        'neighborhood' => 'Juárez',
        'postal_code' => '06600',
        'city' => 'Ciudad de México',
        'state' => 'CDMX',
    ];

    $this->actingAs($studentOnTime)
        ->post("/alumno/envios/{$shipmentOnTime->id}/confirm", $addressPayload)
        ->assertRedirect();

    $shipmentOnTime->refresh();
    expect($shipmentOnTime->status)->toBe('ready_to_quote')
        ->and($shipmentOnTime->is_late_cutoff)->toBeFalse();

    // Confirming after deadline sets is_late_cutoff = true without blocking
    $this->actingAs($studentLate)
        ->post("/alumno/envios/{$shipmentLate->id}/confirm", $addressPayload)
        ->assertRedirect();

    $shipmentLate->refresh();
    expect($shipmentLate->status)->toBe('ready_to_quote')
        ->and($shipmentLate->is_late_cutoff)->toBeTrue();
});

test('student confirms classroom and admin marks classroom delivered', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $student = $this->assignLegacyRole(User::factory()->create(), 'alumno');

    $course = Course::create([
        'user_id' => $admin->id,
        'title' => 'Curso Aula',
        'slug' => 'curso-aula',
        'activo' => 'si',
    ]);

    $schedule = ScheduledCourse::create([
        'curso_id' => $course->id,
        'user_id' => $admin->id,
        'fecha_inicio' => now(),
        'fecha_fin' => now()->addDays(30),
        'precio' => 3000,
        'activo' => 'si',
    ]);

    $enrollment = Enrollment::create([
        'user_id' => $student->id,
        'curso_programado_id' => $schedule->id,
        'status' => 'active',
        'payment_status' => 'paid',
    ]);

    $shipment = MaterialShipment::create([
        'inscripcion_id' => $enrollment->id,
        'user_id' => $student->id,
        'curso_programado_id' => $schedule->id,
        'delivery_mode' => 'home',
        'status' => 'pending_confirmation',
    ]);

    $this->actingAs($student)
        ->post("/alumno/envios/{$shipment->id}/confirm", [
            'delivery_mode' => 'classroom',
        ])
        ->assertRedirect();

    $shipment->refresh();
    expect($shipment->delivery_mode)->toBe('classroom')
        ->and($shipment->status)->toBe('ready_for_classroom');

    $this->actingAs($admin)
        ->post("/admin/envios/{$shipment->id}/classroom-deliver")
        ->assertRedirect();

    $shipment->refresh();
    expect($shipment->status)->toBe('delivered')
        ->and($shipment->delivered_by_user_id)->toBe($admin->id)
        ->and($shipment->delivered_at)->not->toBeNull();
});

test('student cannot edit shipment when status is label_created or classroom_delivered (422)', function () {
    $student = $this->assignLegacyRole(User::factory()->create(), 'alumno');

    $course = Course::create([
        'user_id' => 1,
        'title' => 'Curso Bloqueado',
        'slug' => 'curso-bloqueado',
        'activo' => 'si',
    ]);

    $schedule = ScheduledCourse::create([
        'curso_id' => $course->id,
        'user_id' => 1,
        'fecha_inicio' => now(),
        'fecha_fin' => now()->addDays(30),
        'precio' => 3000,
        'activo' => 'si',
    ]);

    $enrollment = Enrollment::create([
        'user_id' => $student->id,
        'curso_programado_id' => $schedule->id,
        'status' => 'active',
        'payment_status' => 'paid',
    ]);

    $shipmentLabelCreated = MaterialShipment::create([
        'inscripcion_id' => $enrollment->id,
        'user_id' => $student->id,
        'curso_programado_id' => $schedule->id,
        'delivery_mode' => 'home_shipping',
        'status' => 'label_created',
        'tracking_number' => 'TRK-12345',
    ]);

    $shipmentClassroomDelivered = MaterialShipment::create([
        'inscripcion_id' => $enrollment->id,
        'user_id' => $student->id,
        'curso_programado_id' => $schedule->id,
        'delivery_mode' => 'classroom',
        'status' => 'delivered',
    ]);

    $this->actingAs($student)
        ->post("/alumno/envios/{$shipmentLabelCreated->id}/confirm", [
            'delivery_mode' => 'classroom',
        ])
        ->assertSessionHasErrors('delivery_mode');

    $this->actingAs($student)
        ->post("/alumno/envios/{$shipmentClassroomDelivered->id}/confirm", [
            'delivery_mode' => 'classroom',
        ])
        ->assertSessionHasErrors('delivery_mode');
});

test('admin can CRUD shipping_package_presets and non-admins are blocked from /admin/envios', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $student = $this->assignLegacyRole(User::factory()->create(), 'alumno');

    // Non-admin blocked from /admin/envios
    $studentResponse = $this->actingAs($student)->get('/admin/envios');
    expect($studentResponse->status())->toBeIn([403, 302]);

    // Admin creates preset
    $this->actingAs($admin)
        ->post('/admin/envios/presets', [
            'name' => 'Caja Estándar',
            'weight_kg' => 1.5,
            'length_cm' => 25,
            'width_cm' => 20,
            'height_cm' => 8,
            'is_active' => true,
        ])
        ->assertRedirect();

    $preset = ShippingPackagePreset::where('name', 'Caja Estándar')->firstOrFail();
    expect($preset->is_active)->toBeTrue();

    // Admin updates preset
    $this->actingAs($admin)
        ->put("/admin/envios/presets/{$preset->id}", [
            'name' => 'Caja Grande',
            'weight_kg' => 3.0,
            'length_cm' => 35,
            'width_cm' => 30,
            'height_cm' => 12,
            'is_active' => false,
        ])
        ->assertRedirect();

    $preset->refresh();
    expect($preset->name)->toBe('Caja Grande')
        ->and((float) $preset->weight_kg)->toBe(3.0)
        ->and($preset->is_active)->toBeFalse();

    // Admin deletes preset
    $this->actingAs($admin)
        ->delete("/admin/envios/presets/{$preset->id}")
        ->assertRedirect();

    $preset->refresh();
    expect($preset->is_active)->toBeFalse();
});

test('GET /admin/envios returns flat mapped shipments array without querying missing users.name column and accepts weight_grams', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $student = $this->assignLegacyRole(User::factory()->create([
        'nombre' => 'Carlos',
        'apellido' => 'Mendoza',
    ]), 'alumno');

    $course = Course::create([
        'user_id' => $admin->id,
        'title' => 'Curso Admin Envíos',
        'slug' => 'curso-admin-envios',
        'activo' => 'si',
    ]);

    $schedule = ScheduledCourse::create([
        'curso_id' => $course->id,
        'user_id' => $admin->id,
        'fecha_inicio' => now(),
        'fecha_fin' => now()->addDays(30),
        'precio' => 3000,
        'activo' => 'si',
    ]);

    $enrollment = Enrollment::create([
        'user_id' => $student->id,
        'curso_programado_id' => $schedule->id,
        'status' => 'active',
        'payment_status' => 'paid',
    ]);

    $shipment = MaterialShipment::create([
        'inscripcion_id' => $enrollment->id,
        'user_id' => $student->id,
        'curso_programado_id' => $schedule->id,
        'delivery_mode' => 'home_shipping',
        'status' => 'ready_to_quote',
        'address_snapshot' => [
            'street' => 'Av. Juárez',
            'ext_number' => '45',
            'neighborhood' => 'Centro',
            'postal_code' => '06000',
            'city' => 'CDMX',
            'state' => 'CDMX',
        ],
    ]);

    $this->actingAs($admin)
        ->get('/admin/envios?search=Carlos')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/MaterialDelivery/Index')
            ->has('shipments', 1)
            ->where('shipments.0.id', $shipment->id)
            ->where('shipments.0.student_name', 'Carlos Mendoza')
            ->where('shipments.0.course_title', 'Curso Admin Envíos')
            ->where('shipments.0.delivery_mode', 'home')
            ->where('shipments.0.address_summary', 'Av. Juárez #45, Col. Centro, CP 06000, CDMX, CDMX')
        );

    $this->actingAs($admin)
        ->post('/admin/envios/presets', [
            'name' => 'Kit 750g',
            'weight_grams' => 750,
            'length_cm' => 25,
            'width_cm' => 20,
            'height_cm' => 10,
        ])
        ->assertRedirect();

    $preset = ShippingPackagePreset::where('name', 'Kit 750g')->firstOrFail();
    expect((float) $preset->weight_kg)->toBe(0.75);
});

test('student confirms address using React payload (delivery_mode=home, exterior_number) and receives savedAddress', function () {
    $student = $this->assignLegacyRole(User::factory()->create(), 'alumno');

    $course = Course::create([
        'user_id' => 1,
        'title' => 'Curso React Alumno',
        'slug' => 'curso-react-alumno',
        'activo' => 'si',
    ]);

    $schedule = ScheduledCourse::create([
        'curso_id' => $course->id,
        'user_id' => 1,
        'fecha_inicio' => now(),
        'fecha_fin' => now()->addDays(30),
        'precio' => 3000,
        'activo' => 'si',
    ]);

    $enrollment = Enrollment::create([
        'user_id' => $student->id,
        'curso_programado_id' => $schedule->id,
        'status' => 'active',
        'payment_status' => 'paid',
    ]);

    $shipment = MaterialShipment::create([
        'inscripcion_id' => $enrollment->id,
        'user_id' => $student->id,
        'curso_programado_id' => $schedule->id,
        'delivery_mode' => 'pending_choice',
        'status' => 'pending_student',
    ]);

    $this->actingAs($student)
        ->post("/alumno/envios/{$shipment->id}/confirm", [
            'delivery_mode' => 'home',
            'disclaimer_accepted' => true,
            'recipient_name' => 'Sofía Ruiz',
            'phone' => '5511223344',
            'street' => 'Insurgentes',
            'exterior_number' => '123',
            'interior_number' => '4B',
            'neighborhood' => 'Roma',
            'postal_code' => '06700',
            'city' => 'Ciudad de México',
            'state' => 'CDMX',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $shipment->refresh();
    expect($shipment->delivery_mode)->toBe('home_shipping')
        ->and($shipment->status)->toBe('ready_to_quote');

    $this->actingAs($student)
        ->get('/alumno/envios')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('User/MaterialDelivery/Index')
            ->where('savedAddress.exterior_number', '123')
            ->where('savedAddress.interior_number', '4B')
            ->where('shipments.0.delivery_mode', 'home')
            ->where('shipments.0.address.exterior_number', '123')
        );
});
