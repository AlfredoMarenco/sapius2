<?php

use App\Models\Pride;
use App\Models\PublicFaq;
use App\Models\PublicPrideSubmission;
use App\Models\PublicPricingPackage;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    foreach ([
        'database/migrations/0001_01_01_000000_create_users_table.php',
        'database/migrations/2026_04_04_051336_create_landing_prides_table.php',
        'database/migrations/2026_11_29_150000_create_public_pricing_packages_table.php',
        'database/migrations/2026_11_29_150001_create_public_faqs_table.php',
        'database/migrations/2026_11_29_150002_create_public_site_settings_table.php',
        'database/migrations/2026_11_29_150003_create_public_pride_submissions_table.php',
    ] as $migrationPath) {
        $this->artisan('migrate', ['--path' => $migrationPath]);
    }

    $this->admin = User::factory()->create([
        'role' => 'admin',
        'activo' => 'si',
        'validado' => 'si',
    ]);
});

test('public landing pages render 200 OK with dynamic props', function () {
    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Welcome')->has('kpis', 5));
    $this->get('/egel-plus-nutricion')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/CourseLanding')->has('pricingPackages'));
    $this->get('/egel-plus-medicina')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/CourseLanding')->has('pricingPackages'));
    $this->get('/guias-nutricion')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/GuiasLanding')->has('pricingPackages'));
    $this->get('/simuladores-medicina')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/SimuladoresLanding')->has('pricingPackages'));
    $this->get('/preguntas-frecuentes')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/Faq')->has('compactProducts'));
    $this->get('/contacto')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/Contact')->has('contactSettings'));
    $this->get('/orgullo-sapius')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/Pride')->has('prideStats', 3));
    $this->get('/privacidad')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/Legal')->has('legalDoc'));
});

test('admin can manage pricing packages and changes reflect on public course landing', function () {
    $this->actingAs($this->admin)
        ->post('/admin/configuraciones/packages', [
            'page_scope' => 'egel-nutricion',
            'section_group' => 'top',
            'title' => 'Paquete Especial Test',
            'ribbon' => 'NUEVO',
            'price' => '$1,234 MXN',
            'payment_note' => 'Un solo pago',
            'description' => 'Descripción de prueba',
            'cta_label' => 'Comprar',
            'cta_mode' => 'buy',
            'border_variant' => 'coral',
            'is_active' => true,
        ])
        ->assertRedirect();

    $pkg = PublicPricingPackage::where('title', 'Paquete Especial Test')->first();
    expect($pkg)->not->toBeNull();

    $this->get('/egel-plus-nutricion')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('pricingPackages.0.title', 'Paquete Especial Test')
            ->where('pricingPackages.0.price', '$1,234 MXN')
        );

    $this->actingAs($this->admin)
        ->delete("/admin/configuraciones/packages/{$pkg->id}")
        ->assertRedirect();

    expect(PublicPricingPackage::find($pkg->id))->toBeNull();
});

test('admin can manage faqs and public site settings', function () {
    $this->actingAs($this->admin)
        ->post('/admin/configuraciones/faqs', [
            'group_key' => 'antes-de-comprar',
            'category_title' => 'Categoría Test',
            'question' => '¿Pregunta de prueba CMS?',
            'answer' => 'Respuesta de prueba CMS.',
            'is_active' => true,
        ])
        ->assertRedirect();

    expect(PublicFaq::where('question', '¿Pregunta de prueba CMS?')->exists())->toBeTrue();

    $this->actingAs($this->admin)
        ->post('/admin/configuraciones/site-settings', [
            'group_key' => 'contact',
            'payload' => [
                'whatsapp_phone' => '521112223344',
                'display_phone' => '+ 52 111 222 3344',
                'email_sales' => 'ventas@sapius.com.mx',
            ],
        ])
        ->assertRedirect();

    $this->get('/contacto')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('contactSettings.whatsapp_phone', '521112223344')
            ->where('contactSettings.email_sales', 'ventas@sapius.com.mx')
        );
});

test('visitor can submit pride story and admin can approve it into prides table', function () {
    $this->post('/orgullo-sapius/postular', [
        'name' => 'Dra. Laura Méndez',
        'headline' => 'EGEL Medicina · Sobresaliente',
        'testimonial' => 'Los simuladores me ayudaron a lograrlo.',
        'email' => 'laura@example.com',
        'rating' => 5,
    ])->assertRedirect();

    $submission = PublicPrideSubmission::where('name', 'Dra. Laura Méndez')->first();
    expect($submission)->not->toBeNull();
    expect($submission->status)->toBe('pending');

    $this->actingAs($this->admin)
        ->post("/admin/configuraciones/pride-submissions/{$submission->id}/approve")
        ->assertRedirect();

    $submission->refresh();
    expect($submission->status)->toBe('approved');
    expect(Pride::where('name', 'Dra. Laura Méndez')->exists())->toBeTrue();
});
