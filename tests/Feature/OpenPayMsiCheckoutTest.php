<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\OpenPayWebhookController;
use App\Http\Controllers\User\CheckoutController;
use App\Mail\TarjetaEmail;
use App\Models\Category;
use App\Models\Course;
use App\Models\Discount;
use App\Models\Enrollment;
use App\Models\ScheduledCourse;
use App\Models\ScheduledCourseMsiConfig;
use App\Models\User;
use App\Services\OpenPayInstallmentService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Openpay\Data\OpenpayApiTransactionError;
use Tests\Concerns\CreatesLegacySchema;
use Tests\TestCase;

class OpenPayMsiCheckoutTest extends TestCase
{
    use CreatesLegacySchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAcademicSchema();
        $this->ensureMsiTable();
    }

    protected function ensureMsiTable(): void
    {
        if (! Schema::hasTable('scheduled_course_msi_configs')) {
            $migration = require database_path('migrations/2026_12_03_160000_create_scheduled_course_msi_configs_table.php');
            $migration->up();
        }
    }

    protected function createCohort(float $price = 1500.0): array
    {
        $category = Category::create([
            'name' => 'Cursos',
            'slug' => 'cursos',
        ]);

        $course = Course::create([
            'title' => 'Curso EGEL Nutrición',
            'description' => 'Preparación completa',
            'activo' => 'si',
            'category_id' => $category->id,
        ]);

        $scheduled = ScheduledCourse::create([
            'identificador' => 'NUT-2026-MSI',
            'curso_id' => $course->id,
            'category_id' => $category->id,
            'fecha_inicio' => now()->subDay(),
            'fecha_fin' => now()->addMonths(2),
            'precio' => $price,
            'activo' => 'si',
        ]);

        return [$category, $course, $scheduled];
    }

    public function test_installment_service_enforces_official_minimums_coupons_and_global_flag(): void
    {
        [, , $scheduled] = $this->createCohort(750.0);

        ScheduledCourseMsiConfig::create([
            'curso_programado_id' => $scheduled->id,
            'enabled' => true,
            'allowed_months' => [3, 6, 9, 12],
            'allow_with_coupons' => false,
        ]);

        $service = app(OpenPayInstallmentService::class);

        // At $750 MXN, only 3 ($300) and 6 ($600) are eligible; 9 ($900) and 12 ($1200) are excluded
        $options = $service->getCheckoutOptions($scheduled, 750.0, false);
        $this->assertTrue($options['enabled']);
        $this->assertFalse($options['disabledByCoupon']);
        $this->assertSame([3, 6], array_column($options['plans'], 'months'));
        $this->assertSame(125.0, $options['plans'][1]['monthlyAmount']);

        // With coupon when allow_with_coupons = false
        $couponOptions = $service->getCheckoutOptions($scheduled, 600.0, true);
        $this->assertTrue($couponOptions['disabledByCoupon']);
        $this->assertSame([], $couponOptions['plans']);

        // Global kill-switch disables MSI
        config()->set('openpay.msi_enabled', false);
        $globalOff = $service->getCheckoutOptions($scheduled, 750.0, false);
        $this->assertFalse($globalOff['enabled']);
        $this->assertSame([], $globalOff['plans']);

        config()->set('openpay.msi_enabled', true);

        // parseTipoPago & error translation
        $parsed = $service->parseTipoPago('tarjeta_6msi');
        $this->assertTrue($parsed['is_msi']);
        $this->assertSame(6, $parsed['installments']);
        $this->assertSame('Tarjeta (6 MSI)', $parsed['label']);

        $err3203 = $service->resolveOpenPayMsiError(3203);
        $this->assertNotNull($err3203);
        $this->assertTrue($err3203['suggest_single_payment']);

        $this->expectException(DomainException::class);
        $service->validateRequestedInstallments($scheduled, 750.0, false, 12);
    }

    public function test_admin_can_update_msi_config_for_scheduled_course(): void
    {
        $admin = $this->assignLegacyRole(User::factory()->create(['activo' => 'si']), 'admin');
        [, , $scheduled] = $this->createCohort(1800.0);

        $response = $this->actingAs($admin)->patch("/admin/schedules/{$scheduled->id}/msi", [
            'msi_enabled' => true,
            'msi_months' => [3, 6, 12],
            'msi_allow_with_coupons' => false,
        ]);

        $response->assertRedirect();

        $config = ScheduledCourseMsiConfig::where('curso_programado_id', $scheduled->id)->first();
        $this->assertNotNull($config);
        $this->assertTrue($config->enabled);
        $this->assertSame([3, 6, 12], $config->allowed_months);
        $this->assertFalse($config->allow_with_coupons);
    }

    public function test_catalog_and_checkout_expose_msi_props(): void
    {
        $student = $this->assignLegacyRole(User::factory()->create(['activo' => 'si']), 'alumno');
        [, , $scheduled] = $this->createCohort(1200.0);

        ScheduledCourseMsiConfig::create([
            'curso_programado_id' => $scheduled->id,
            'enabled' => true,
            'allowed_months' => [3, 6],
            'allow_with_coupons' => true,
        ]);

        $catalogResponse = $this->actingAs($student)->get('/alumno/cursos');
        $catalogResponse->assertOk();
        $catalogResponse->assertInertia(fn ($page) => $page
            ->component('User/Catalog/Index')
            ->where('courses.0.msi.enabled', true)
            ->where('courses.0.msi.maxMonths', 6)
            ->where('courses.0.msi.minMonthlyAmount', 200)
        );

        $checkoutResponse = $this->actingAs($student)->get("/alumno/checkout/{$scheduled->id}");
        $checkoutResponse->assertOk();
        $checkoutResponse->assertInertia(fn ($page) => $page
            ->component('User/Checkout/Index')
            ->where('msi.enabled', true)
            ->has('msi.plans', 2)
            ->where('msi.plans.1.months', 6)
            ->where('msi.plans.1.monthlyAmount', 200)
        );
    }

    public function test_process_pay_sends_payment_plan_and_records_msi_enrollment(): void
    {
        Mail::fake();

        $student = $this->assignLegacyRole(User::factory()->create(['activo' => 'si']), 'alumno');
        [, , $scheduled] = $this->createCohort(1200.0);

        ScheduledCourseMsiConfig::create([
            'curso_programado_id' => $scheduled->id,
            'enabled' => true,
            'allowed_months' => [3, 6],
            'allow_with_coupons' => true,
        ]);

        $capturedPayload = null;

        $fakeController = new class($capturedPayload) extends CheckoutController
        {
            public $captured;

            public function __construct(&$captured)
            {
                parent::__construct();
                $this->captured = &$captured;
            }

            protected function getOpenPayClient(Request $request)
            {
                $capturedRef = &$this->captured;

                return new class($capturedRef)
                {
                    public $charges;

                    public function __construct(&$capturedRef)
                    {
                        $this->charges = new class($capturedRef)
                        {
                            public $capturedRef;

                            public function __construct(&$capturedRef)
                            {
                                $this->capturedRef = &$capturedRef;
                            }

                            public function create(array $data)
                            {
                                $this->capturedRef = $data;

                                return (object) [
                                    'id' => 'tr_msi_6_test',
                                    'status' => 'completed',
                                    'order_id' => $data['order_id'],
                                    'amount' => $data['amount'],
                                    'payment_plan' => (object) ['payments' => 6],
                                    'payment_method' => (object) [],
                                ];
                            }
                        };
                    }
                };
            }
        };

        $this->app->instance(CheckoutController::class, $fakeController);

        $response = $this->actingAs($student)->post('/alumno/payout', [
            'curso_id' => $scheduled->id,
            'token_id' => 'tok_test_123456',
            'device_session_id' => 'dev_test_123456',
            'installments' => 6,
        ]);

        $response->assertRedirect();
        $this->assertNotNull($capturedPayload);
        $this->assertSame(['payments' => 6], $capturedPayload['payment_plan'] ?? null);

        $enrollment = Enrollment::where('user_id', $student->id)
            ->where('curso_programado_id', $scheduled->id)
            ->first();

        $this->assertNotNull($enrollment);
        $this->assertSame('tarjeta_6msi', $enrollment->tipo_pago);
        $this->assertSame('tr_msi_6_test', $enrollment->referencia);

        Mail::assertSent(TarjetaEmail::class, function ($mail) {
            return ($mail->datos['installments'] ?? null) === 6
                && ($mail->datos['monthly_amount'] ?? null) === 200.0;
        });
    }

    public function test_process_pay_rejects_tampered_installments_when_coupon_disallows_msi(): void
    {
        $student = $this->assignLegacyRole(User::factory()->create(['activo' => 'si']), 'alumno');
        [, , $scheduled] = $this->createCohort(1000.0);

        ScheduledCourseMsiConfig::create([
            'curso_programado_id' => $scheduled->id,
            'enabled' => true,
            'allowed_months' => [3, 6],
            'allow_with_coupons' => false,
        ]);

        Discount::create([
            'clave' => 'DESC10',
            'descuento' => 10,
            'limite' => 5,
            'curso_programado_id' => $scheduled->id,
            'activo' => 'si',
        ]);

        $response = $this->actingAs($student)
            ->withSession([
                'cupon_code' => 'DESC10',
                'cupon_curso_id' => $scheduled->id,
            ])
            ->from("/alumno/checkout/{$scheduled->id}")
            ->post('/alumno/payout', [
                'curso_id' => $scheduled->id,
                'token_id' => 'tok_test_123456',
                'device_session_id' => 'dev_test_123456',
                'installments' => 3,
            ]);

        $response->assertRedirect("/alumno/checkout/{$scheduled->id}");
        $response->assertSessionHas('error');
        $this->assertDatabaseCount('inscripciones', 0);
    }

    public function test_process_pay_translates_openpay_3203_error_with_single_payment_fallback(): void
    {
        $student = $this->assignLegacyRole(User::factory()->create(['activo' => 'si']), 'alumno');
        [, , $scheduled] = $this->createCohort(1200.0);

        ScheduledCourseMsiConfig::create([
            'curso_programado_id' => $scheduled->id,
            'enabled' => true,
            'allowed_months' => [3, 6],
            'allow_with_coupons' => true,
        ]);

        $fakeController = new class extends CheckoutController
        {
            protected function getOpenPayClient(Request $request)
            {
                return new class
                {
                    public $charges;

                    public function __construct()
                    {
                        $this->charges = new class
                        {
                            public function create(array $data)
                            {
                                throw new OpenpayApiTransactionError('Invalid promotion for such card type', 3203);
                            }
                        };
                    }
                };
            }
        };

        $this->app->instance(CheckoutController::class, $fakeController);

        $response = $this->actingAs($student)
            ->from("/alumno/checkout/{$scheduled->id}")
            ->post('/alumno/payout', [
                'curso_id' => $scheduled->id,
                'token_id' => 'tok_debit_123',
                'device_session_id' => 'dev_123',
                'installments' => 3,
            ]);

        $response->assertRedirect("/alumno/checkout/{$scheduled->id}");
        $response->assertSessionHas('msi_fallback_suggested', true);
        $response->assertSessionHas('error', fn ($msg) => str_contains((string) $msg, 'débito'));
    }

    public function test_webhook_records_msi_installments_from_verified_payment_plan(): void
    {
        Mail::fake();

        $student = $this->assignLegacyRole(User::factory()->create(['activo' => 'si']), 'alumno');
        [, , $scheduled] = $this->createCohort(1800.0);

        $controller = new class extends OpenPayWebhookController
        {
            protected function verifyTransactionWithOpenPay(string $transactionId): ?array
            {
                return [
                    'id' => $transactionId,
                    'status' => 'completed',
                    'order_id' => 'checkout-'.$this->testUserId.'-'.$this->testCourseId.'-'.time(),
                    'amount' => 1800.0,
                    'currency' => 'MXN',
                    'method' => 'card',
                    'payment_plan' => ['payments' => 6],
                ];
            }

            public int $testUserId = 0;

            public int $testCourseId = 0;
        };
        $controller->testUserId = $student->id;
        $controller->testCourseId = $scheduled->id;

        $this->app->instance(OpenPayWebhookController::class, $controller);

        $response = $this->postJson('/api/webhooks/openpay', [
            'type' => 'charge.succeeded',
            'transaction' => ['id' => 'tr_webhook_msi_6'],
        ]);

        $response->assertOk()->assertJson(['status' => 'success']);

        $enrollment = Enrollment::where('user_id', $student->id)
            ->where('curso_programado_id', $scheduled->id)
            ->first();

        $this->assertNotNull($enrollment);
        $this->assertSame('tarjeta_6msi', $enrollment->tipo_pago);
    }
}
