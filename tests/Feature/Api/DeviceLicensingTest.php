<?php

namespace Tests\Feature\Api;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ScheduledCourse;
use App\Models\User;
use App\Models\UserDevice;
use App\Models\UserPlatformLicense;
use App\Services\DeviceLicenseService;
use App\Services\PublicSiteSettingsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesLegacySchema;
use Tests\TestCase;

class DeviceLicensingTest extends TestCase
{
    use CreatesLegacySchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAcademicSchema();
        $this->seedLegacyRoles();

        if (! Schema::hasTable('course_default_settings')) {
            Schema::create('course_default_settings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('curso_id')->unique();
                $table->string('modality')->nullable();
                $table->boolean('is_asynchronous')->default(false);
                $table->boolean('has_zoom_advisories')->default(false);
                $table->boolean('includes_physical_material')->default(false);
                $table->string('shipping_payment_mode')->nullable();
                $table->text('physical_material_notes')->nullable();
                $table->boolean('is_in_review')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('scheduled_course_settings')) {
            Schema::create('scheduled_course_settings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('curso_programado_id')->unique();
                $table->string('modality')->nullable();
                $table->boolean('is_asynchronous')->default(false);
                $table->boolean('has_zoom_advisories')->default(false);
                $table->boolean('includes_physical_material')->default(false);
                $table->string('shipping_payment_mode')->nullable();
                $table->text('physical_material_notes')->nullable();
                $table->boolean('is_in_review')->default(false);
                $table->timestamps();
            });
        }
    }

    private function createStudent(string $username, bool $withApprovedEnrollment = true): User
    {
        $user = User::create([
            'first_name' => 'Alumno',
            'last_name' => 'Licencia',
            'username' => $username,
            'email' => "{$username}@sapius.test",
            'password' => Hash::make('secret123'),
            'activo' => 'si',
        ]);
        $user->email_verified_at = now();
        $user->save();
        $this->assignLegacyRole($user, 'alumno');

        if ($withApprovedEnrollment) {
            $course = Course::firstOrCreate(
                ['titulo' => 'Curso Licencia Test'],
                ['slug' => 'curso-licencia-test', 'activo' => 'si']
            );
            $scheduled = ScheduledCourse::firstOrCreate(
                ['curso_id' => $course->id, 'identificador' => 'LIC-2026'],
                [
                    'precio' => 1500,
                    'activo' => 'si',
                    'fecha_inicio' => now()->subDay(),
                    'fecha_fin' => now()->addMonths(6),
                ]
            );
            Enrollment::create([
                'user_id' => $user->id,
                'curso_programado_id' => $scheduled->id,
                'aceptado' => 'si',
                'tipo_pago' => 'tarjeta',
                'referencia' => 'REF-'.$username,
            ]);
        }

        return $user;
    }

    public function test_student_without_approved_enrollment_receives_license_required(): void
    {
        $user = $this->createStudent('no_course_user', false);
        $user->api_token = 'tok-no-course';
        $user->save();

        $res = $this->withHeaders(['Authorization' => 'Bearer tok-no-course'])
            ->postJson('/api/validate-mac', [
                'mac_address' => 'mob-and-1122334455667788',
                'platform' => 'android',
                'device_name' => 'Galaxy S24',
            ]);

        $res->assertStatus(403)
            ->assertJsonPath('success', false)
            ->assertJsonPath('license_required', true)
            ->assertJsonPath('pending_request', false);
    }

    public function test_student_with_approved_enrollment_gets_base_slots_for_windows_and_android(): void
    {
        $user = $this->createStudent('base_license_user');
        $user->api_token = 'tok-base-1';
        $user->save();

        $this->withHeaders(['Authorization' => 'Bearer tok-base-1'])
            ->postJson('/api/validate-mac', [
                'mac_address' => 'AA:BB:CC:DD:EE:01',
                'platform' => 'windows',
                'device_name' => 'Laptop Casa',
                'app_version' => '2.3.12',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('platform', 'windows')
            ->assertJsonPath('license.used_slots', 1)
            ->assertJsonPath('license.allowed_slots', 1);

        $this->withHeaders(['Authorization' => 'Bearer tok-base-1'])
            ->postJson('/api/validate-mac', [
                'mac_address' => 'mob-and-aabbccddeeff0011',
                'platform' => 'android',
                'device_name' => 'Pixel 9',
                'app_version' => '1.0.0',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('platform', 'android')
            ->assertJsonPath('license.used_slots', 1)
            ->assertJsonPath('license.allowed_slots', 1);

        $this->assertSame(2, UserPlatformLicense::where('user_id', $user->id)->count());
        $this->assertSame(2, UserDevice::where('user_id', $user->id)->where('status', 'active')->count());
    }

    public function test_second_device_on_same_platform_is_rejected_with_store_compliant_message(): void
    {
        $user = $this->createStudent('limit_user');
        $user->api_token = 'tok-limit-1';
        $user->save();

        $this->withHeaders(['Authorization' => 'Bearer tok-limit-1'])
            ->postJson('/api/validate-mac', [
                'mac_address' => 'mob-and-1111111111111111',
                'platform' => 'android',
            ])->assertOk();

        $res = $this->withHeaders(['Authorization' => 'Bearer tok-limit-1'])
            ->postJson('/api/validate-mac', [
                'mac_address' => 'mob-and-2222222222222222',
                'platform' => 'android',
            ]);

        $res->assertStatus(403)
            ->assertJsonPath('success', false)
            ->assertJsonPath('limit_reached', true)
            ->assertJsonPath('pending_request', true)
            ->assertJsonPath('used_slots', 1)
            ->assertJsonPath('allowed_slots', 1);

        $msg = strtolower((string) $res->json('message'));
        $this->assertStringNotContainsString('checkout', $msg);
        $this->assertStringNotContainsString('precio', $msg);
        $this->assertStringNotContainsString('comprar', $msg);
        $this->assertStringNotContainsString('$', $msg);
    }

    public function test_extra_android_slot_allows_second_phone_with_single_concurrent_session(): void
    {
        $user = $this->createStudent('two_phones_user');
        $user->api_token = 'tok-phone-1';
        $user->save();

        $service = app(DeviceLicenseService::class);
        $service->grantExtraSlot($user, 'android', 1);

        // Phone 1 binds & gets stream token
        $this->withHeaders(['Authorization' => 'Bearer tok-phone-1'])
            ->postJson('/api/validate-mac', [
                'mac_address' => 'mob-and-phone11111111111',
                'platform' => 'android',
                'device_name' => 'Teléfono 1',
            ])->assertOk();

        $streamRes = $this->withHeaders([
            'Authorization' => 'Bearer tok-phone-1',
            'X-Sapius-MAC' => 'mob-and-phone11111111111',
        ])->postJson('/api/mobile/stream-token')->assertOk();
        $oldStreamToken = (string) $streamRes->json('data.stream_token');
        $this->assertNotEmpty($oldStreamToken);

        // Phone 2 logs in -> rotates api_token
        $login2 = $this->postJson('/api/login', [
            'username' => 'two_phones_user',
            'password' => 'secret123',
        ])->assertOk();
        $tokPhone2 = (string) $login2->json('api_token');
        $this->assertNotSame('tok-phone-1', $tokPhone2);

        // Phone 2 binds using extra slot (2/2)
        $this->withHeaders(['Authorization' => "Bearer {$tokPhone2}"])
            ->postJson('/api/validate-mac', [
                'mac_address' => 'mob-and-phone22222222222',
                'platform' => 'android',
                'device_name' => 'Teléfono 2',
            ])
            ->assertOk()
            ->assertJsonPath('license.used_slots', 2)
            ->assertJsonPath('license.allowed_slots', 2);

        // Phone 1 token & stream token are now invalidated
        $this->withHeaders([
            'Authorization' => 'Bearer tok-phone-1',
            'X-Sapius-MAC' => 'mob-and-phone11111111111',
        ])->getJson('/api/electron/dashboard')->assertStatus(401);

        $this->flushHeaders();
        $this->get('/api/electron/pregunta-imagen/none.png?st='.urlencode($oldStreamToken))
            ->assertStatus(401);
    }

    public function test_hard_cap_at_two_slots_per_platform_cannot_be_exceeded(): void
    {
        $user = $this->createStudent('cap_user');
        $service = app(DeviceLicenseService::class);
        $service->grantExtraSlot($user, 'bundle', 5);

        $windowsLic = UserPlatformLicense::where('user_id', $user->id)->where('platform', 'windows')->firstOrFail();
        $androidLic = UserPlatformLicense::where('user_id', $user->id)->where('platform', 'android')->firstOrFail();

        $this->assertSame(2, $windowsLic->allowedSlots());
        $this->assertSame(2, $androidLic->allowedSlots());
    }

    public function test_self_replace_revokes_device_rotates_token_and_enforces_cooldown(): void
    {
        $user = $this->createStudent('replace_user');
        $user->api_token = 'tok-old-pc';
        $user->save();

        $this->withHeaders(['Authorization' => 'Bearer tok-old-pc'])
            ->postJson('/api/validate-mac', [
                'mac_address' => 'AA:BB:CC:DD:EE:10',
                'platform' => 'windows',
                'device_name' => 'PC Antigua',
            ])->assertOk();

        $device = UserDevice::where('user_id', $user->id)->firstOrFail();

        // First replacement succeeds
        $this->actingAs($user)
            ->post("/alumno/dispositivos/{$device->id}/reemplazar")
            ->assertRedirect();

        $device->refresh();
        $user->refresh();
        $this->assertSame(UserDevice::STATUS_REVOKED, $device->status);
        $this->assertNull($user->api_token);

        // Bind new PC
        $loginNew = $this->postJson('/api/login', [
            'username' => 'replace_user',
            'password' => 'secret123',
        ])->assertOk();
        $newToken = (string) $loginNew->json('api_token');

        $this->withHeaders(['Authorization' => "Bearer {$newToken}"])
            ->postJson('/api/validate-mac', [
                'mac_address' => 'AA:BB:CC:DD:EE:20',
                'platform' => 'windows',
                'device_name' => 'PC Nueva',
            ])->assertOk();

        $newDevice = UserDevice::where('user_id', $user->id)
            ->where('status', UserDevice::STATUS_ACTIVE)
            ->firstOrFail();

        // Second replacement within 30 days is blocked by cooldown
        $result = app(DeviceLicenseService::class)->replaceDevice($user, $newDevice->id);
        $this->assertFalse($result['success']);
        $this->assertSame(UserDevice::STATUS_ACTIVE, $newDevice->fresh()->status);
    }

    public function test_demo_unlimited_bypasses_enrollment_and_slot_limits(): void
    {
        $user = $this->createStudent('store_reviewer', false);
        $user->api_token = 'tok-reviewer';
        $user->save();

        app(DeviceLicenseService::class)->setDemoUnlimited($user, true);

        foreach (['mob-and-rev0000000001', 'mob-and-rev0000000002', 'mob-and-rev0000000003'] as $id) {
            $this->withHeaders(['Authorization' => 'Bearer tok-reviewer'])
                ->postJson('/api/validate-mac', [
                    'mac_address' => $id,
                    'platform' => 'android',
                ])
                ->assertOk()
                ->assertJsonPath('demo_bypass', true);
        }
    }

    public function test_student_dashboard_and_devices_page_render_with_apps_summary_and_qr(): void
    {
        $user = $this->createStudent('ui_student');

        $this->actingAs($user)
            ->get('/alumno')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('User/Dashboard')
                ->where('appsSummary.has_license', true)
                ->where('appsSummary.platforms.windows.allowed_slots', 1)
                ->where('appsSummary.platforms.android.allowed_slots', 1)
                ->where('appsSummary.downloads.android.qr_svg', fn ($svg) => is_string($svg) && str_contains($svg, '<svg'))
            );

        $this->actingAs($user)
            ->get('/alumno/dispositivos')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('User/Devices/Index')
                ->where('summary.has_license', true)
                ->where('summary.has_unpriced_extra_capacity', true)
                ->has('summary.addons', 0)
            );

        // Cannot purchase an extra slot while prices are unassigned
        $this->actingAs($user)
            ->post('/alumno/dispositivos/comprar-cupo', [
                'target' => 'windows',
                'token_id' => 'tok_test',
                'device_session_id' => 'sess_test',
            ])
            ->assertSessionHasErrors('payment');

        // Configure dynamic prices from admin settings service
        app(PublicSiteSettingsService::class)->saveGroup('apps_licenses', [
            'extra_windows_slot_price' => 180,
            'extra_android_slot_price' => 160,
            'extra_bundle_price' => 290,
        ]);

        $this->actingAs($user)
            ->get('/alumno/dispositivos')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('User/Devices/Index')
                ->where('summary.has_license', true)
                ->where('summary.has_unpriced_extra_capacity', false)
                ->has('summary.addons', 3)
                ->where('summary.addons.0.price', 180)
                ->where('summary.addons.1.price', 160)
                ->where('summary.addons.2.price', 290)
            );
    }
}
