<?php

require_once __DIR__.'/../../../app/Support/StrikeDetails.php';

use App\Models\Role;
use App\Models\User;
use App\Models\UserStrikeHistory;
use App\Support\StrikeDetails;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    Schema::dropIfExists('user_strike_histories');
    Schema::dropIfExists('inscripciones');
    Schema::dropIfExists('role_user');
    Schema::dropIfExists('roles');
    Schema::dropIfExists('users');

    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('nombre')->nullable();
        $table->string('apellido')->nullable();
        $table->string('username')->unique()->nullable();
        $table->string('email')->unique();
        $table->timestamp('email_verified_at')->nullable();
        $table->string('password');
        $table->string('activo')->default('si');
        $table->string('validado')->default('si');
        $table->integer('strikes')->default(0);
        $table->boolean('is_blocked')->default(false);
        $table->string('telefono')->nullable();
        $table->string('folio')->nullable();
        $table->string('universidad_procedencia')->nullable();
        $table->string('especialidad')->nullable();
        $table->string('mac_address')->nullable();
        $table->string('pending_mac_address')->nullable();
        $table->rememberToken();
        $table->timestamps();
    });

    Schema::create('roles', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('slug')->unique();
        $table->string('description')->nullable();
        $table->timestamps();
    });

    Schema::create('role_user', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('role_id');
        $table->unsignedBigInteger('user_id');
        $table->timestamps();
    });

    Schema::create('inscripciones', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('user_id');
        $table->unsignedBigInteger('curso_programado_id')->nullable();
        $table->string('aceptado')->default('si');
        $table->timestamps();
    });

    Schema::create('user_strike_histories', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('user_id');
        $table->string('action');
        $table->text('details')->nullable();
        $table->timestamps();
    });
});

function createStrikeTestUser(string $roleSlug): User
{
    $role = Role::firstOrCreate(
        ['slug' => $roleSlug],
        ['name' => ucfirst($roleSlug), 'description' => ucfirst($roleSlug)]
    );

    $user = User::create([
        'nombre' => ucfirst($roleSlug),
        'apellido' => 'Test',
        'username' => $roleSlug.'_'.uniqid(),
        'email' => $roleSlug.'_'.uniqid().'@test.local',
        'password' => Hash::make('password'),
        'activo' => 'si',
        'validado' => 'si',
        'strikes' => 0,
        'is_blocked' => 0,
    ]);

    DB::table('role_user')->insert([
        'role_id' => $role->id,
        'user_id' => $user->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $user;
}

test('student strike endpoint stores full structured key and location json without truncation', function () {
    $student = createStrikeTestUser('alumno');

    $response = $this->actingAs($student)->postJson('/alumno/strike', [
        'action' => 'Browser Screenshot',
        'reason' => 'Intento de captura de pantalla del navegador (Ctrl+Shift+S)',
        'details' => 'Intento de captura de pantalla del navegador (Ctrl+Shift+S)',
        'feedback_mode' => false,
        'key' => 's',
        'code' => 'KeyS',
        'combo' => 'Ctrl + Shift + S',
        'modifiers' => ['Ctrl', 'Shift'],
        'event_type' => 'keydown',
        'screen' => 'Simulador / Examen',
        'screen_type' => 'exam',
        'course' => 'Simuladores globales (EGEL Plus - Nutrición) 2026',
        'resource' => 'Simulador Global 1',
        'location_detail' => 'Grupo 3 (100 preguntas)',
        'url' => '/alumno/examen/42',
        'client' => 'Electron',
        'os' => 'Windows',
    ]);

    $response->assertOk()->assertJson([
        'success' => true,
        'blocked' => false,
        'strikes' => 34,
        'points_added' => 34,
    ]);

    $record = UserStrikeHistory::where('user_id', $student->id)->latest('id')->first();
    expect($record)->not->toBeNull();

    $decoded = StrikeDetails::decode($record->details, $record->action);
    expect($decoded['is_structured'])->toBeTrue()
        ->and($decoded['combo'])->toBe('Ctrl + Shift + S')
        ->and($decoded['key'])->toBe('s')
        ->and($decoded['code'])->toBe('KeyS')
        ->and($decoded['screen'])->toBe('Simulador / Examen')
        ->and($decoded['course'])->toBe('Simuladores globales (EGEL Plus - Nutrición) 2026')
        ->and($decoded['resource'])->toBe('Simulador Global 1')
        ->and($decoded['location_detail'])->toBe('Grupo 3 (100 preguntas)')
        ->and($decoded['url'])->toBe('/alumno/examen/42')
        ->and($decoded['points'])->toBe(34)
        ->and($decoded['total_strikes'])->toBe(34)
        ->and($decoded['source'])->toBe('v2')
        ->and($decoded['client'])->toBe('Electron')
        ->and($decoded['os'])->toBe('Windows');
});

test('feedback mode blocks immediately with 100 pts while preserving key and location details', function () {
    $student = createStrikeTestUser('alumno');

    $response = $this->actingAs($student)->postJson('/alumno/strike', [
        'action' => 'Shift',
        'reason' => 'Uso de tecla bloqueada (Shift)',
        'feedback_mode' => true,
        'key' => 'Shift',
        'code' => 'ShiftLeft',
        'combo' => 'Shift Izquierdo',
        'modifiers' => ['Shift'],
        'event_type' => 'keydown',
        'screen' => 'Retroalimentación de Simulador',
        'screen_type' => 'feedback',
        'course' => 'EGEL Nutrición 2026',
        'resource' => 'Simulador Diagnóstico',
        'url' => '/alumno/examen/15/retroalimentacion',
        'client' => 'Web',
        'os' => 'Windows',
    ]);

    $response->assertOk()->assertJson([
        'success' => true,
        'blocked' => true,
        'strikes' => 100,
        'points_added' => 100,
    ]);

    $student->refresh();
    expect((int) $student->is_blocked)->toBe(1)
        ->and((int) $student->strikes)->toBe(100);

    $record = UserStrikeHistory::where('user_id', $student->id)->latest('id')->first();
    $decoded = StrikeDetails::decode($record->details, $record->action);
    expect($decoded['grave_block'])->toBeTrue()
        ->and($decoded['feedback_mode'])->toBeTrue()
        ->and($decoded['combo'])->toBe('Shift Izquierdo')
        ->and($decoded['code'])->toBe('ShiftLeft')
        ->and($decoded['course'])->toBe('EGEL Nutrición 2026')
        ->and($decoded['resource'])->toBe('Simulador Diagnóstico');
});

test('admin user show returns both structured v2 and legacy plain-text strike history', function () {
    $admin = createStrikeTestUser('admin');
    $student = createStrikeTestUser('alumno');

    UserStrikeHistory::create([
        'user_id' => $student->id,
        'action' => 'Restricted Key / Modifier',
        'details' => 'Points: 10',
    ]);

    UserStrikeHistory::create([
        'user_id' => $student->id,
        'action' => 'F12',
        'details' => StrikeDetails::encode([
            'action' => 'F12',
            'summary' => 'Intento de abrir consola (F12)',
            'key' => 'F12',
            'code' => 'F12',
            'combo' => 'F12',
            'screen' => 'Visor de Guía PDF',
            'course' => 'Curso Nutrición',
            'resource' => 'Guía Clínica',
            'location_detail' => 'Página 4 de 20',
            'url' => '/alumno/curso/1/guia',
            'points' => 50,
            'total_strikes' => 60,
            'source' => 'v2',
            'client' => 'Web',
            'os' => 'Windows',
        ]),
    ]);

    $response = $this->actingAs($admin)->get("/admin/users/{$student->id}");

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Admin/Users/Show')
        ->has('strikeHistory', 2)
        ->where('strikeHistory.0.combo', 'F12')
        ->where('strikeHistory.0.is_structured', true)
        ->where('strikeHistory.0.screen', 'Visor de Guía PDF')
        ->where('strikeHistory.1.is_structured', false)
        ->where('strikeHistory.1.summary', 'Points: 10')
    );
});

test('blocked page exposes safe student strike details without internal urls or codes', function () {
    $student = createStrikeTestUser('alumno');
    $student->is_blocked = 1;
    $student->strikes = 100;
    $student->save();

    UserStrikeHistory::create([
        'user_id' => $student->id,
        'action' => 'Copy',
        'details' => StrikeDetails::encode([
            'action' => 'Copy',
            'summary' => 'Intento de copiar contenido (Ctrl+C)',
            'key' => 'c',
            'code' => 'KeyC',
            'combo' => 'Ctrl + C',
            'screen' => 'Lección de Curso',
            'course' => 'Nutrición Clínica',
            'resource' => 'Tema 1',
            'url' => '/alumno/modulo/10/5',
            'points' => 34,
            'total_strikes' => 100,
            'source' => 'v2',
            'client' => 'Web',
            'os' => 'Windows',
        ]),
    ]);

    $response = $this->actingAs($student)->get('/alumno/cuenta-bloqueada');

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('User/Blocked')
        ->has('strikesHistory', 1)
        ->where('strikesHistory.0.combo', 'Ctrl + C')
        ->where('strikesHistory.0.screen', 'Lección de Curso')
        ->missing('strikesHistory.0.url')
        ->missing('strikesHistory.0.code')
    );
});
