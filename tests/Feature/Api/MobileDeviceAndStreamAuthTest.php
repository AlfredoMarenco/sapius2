<?php

namespace Tests\Feature\Api;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ScheduledCourse;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\CreatesLegacySchema;
use Tests\TestCase;

class MobileDeviceAndStreamAuthTest extends TestCase
{
    use CreatesLegacySchema;

    private string $tempQuestionImage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAcademicSchema();
        $this->seedLegacyRoles();

        $dir = storage_path('app/images/preguntas');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $this->tempQuestionImage = $dir.DIRECTORY_SEPARATOR.'test_mobile_q.png';
        // 1x1 transparent PNG
        file_put_contents(
            $this->tempQuestionImage,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=')
        );
    }

    protected function tearDown(): void
    {
        if (isset($this->tempQuestionImage) && is_file($this->tempQuestionImage)) {
            @unlink($this->tempQuestionImage);
        }
        parent::tearDown();
    }

    private function createStudent(string $username = 'mobile_student', ?string $macAddress = null): User
    {
        $user = User::create([
            'first_name' => 'Alumno',
            'last_name' => 'Movil',
            'username' => $username,
            'email' => "{$username}@sapius.test",
            'password' => Hash::make('secret123'),
            'activo' => 'si',
        ]);
        if ($macAddress !== null) {
            $user->mac_address = $macAddress;
            $user->save();
        }
        $this->assignLegacyRole($user, 'alumno');

        $course = Course::firstOrCreate(
            ['titulo' => 'Curso Mobile Test'],
            ['slug' => 'curso-mobile-test', 'activo' => 'si']
        );
        $scheduled = ScheduledCourse::firstOrCreate(
            ['curso_id' => $course->id, 'identificador' => 'MOB-2026'],
            ['precio' => 1000, 'activo' => 'si', 'fecha_inicio' => now()->subDay(), 'fecha_fin' => now()->addMonths(3)]
        );
        Enrollment::create([
            'user_id' => $user->id,
            'curso_programado_id' => $scheduled->id,
            'aceptado' => 'si',
            'tipo_pago' => 'tarjeta',
            'referencia' => 'REF-'.$username,
        ]);

        return $user;
    }

    public function test_student_with_desktop_mac_auto_binds_first_mobile_device(): void
    {
        $user = $this->createStudent('dual_pc_first', '11:22:33:44:55:66');
        $user->api_token = 'tok-pc-first';
        $user->save();

        $mobileId = 'mob-and-a1b2c3d4e5f67890';

        $response = $this->withHeaders([
            'Authorization' => 'Bearer tok-pc-first',
        ])->postJson('/api/validate-mac', [
            'mac_address' => $mobileId,
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true);

        $user->refresh();
        $this->assertSame('11:22:33:44:55:66, mob-and-a1b2c3d4e5f67890', $user->mac_address);
    }

    public function test_student_with_mobile_first_auto_binds_first_desktop_mac(): void
    {
        $user = $this->createStudent('dual_mob_first', 'mob-ios-1122334455667788');
        $user->api_token = 'tok-mob-first';
        $user->save();

        $response = $this->withHeaders([
            'Authorization' => 'Bearer tok-mob-first',
        ])->postJson('/api/validate-mac', [
            'mac_address' => 'AA:BB:CC:DD:EE:FF',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true);

        $user->refresh();
        $this->assertSame('mob-ios-1122334455667788, aa:bb:cc:dd:ee:ff', $user->mac_address);
    }

    public function test_second_mobile_or_second_desktop_is_rejected_and_can_request_admin_auth(): void
    {
        $user = $this->createStudent('dual_full', '11:22:33:44:55:66, mob-and-a1b2c3d4e5f67890');
        $user->api_token = 'tok-full';
        $user->save();

        $secondMobile = 'mob-ios-9999888877776666';
        $this->withHeaders([
            'Authorization' => 'Bearer tok-full',
        ])->postJson('/api/validate-mac', [
            'mac_address' => $secondMobile,
        ])->assertStatus(403)
            ->assertJsonPath('success', false)
            ->assertJsonPath('pending_request', true);

        $this->withHeaders([
            'Authorization' => 'Bearer tok-full',
        ])->postJson('/api/validate-mac', [
            'mac_address' => 'aa:bb:cc:dd:ee:ff',
        ])->assertStatus(403)
            ->assertJsonPath('success', false)
            ->assertJsonPath('pending_request', true);

        $this->withHeaders([
            'Authorization' => 'Bearer tok-full',
        ])->postJson('/api/electron/request-mac-auth', [
            'mac_address' => $secondMobile,
        ])->assertOk()
            ->assertJsonPath('success', true);

        $user->refresh();
        $this->assertSame($secondMobile, $user->pending_mac_address);
    }

    public function test_mobile_app_info_and_stream_token_lifecycle(): void
    {
        $this->getJson('/api/mobile/app-info')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'success',
                'data' => ['min_version', 'latest_version', 'android_store_url', 'ios_store_url', 'apk_direct_url'],
            ]);

        $user = $this->createStudent('stream_student', 'mob-and-1234567890abcdef');
        $user->api_token = 'tok-stream-1';
        $user->save();

        // Unauthorized MAC rejected
        $this->withHeaders([
            'Authorization' => 'Bearer tok-stream-1',
            'X-Sapius-MAC' => 'mob-and-unauthorized99',
        ])->postJson('/api/mobile/stream-token')->assertStatus(403);

        // Authorized MAC receives stream token
        $tokenRes = $this->withHeaders([
            'Authorization' => 'Bearer tok-stream-1',
            'X-Sapius-MAC' => 'mob-and-1234567890abcdef',
        ])->postJson('/api/mobile/stream-token');

        $tokenRes->assertOk()->assertJsonPath('success', true);
        $st = $tokenRes->json('data.stream_token');
        $this->assertNotEmpty($st);

        // Media endpoint succeeds with ?st= and no Bearer header
        $this->flushHeaders();
        $this->get('/api/electron/pregunta-imagen/test_mobile_q.png?st='.urlencode($st))
            ->assertOk();

        // Non-media endpoint rejects ?st=
        $this->flushHeaders();
        $this->getJson('/api/electron/dashboard?st='.urlencode($st))
            ->assertStatus(401);

        // New login rotates api_token and invalidates previous ?st=
        $this->postJson('/api/login', [
            'username' => 'stream_student',
            'password' => 'secret123',
        ])->assertOk();

        $this->flushHeaders();
        $this->get('/api/electron/pregunta-imagen/test_mobile_q.png?st='.urlencode($st))
            ->assertStatus(401);
    }

    public function test_mobile_screenshot_strike_and_feedback_mode_grave_block(): void
    {
        $user = $this->createStudent('strike_student', 'mob-ios-abcdef1234567890');
        $user->api_token = 'tok-strike';
        $user->save();

        $this->withHeaders([
            'Authorization' => 'Bearer tok-strike',
            'X-Sapius-MAC' => 'mob-ios-abcdef1234567890',
        ])->postJson('/api/register-strike', [
            'action' => 'Mobile Screenshot',
            'details' => 'Mobile screenshot detected (ios)',
            'client' => 'SapiusMobile',
            'os' => 'ios',
        ])->assertOk()
            ->assertJsonPath('status', 'warning')
            ->assertJsonPath('points_added', 34)
            ->assertJsonPath('blocked', false);

        $this->withHeaders([
            'Authorization' => 'Bearer tok-strike',
            'X-Sapius-MAC' => 'mob-ios-abcdef1234567890',
        ])->postJson('/api/register-strike', [
            'action' => 'Mobile Screenshot',
            'details' => 'Feedback Mode - Mobile Screenshot',
            'feedback_mode' => true,
            'client' => 'SapiusMobile',
            'os' => 'ios',
        ])->assertOk()
            ->assertJsonPath('status', 'blocked')
            ->assertJsonPath('blocked', true)
            ->assertJsonPath('is_blocked', true);
    }
}
