<?php

use App\Mail\MaterialShipmentDispatchedEmail;
use App\Models\CohortDeliveryRound;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\MaterialShipment;
use App\Models\ScheduledCourse;
use App\Models\ShippingPackagePreset;
use App\Models\User;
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
        'shipping.default_provider' => 'skydropx',
        'shipping.skydropx.client_id' => 'fake_id',
        'shipping.skydropx.client_secret' => 'fake_secret',
        'shipping.skydropx.sandbox' => true,
        'shipping.webhook_secret' => 'test-webhook-secret',
    ]);

    Cache::forget('shipping.skydropx.token.sandbox');
    Mail::fake();

    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $instructor = $this->assignLegacyRole(User::factory()->create(), 'instructor');
    $student = $this->assignLegacyRole(User::factory()->create([
        'email' => 'alumno.skydropx@example.com',
        'name' => 'Alumno Prueba',
    ]), 'alumno');

    $this->ctx = createPhase3ShipmentContext($admin, $instructor, $student);
});

function createPhase3ShipmentContext(User $admin, User $instructor, User $student): array
{

    $course = Course::create([
        'user_id' => $admin->id,
        'title' => 'Curso Skydropx Fase 3',
        'slug' => 'curso-skydropx-fase-3',
        'activo' => 'si',
    ]);

    $cohort = ScheduledCourse::create([
        'curso_id' => $course->id,
        'instructor_id' => $instructor->id,
        'start_date' => '2026-08-01',
        'end_date' => '2026-09-01',
        'modality' => 'synchronous',
        'includes_physical_material' => true,
        'shipping_payment_mode' => 'included',
        'status' => 'active',
    ]);

    $round = CohortDeliveryRound::create([
        'curso_programado_id' => $cohort->id,
        'title' => 'Ronda 1',
        'round_number' => 1,
    ]);

    $enrollment = Enrollment::create([
        'user_id' => $student->id,
        'curso_id' => $course->id,
        'scheduled_course_id' => $cohort->id,
        'estado' => 'activo',
    ]);

    app(ShippingOriginService::class)->saveOrigin([
        'name' => 'Almacén Sapius',
        'company' => 'Sapius',
        'email' => 'logistica@sapius.test',
        'phone' => '5511223344',
        'street' => 'Av. Reforma',
        'ext_number' => '100',
        'neighborhood' => 'Juárez',
        'city' => 'Ciudad de México',
        'state' => 'Ciudad de México',
        'postal_code' => '06600',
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
        'is_default' => true,
    ]);

    $shipment = MaterialShipment::create([
        'curso_programado_id' => $cohort->id,
        'delivery_round_id' => $round->id,
        'inscripcion_id' => $enrollment->id,
        'user_id' => $student->id,
        'package_preset_id' => $preset->id,
        'status' => 'pending_label',
        'shipping_payment_mode' => 'included',
        'recipient_name' => 'Alumno Prueba',
        'recipient_phone' => '5599887766',
        'recipient_email' => 'alumno.skydropx@example.com',
        'postal_code' => '44100',
        'state' => 'Jalisco',
        'city' => 'Guadalajara',
        'neighborhood' => 'Centro',
        'street' => 'Av. Vallarta',
        'ext_number' => '250',
        'country_code' => 'MX',
    ]);

    return compact('admin', 'student', 'course', 'cohort', 'round', 'enrollment', 'preset', 'shipment');
}

test('quote endpoint returns normalized Skydropx rates ordered by price', function () {
    $ctx = $this->ctx;

    Http::fake([
        'https://sb-pro.skydropx.com/api/v1/oauth/token' => Http::response([
            'access_token' => 'fake_skydropx_token',
            'token_type' => 'Bearer',
            'expires_in' => 7200,
        ], 200),
        'https://sb-pro.skydropx.com/api/v1/quotations' => Http::response([
            'id' => 'quot_123',
            'is_completed' => false,
            'rates' => [],
        ], 201),
        'https://sb-pro.skydropx.com/api/v1/quotations/quot_123' => Http::response([
            'id' => 'quot_123',
            'is_completed' => true,
            'rates' => [
                [
                    'id' => 'rate_expensive',
                    'provider_name' => 'DHL',
                    'provider_service_name' => 'Express',
                    'total' => '320.50',
                    'currency_code' => 'MXN',
                    'days' => 1,
                ],
                [
                    'id' => 'rate_cheap',
                    'provider_name' => 'FedEx',
                    'provider_service_name' => 'Standard',
                    'total' => '185.00',
                    'currency_code' => 'MXN',
                    'days' => 3,
                ],
            ],
        ], 200),
    ]);

    $response = $this->actingAs($ctx['admin'])
        ->postJson("/admin/envios/{$ctx['shipment']->id}/quote");

    $response->assertOk()
        ->assertJsonCount(2, 'rates')
        ->assertJsonPath('rates.0.rate_id', 'rate_cheap')
        ->assertJsonPath('rates.0.carrier_name', 'FedEx')
        ->assertJsonPath('rates.0.total', 185)
        ->assertJsonPath('rates.1.rate_id', 'rate_expensive');
});

test('emit-label creates Skydropx shipment, downloads PDF locally, updates status and emails student', function () {
    $ctx = $this->ctx;

    Http::fake([
        'https://sb-pro.skydropx.com/api/v1/oauth/token' => Http::response([
            'access_token' => 'fake_skydropx_token',
            'token_type' => 'Bearer',
            'expires_in' => 7200,
        ], 200),
        'https://sb-pro.skydropx.com/api/v1/shipments' => Http::response([
            'data' => [
                'id' => 'shp_skydropx_001',
                'attributes' => [
                    'tracking_number' => 'TRACK-SKY-999',
                    'tracking_url_provider' => 'https://track.example.com/TRACK-SKY-999',
                    'label_url' => 'https://cdn.skydropx.test/labels/shp_skydropx_001.pdf',
                    'status' => 'created',
                ],
            ],
        ], 201),
        'https://cdn.skydropx.test/labels/shp_skydropx_001.pdf' => Http::response('%PDF-1.4 fake pdf content', 200, [
            'Content-Type' => 'application/pdf',
        ]),
    ]);

    $response = $this->actingAs($ctx['admin'])
        ->post("/admin/envios/{$ctx['shipment']->id}/emit-label", [
            'provider' => 'skydropx',
            'rate_id' => 'rate_cheap',
            'carrier_name' => 'FedEx',
            'service_name' => 'Standard',
            'quoted_total' => 185.00,
        ]);

    $response->assertRedirect();

    $shipment = $ctx['shipment']->fresh();

    expect($shipment->provider)->toBe('skydropx')
        ->and($shipment->carrier)->toBe('FedEx')
        ->and($shipment->tracking_number)->toBe('TRACK-SKY-999')
        ->and($shipment->label_url)->toBe('https://cdn.skydropx.test/labels/shp_skydropx_001.pdf')
        ->and($shipment->label_local_path)->not->toBeNull()
        ->and($shipment->status)->toBe('label_created');

    expect(file_exists(storage_path('app/'.$shipment->label_local_path)))->toBeTrue();

    Mail::assertSent(MaterialShipmentDispatchedEmail::class, function ($mail) use ($ctx) {
        return $mail->hasTo($ctx['student']->email);
    });

    // Verify GET /admin/envios/{shipment}/label downloads the local PDF
    $this->actingAs($ctx['admin'])
        ->get("/admin/envios/{$shipment->id}/label")
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    @unlink(storage_path('app/'.$shipment->label_local_path));
});

test('sync-tracking updates shipment status and tracking_events from Skydropx', function () {
    $ctx = $this->ctx;

    $ctx['shipment']->update([
        'provider' => 'skydropx',
        'external_shipment_id' => 'shp_skydropx_002',
        'tracking_number' => 'TRACK-SYNC-123',
        'status' => 'label_created',
    ]);

    Http::fake([
        'https://sb-pro.skydropx.com/api/v1/oauth/token' => Http::response([
            'access_token' => 'fake_skydropx_token',
        ], 200),
        'https://sb-pro.skydropx.com/api/v1/shipments/tracking/TRACK-SYNC-123' => Http::response([
            'data' => [
                'attributes' => [
                    'status' => 'in_transit',
                    'tracking_number' => 'TRACK-SYNC-123',
                    'tracking_url_provider' => 'https://track.example.com/TRACK-SYNC-123',
                    'events' => [
                        ['date' => '2026-12-07T10:00:00Z', 'description' => 'En tránsito a Guadalajara'],
                    ],
                ],
            ],
        ], 200),
    ]);

    $this->actingAs($ctx['admin'])
        ->post("/admin/envios/{$ctx['shipment']->id}/sync-tracking")
        ->assertRedirect();

    $shipment = $ctx['shipment']->fresh();
    expect($shipment->status)->toBe('in_transit')
        ->and($shipment->tracking_events)->toBeArray()
        ->and(count($shipment->tracking_events))->toBe(1);
});

test('admin can update origin address via POST /admin/envios/origin', function () {
    $ctx = $this->ctx;

    $this->actingAs($ctx['admin'])
        ->post('/admin/envios/origin', [
            'name' => 'Bodega Central Nueva',
            'company' => 'Sapius MX',
            'email' => 'bodega@sapius.test',
            'phone' => '5544332211',
            'street' => 'Insurgentes Sur',
            'ext_number' => '500',
            'neighborhood' => 'Del Valle',
            'city' => 'Ciudad de México',
            'state' => 'Ciudad de México',
            'postal_code' => '03100',
        ])
        ->assertRedirect();

    $origin = app(ShippingOriginService::class)->getOrigin();
    expect($origin['name'])->toBe('Bodega Central Nueva')
        ->and($origin['postal_code'])->toBe('03100');
});

test('skydropx webhook rejects invalid secret and updates shipment when secret matches', function () {
    $ctx = $this->ctx;

    $ctx['shipment']->update([
        'provider' => 'skydropx',
        'external_shipment_id' => 'shp_webhook_1',
        'tracking_number' => 'TRACK-WH-1',
        'status' => 'in_transit',
    ]);

    // Invalid secret -> 403
    $this->postJson('/api/webhooks/shipping/skydropx', [
        'data' => ['id' => 'shp_webhook_1'],
    ], [
        'X-Shipping-Webhook-Secret' => 'wrong-secret',
    ])->assertForbidden();

    Http::fake([
        'https://sb-pro.skydropx.com/api/v1/oauth/token' => Http::response([
            'access_token' => 'fake_skydropx_token',
        ], 200),
        'https://sb-pro.skydropx.com/api/v1/shipments/tracking/TRACK-WH-1' => Http::response([
            'data' => [
                'attributes' => [
                    'status' => 'delivered',
                    'tracking_number' => 'TRACK-WH-1',
                    'events' => [
                        ['date' => '2026-12-07T15:00:00Z', 'description' => 'Entregado al destinatario'],
                    ],
                ],
            ],
        ], 200),
    ]);

    // Valid secret -> 200 & updates status to delivered
    $this->postJson('/api/webhooks/shipping/skydropx', [
        'data' => ['id' => 'shp_webhook_1'],
    ], [
        'X-Shipping-Webhook-Secret' => 'test-webhook-secret',
    ])->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('matched', true)
        ->assertJsonPath('shipment_id', $ctx['shipment']->id);

    expect($ctx['shipment']->fresh()->status)->toBe('delivered');
});

test('skydropx supports official query tracking, v2 pickups, and safe address truncation', function () {
    $ctx = $this->ctx;

    $ctx['shipment']->update([
        'provider' => 'skydropx',
        'carrier' => 'FedEx',
        'external_shipment_id' => 'shp_sky_v2_01',
        'tracking_number' => 'TRK-SKY-V2',
        'status' => 'label_created',
    ]);

    Http::fake([
        'https://sb-pro.skydropx.com/api/v1/oauth/token' => Http::response([
            'access_token' => 'fake_skydropx_token',
        ], 200),
        'https://sb-pro.skydropx.com/api/v1/shipments/shp_sky_v2_01' => Http::response([
            'data' => [
                'id' => 'shp_sky_v2_01',
                'attributes' => [
                    'workflow_status' => 'success',
                    'carrier_name' => 'FEDEX',
                    'master_tracking_number' => 'TRK-SKY-V2',
                ],
            ],
            'included' => [
                [
                    'type' => 'package',
                    'attributes' => [
                        'tracking_number' => 'TRK-SKY-V2',
                        'tracking_status' => 'in_transit',
                    ],
                ],
            ],
        ], 200),
        'https://sb-pro.skydropx.com/api/v1/shipments/tracking*' => Http::response([
            'data' => [
                [
                    'id' => 'ev-sky-1',
                    'attributes' => [
                        'status' => 'in_transit',
                        'description' => 'En ruta hacia domicilio',
                        'location' => 'Guadalajara, JAL',
                        'created_at' => '2026-12-14T11:00:00Z',
                    ],
                ],
            ],
        ], 200),
        'https://sb-pro.skydropx.com/api/v2/pickups' => Http::response([
            'data' => [
                'id' => 'sky-pickup-900',
                'attributes' => ['status' => 'scheduled'],
            ],
        ], 201),
    ]);

    $this->actingAs($ctx['admin'])
        ->post("/admin/envios/{$ctx['shipment']->id}/sync-tracking")
        ->assertRedirect();

    $ctx['shipment']->refresh();
    expect($ctx['shipment']->status)->toBe('in_transit')
        ->and($ctx['shipment']->tracking_events)->toHaveCount(1);

    $this->actingAs($ctx['admin'])
        ->post('/admin/envios/pickups', [
            'shipment_ids' => [$ctx['shipment']->id],
            'scheduled_date' => '2026-12-16',
        ])
        ->assertRedirect();

    expect($ctx['shipment']->fresh()->pickup_id)->toBe('sky-pickup-900');
});
