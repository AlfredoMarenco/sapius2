<?php

use App\Models\Category;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\SatInvoice;
use App\Models\ScheduledCourse;
use App\Models\User;
use App\Models\UserFiscalProfile;
use App\Services\Invoicing\ConstanciaFiscalParserService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesLegacySchema;

uses(CreatesLegacySchema::class);

beforeEach(function () {
    $this->setUpAcademicSchema();
    $this->seedLegacyRoles();

    if (! Schema::hasTable('descuentos')) {
        Schema::create('descuentos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('curso_programado_id')->index();
            $table->string('clave', 50);
            $table->decimal('descuento', 8, 2)->default(0);
            $table->integer('limite')->default(10);
            $table->string('activo', 4)->default('si');
            $table->timestamps();
        });
    }

    if (! Schema::hasTable('user_fiscal_profiles')) {
        Schema::create('user_fiscal_profiles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->string('person_type', 16)->default('fisica');
            $table->string('rfc', 13)->index();
            $table->string('legal_name', 255);
            $table->string('tax_regime', 5);
            $table->string('postal_code', 5);
            $table->string('default_cfdi_use', 5)->default('G03');
            $table->string('default_payment_form', 5)->default('04');
            $table->string('billing_email', 180)->nullable();
            $table->string('constancia_pdf_path', 255)->nullable();
            $table->timestamp('constancia_uploaded_at')->nullable();
            $table->timestamps();
        });
    }

    if (! Schema::hasTable('sat_invoices')) {
        Schema::create('sat_invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->unsignedBigInteger('issued_by_user_id')->nullable();
            $table->string('invoice_scope', 20)->default('individual');
            $table->string('source_type', 32)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('provider', 24)->default('facturapi');
            $table->boolean('is_live')->default(false);
            $table->string('facturapi_invoice_id', 80)->nullable()->unique();
            $table->string('uuid', 64)->nullable()->index();
            $table->string('series', 25)->nullable();
            $table->string('folio_number', 40)->nullable();
            $table->string('status', 24)->default('valid');
            $table->string('cancellation_status', 32)->nullable();
            $table->string('cancellation_motive', 4)->nullable();
            $table->string('substitution_uuid', 64)->nullable();
            $table->string('receiver_rfc', 13)->index();
            $table->string('receiver_legal_name', 255);
            $table->string('receiver_tax_regime', 5);
            $table->string('receiver_postal_code', 5);
            $table->string('cfdi_use', 5);
            $table->string('payment_form', 5);
            $table->string('payment_method', 5)->default('PUE');
            $table->string('currency', 5)->default('MXN');
            $table->decimal('subtotal', 12, 2);
            $table->decimal('tax_amount', 12, 2);
            $table->decimal('total', 12, 2);
            $table->string('tax_mode', 16)->default('iva_16');
            $table->string('concept_description', 500);
            $table->string('product_key', 16)->default('86101700');
            $table->string('global_periodicity', 16)->nullable();
            $table->string('global_month', 4)->nullable();
            $table->unsignedSmallInteger('global_year')->nullable();
            $table->string('pdf_local_path', 255)->nullable();
            $table->string('xml_local_path', 255)->nullable();
            $table->json('raw_response')->nullable();
            $table->timestamp('stamped_at')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->timestamps();
        });
    }

    if (! Schema::hasTable('sat_invoice_items')) {
        Schema::create('sat_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sat_invoice_id')->index();
            $table->string('source_type', 32)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('description', 500);
            $table->string('product_key', 16);
            $table->string('unit_key', 10)->default('E48');
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_price', 12, 2);
            $table->decimal('total_amount', 12, 2);
            $table->string('tax_mode', 16)->default('iva_16');
            $table->timestamps();
        });
    }

    config(['invoicing.facturapi.api_key' => 'sk_test_sapius_123456']);
});

test('student can save fiscal profile and constancia parser extracts SAT fields', function () {
    $student = $this->assignLegacyRole(User::factory()->create(), 'alumno');

    $this->actingAs($student)
        ->put('/settings/fiscal', [
            'rfc' => 'lohm950101abc',
            'legal_name' => 'Maria Fernanda Lopez Hernandez',
            'tax_regime' => '612',
            'postal_code' => '97000',
            'default_cfdi_use' => 'G03',
            'default_payment_form' => '04',
            'billing_email' => 'fernanda@example.com',
        ])
        ->assertRedirect();

    $profile = UserFiscalProfile::where('user_id', $student->id)->first();
    expect($profile)->not->toBeNull();
    expect($profile->rfc)->toBe('LOHM950101ABC');
    expect($profile->legal_name)->toBe('MARIA FERNANDA LOPEZ HERNANDEZ');
    expect($profile->person_type)->toBe('fisica');

    $parser = app(ConstanciaFiscalParserService::class);
    $parsed = $parser->parseText("
        CONSTANCIA DE SITUACIÓN FISCAL
        RFC: LOHM950101ABC
        Nombre (s): MARIA FERNANDA
        Primer Apellido: LOPEZ
        Segundo Apellido: HERNANDEZ
        Código Postal: 97000
        Regímenes:
        Régimen Simplificado de Confianza
    ");

    expect($parsed['detected'])->toBeTrue();
    expect($parsed['rfc'])->toBe('LOHM950101ABC');
    expect($parsed['legal_name'])->toBe('MARIA FERNANDA LOPEZ HERNANDEZ');
    expect($parsed['postal_code'])->toBe('97000');
    expect($parsed['tax_regime'])->toBe('626');
});

test('student can self-invoice current month purchase, download pdf/xml, and admin can cancel or issue global invoice', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $student = $this->assignLegacyRole(User::factory()->create(), 'alumno');
    $category = Category::create(['name' => 'Cursos', 'slug' => 'cursos']);

    UserFiscalProfile::create([
        'user_id' => $student->id,
        'person_type' => 'fisica',
        'rfc' => 'LOHM950101ABC',
        'legal_name' => 'MARIA FERNANDA LOPEZ HERNANDEZ',
        'tax_regime' => '612',
        'postal_code' => '97000',
        'default_cfdi_use' => 'G03',
        'default_payment_form' => '04',
        'billing_email' => $student->email,
    ]);

    $course = Course::create([
        'user_id' => $admin->id,
        'title' => 'Curso EGEL Plus Medicina',
        'slug' => 'curso-egel-med',
        'activo' => 'si',
    ]);

    $cohort = ScheduledCourse::create([
        'curso_id' => $course->id,
        'category_id' => $category->id,
        'user_id' => $admin->id,
        'identificador' => 'MED-2026-A',
        'fecha_inicio' => now(),
        'fecha_fin' => now()->addMonths(2),
        'precio' => 2500.00,
        'activo' => 'si',
    ]);

    $enrollment = Enrollment::create([
        'user_id' => $student->id,
        'curso_programado_id' => $cohort->id,
        'aceptado' => 'si',
        'referencia' => 'tr_openpay_12345',
        'tipo_pago' => 'tarjeta',
    ]);

    Http::fake([
        'https://www.facturapi.io/v2/invoices' => Http::response([
            'id' => 'fact_inv_001',
            'uuid' => '11111111-2222-3333-4444-555555555555',
            'series' => 'F',
            'folio_number' => 101,
            'status' => 'valid',
        ], 200),
        'https://www.facturapi.io/v2/invoices/fact_inv_001/pdf' => Http::response('%PDF-1.4 fake-pdf', 200),
        'https://www.facturapi.io/v2/invoices/fact_inv_001/xml' => Http::response('<cfdi:Comprobante/>', 200),
        'https://www.facturapi.io/v2/invoices/fact_inv_001?motive=02' => Http::response([
            'id' => 'fact_inv_001',
            'status' => 'canceled',
            'cancellation_status' => 'accepted',
        ], 200),
    ]);

    $this->actingAs($student)
        ->post('/alumno/facturacion/emitir', [
            'source_type' => 'enrollment',
            'source_id' => $enrollment->id,
            'cfdi_use' => 'G03',
            'payment_form' => '04',
        ])
        ->assertRedirect();

    $invoice = SatInvoice::first();
    expect($invoice)->not->toBeNull();
    expect($invoice->uuid)->toBe('11111111-2222-3333-4444-555555555555');
    expect($invoice->total)->toBe(2500.0);

    $this->actingAs($student)
        ->get("/alumno/facturacion/{$invoice->id}/pdf")
        ->assertOk();

    $this->actingAs($student)
        ->get("/alumno/facturacion/{$invoice->id}/xml")
        ->assertOk();

    // Admin cancels the invoice
    $this->actingAs($admin)
        ->post("/admin/facturacion/{$invoice->id}/cancelar", [
            'motive' => '02',
        ])
        ->assertRedirect();

    expect($invoice->fresh()->status)->toBe(SatInvoice::STATUS_CANCELED);
});
