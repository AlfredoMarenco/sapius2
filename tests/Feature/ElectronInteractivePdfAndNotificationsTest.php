<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\OverdueLessonNotification;
use App\Notifications\ShippingAlertNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class ElectronInteractivePdfAndNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function createStudentWithToken(): array
    {
        $mac = 'aa:bb:cc:dd:ee:ff';
        $token = Str::random(60);

        $attributes = [
            'nombre' => 'Alumno',
            'apellido' => 'Prueba',
            'username' => 'alumnoprueba',
            'email' => 'alumno.prueba@sapius.test',
            'password' => bcrypt('secret123'),
            'role' => 'alumno',
            'activo' => 'si',
            'is_blocked' => false,
            'strikes' => 0,
            'api_token' => $token,
        ];

        if (Schema::hasColumn('users', 'mac_address')) {
            $attributes['mac_address'] = $mac;
        }

        $user = User::create($attributes);

        return [$user, $token, $mac];
    }

    public function test_electron_notifications_include_human_readable_title_and_message(): void
    {
        [$user, $token, $mac] = $this->createStudentWithToken();

        $user->notify(new OverdueLessonNotification([
            'modulo' => 'Nutrición Clínica',
            'titulo' => 'Simulador Atención Nutricia',
            'fecha_final' => '20/12/2026 23:59',
            'leccion_id' => 1105,
            'curso_programado_id' => 183,
            'inscripcion_id' => 3011,
        ]));

        $user->notify(new ShippingAlertNotification([
            'titulo' => 'Tu guía está en camino',
            'mensaje' => 'Número de guía ESTAFETA-12345.',
            'tipo' => 'shipping_alert',
            'shipment_id' => 99,
        ]));

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'X-Sapius-MAC' => $mac,
        ])->getJson('/api/electron/notifications');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('unread_count', 2);

        $items = $response->json('data');
        $this->assertCount(2, $items);

        $overdue = collect($items)->firstWhere('data.category', 'overdue_lesson');
        $this->assertNotNull($overdue);
        $this->assertSame('Actividad pendiente por vencer', $overdue['data']['title']);
        $this->assertStringContainsString('Simulador Atención Nutricia', $overdue['data']['message']);
        $this->assertStringContainsString('Nutrición Clínica', $overdue['data']['message']);
        $this->assertStringContainsString('20/12/2026 23:59', $overdue['data']['message']);

        $shipping = collect($items)->firstWhere('data.category', 'shipping_alert');
        $this->assertNotNull($shipping);
        $this->assertSame('Tu guía está en camino', $shipping['data']['title']);
        $this->assertSame('Número de guía ESTAFETA-12345.', $shipping['data']['message']);
    }

    public function test_electron_notifications_can_be_deleted_individually_and_in_bulk(): void
    {
        [$user, $token, $mac] = $this->createStudentWithToken();

        $user->notify(new ShippingAlertNotification([
            'titulo' => 'Aviso 1',
            'mensaje' => 'Mensaje 1',
        ]));
        $user->notify(new ShippingAlertNotification([
            'titulo' => 'Aviso 2',
            'mensaje' => 'Mensaje 2',
        ]));

        $firstId = DB::table('notifications')->first()->id;

        $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'X-Sapius-MAC' => $mac,
        ])->deleteJson("/api/electron/notifications/{$firstId}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(1, $user->notifications()->count());

        $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'X-Sapius-MAC' => $mac,
        ])->deleteJson('/api/electron/notifications')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(0, $user->notifications()->count());
    }
}
