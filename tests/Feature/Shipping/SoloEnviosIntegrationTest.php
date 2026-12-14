<?php

use App\Mail\MaterialShipmentDispatchedEmail;
use App\Models\CohortDeliveryRound;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\MaterialShipment;
use App\Models\ScheduledCourse;
use App\Models\ShippingPackagePreset;
use App\Models\User;
use App\Services\Shipping\ShippingManagerService;
use App\Services\Shipping\ShippingOriginService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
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
        'shipping.default_provider' => 'solo_envios',
        'shipping.skydropx.client_id' => '',
        'shipping.skydropx.client_secret' => '',
        'shipping.soloenvios.client_id' => 'se_client_id',
        'shipping.soloenvios.client_secret' => 'se_client_secret',
        'shipping.soloenvios.sandbox' => true,
        'shipping.soloenvios.printing_format' => 'standard',
        'shipping.webhook_secret' => 'test-webhook-secret',
    ]);

    Cache::forget('shipping.soloenvios.token.sandbox');
    Cache::forget('shipping.skydropx.token.sandbox');
    Mail::fake();

    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $instructor = $this->assignLegacyRole(User::factory()->create(), 'instructor');
    $student = $this->assignLegacyRole(User::factory()->create([
        'email' => 'alumno.soloenvios@example.com',
        'name' => 'Alumno Solo Envios',
    ]), 'alumno');

    $course = Course::create([
        'user_id' => $admin->id,
        'title' => 'Curso Solo Envíos',
        'slug' => 'curso-solo-envios',
        'activo' => 'si',
    ]);

    $cohort = ScheduledCourse::create([
        'curso_id' => $course->id,
        'user_id' => $instructor->id,
        'fecha_inicio' => '2026-08-01',
        'fecha_fin' => '2026-09-01',
        'precio' => 2500,
        'activo' => 'si',
    ]);

    $round = CohortDeliveryRound::create([
        'curso_programado_id' => $cohort->id,
        'title' => 'Ronda 1',
        'round_number' => 1,
    ]);

    $enrollment = Enrollment::create([
        'user_id' => $student->id,
        'curso_programado_id' => $cohort->id,
        'aceptado' => 'si',
    ]);

    app(ShippingOriginService::class)->saveOrigin([
        'name' => 'Almacén Sapius',
        'company' => 'Sapius',
        'email' => 'logistica@sapius.test',
        'phone' => '9991112233',
        'street' => 'Calle 60',
        'ext_number' => '100',
        'neighborhood' => 'Centro',
        'city' => 'Mérida',
        'state' => 'Yucatán',
        'postal_code' => '97000',
        'country_code' => 'MX',
    ]);

    $preset = ShippingPackagePreset::create([
        'name' => 'Caja Estándar',
        'length_cm' => 30,
        'width_cm' => 22,
        'height_cm' => 8,
        'weight_kg' => 1.5,
        'declared_value' => 500,
        'sat_consignment_note' => '55101500',
        'sat_package_type' => '4G',
        'is_active' => true,
    ]);

    $shipment = MaterialShipment::create([
        'curso_programado_id' => $cohort->id,
        'delivery_round_id' => $round->id,
        'inscripcion_id' => $enrollment->id,
        'user_id' => $student->id,
        'package_preset_id' => $preset->id,
        'delivery_mode' => MaterialShipment::MODE_HOME_SHIPPING,
        'status' => MaterialShipment::STATUS_READY_TO_QUOTE,
        'address_snapshot' => [
            'recipient_name' => 'Nombre Muy Largo Que Excede Treinta Caracteres',
            'phone' => '5512345678',
            'street' => 'Av. Insurgentes Sur',
            'ext_number' => '1234',
            'neighborhood' => 'Del Valle',
            'city' => 'Ciudad de México',
            'state' => 'Ciudad de México',
            'postal_code' => '03100',
            'country_code' => 'MX',
            'references' => 'Portón blanco frente al parque con reja negra y timbre arriba',
        ],
    ]);

    $this->ctx = compact('admin', 'student', 'shipment');
});

test('soloenvios authenticates via oauth2, polls quotation, filters allowed carriers, and emits pdf label', function () {
    Storage::fake('local');

    Http::fake([
        'https://sb-app.soloenvios.com/api/v1/oauth/token' => Http::response([
            'access_token' => 'se_token_123',
            'token_type' => 'Bearer',
            'expires_in' => 7200,
        ], 200),
        'https://sb-app.soloenvios.com/api/v1/quotations' => Http::response([
            'id' => 'se-quot-001',
            'is_completed' => false,
        ], 201),
        'https://sb-app.soloenvios.com/api/v1/quotations/se-quot-001' => Http::response([
            'id' => 'se-quot-001',
            'is_completed' => true,
            'rates' => [
                [
                    'id' => 'se-rate-fedex',
                    'success' => true,
                    'provider_name' => 'fedex',
                    'provider_display_name' => 'FedEx',
                    'provider_service_name' => 'Express Saver',
                    'provider_service_code' => 'FEDEX_EXPRESS_SAVER',
                    'total' => 175.50,
                    'currency_code' => 'MXN',
                    'days' => 2,
                ],
                [
                    'id' => 'se-rate-jt',
                    'success' => true,
                    'provider_name' => 'jtexpress',
                    'provider_display_name' => 'J&T Express',
                    'provider_service_name' => 'Estándar',
                    'total' => 99.00,
                    'currency_code' => 'MXN',
                    'days' => 4,
                ],
            ],
        ], 200),
        'https://sb-app.soloenvios.com/api/v1/shipments' => Http::response([
            'data' => [
                'id' => 'se-ship-999',
                'attributes' => [
                    'workflow_status' => 'in_progress',
                ],
            ],
        ], 201),
        'https://sb-app.soloenvios.com/api/v1/shipments/se-ship-999' => Http::response([
            'data' => [
                'id' => 'se-ship-999',
                'attributes' => [
                    'workflow_status' => 'success',
                    'carrier_name' => 'FEDEX',
                    'master_tracking_number' => '778899001122',
                ],
            ],
            'included' => [
                [
                    'type' => 'package',
                    'attributes' => [
                        'tracking_number' => '778899001122',
                        'tracking_url_provider' => 'https://www.fedex.com/track?778899001122',
                        'label_url' => 'https://cdn.soloenvios.test/labels/se-ship-999.pdf',
                        'tracking_status' => 'created',
                    ],
                ],
            ],
        ], 200),
        'https://cdn.soloenvios.test/labels/se-ship-999.pdf' => Http::response('%PDF-1.4 soloenvios-label', 200),
    ]);

    /** @var ShippingManagerService $manager */
    $manager = app(ShippingManagerService::class);
    $quoted = $manager->quoteShipment($this->ctx['shipment']);

    expect($quoted['errors'])->toBeEmpty()
        ->and($quoted['rates'])->toHaveCount(1)
        ->and($quoted['rates'][0]['provider'])->toBe('solo_envios')
        ->and($quoted['rates'][0]['carrier_name'])->toBe('FedEx')
        ->and($quoted['rates'][0]['total'])->toBe(175.50);

    $updated = $manager->emitLabel(
        $this->ctx['shipment'],
        'solo_envios',
        'se-rate-fedex',
        'se-quot-001',
        175.50,
        'FedEx',
        'Express Saver'
    );

    expect($updated->provider)->toBe('solo_envios')
        ->and($updated->external_shipment_id)->toBe('se-ship-999')
        ->and($updated->tracking_number)->toBe('778899001122')
        ->and($updated->status)->toBe(MaterialShipment::STATUS_LABEL_CREATED)
        ->and($updated->label_local_path)->not->toBeNull();

    Mail::assertSent(MaterialShipmentDispatchedEmail::class);
});

test('soloenvios syncs tracking events, handles webhooks, and schedules v2 pickups', function () {
    $this->ctx['shipment']->update([
        'provider' => 'solo_envios',
        'carrier' => 'FedEx',
        'external_shipment_id' => 'se-ship-888',
        'tracking_number' => '9988776655',
        'status' => MaterialShipment::STATUS_LABEL_CREATED,
    ]);

    Http::fake([
        'https://sb-app.soloenvios.com/api/v1/oauth/token' => Http::response([
            'access_token' => 'se_token_456',
            'expires_in' => 7200,
        ], 200),
        'https://sb-app.soloenvios.com/api/v1/shipments/se-ship-888' => Http::response([
            'data' => [
                'id' => 'se-ship-888',
                'attributes' => [
                    'workflow_status' => 'success',
                    'carrier_name' => 'FEDEX',
                    'master_tracking_number' => '9988776655',
                ],
            ],
            'included' => [
                [
                    'type' => 'package',
                    'attributes' => [
                        'tracking_number' => '9988776655',
                        'tracking_status' => 'in_transit',
                    ],
                ],
            ],
        ], 200),
        'https://sb-app.soloenvios.com/api/v1/shipments/tracking*' => Http::response([
            'data' => [
                [
                    'id' => 'ev-1',
                    'attributes' => [
                        'status' => 'in_transit',
                        'description' => 'En tránsito hacia sucursal destino',
                        'location' => 'Mérida, YUC',
                        'created_at' => '2026-12-14T10:00:00Z',
                    ],
                ],
            ],
        ], 200),
        'https://sb-app.soloenvios.com/api/v2/pickups' => Http::response([
            'data' => [
                'id' => 'se-pickup-555',
                'attributes' => [
                    'status' => 'scheduled',
                ],
            ],
        ], 201),
    ]);

    $this->postJson('/api/webhooks/shipping/soloenvios', [
        'data' => [
            'id' => 'se-ship-888',
            'attributes' => ['master_tracking_number' => '9988776655'],
        ],
    ], ['X-Shipping-Webhook-Secret' => 'test-webhook-secret'])
        ->assertOk()
        ->assertJson(['ok' => true, 'matched' => true]);

    $this->ctx['shipment']->refresh();
    expect($this->ctx['shipment']->status)->toBe(MaterialShipment::STATUS_IN_TRANSIT)
        ->and($this->ctx['shipment']->tracking_events)->toHaveCount(1);

    /** @var ShippingManagerService $manager */
    $manager = app(ShippingManagerService::class);
    $pickups = $manager->schedulePickupForShipments(
        collect([$this->ctx['shipment']]),
        '2026-12-16',
        '09:00',
        '14:00',
        $this->ctx['admin']->id
    );

    expect($pickups)->toHaveCount(1)
        ->and($pickups[0]->external_pickup_id)->toBe('se-pickup-555')
        ->and($pickups[0]->status)->toBe('scheduled');
});
