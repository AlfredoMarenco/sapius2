<?php

use App\Mail\AccountDeletedEmail;
use App\Mail\SoporteTecnicoEmail;
use App\Models\User;
use App\Services\V2PilotUserService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesLegacySchema;

uses(CreatesLegacySchema::class);

beforeEach(function () {
    $this->setUpAcademicSchema();
    $this->seedLegacyRoles();
    Mail::fake();
    Storage::fake('local');
});

test('admin can inspect deletion summary for a student', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $student = $this->assignLegacyRole(User::factory()->create([
        'nombre' => 'JESUS',
        'apellido' => 'NUNEZ',
        'username' => 'JESUSNL1',
        'email' => 'jn4566660@gmail.com',
        'activo' => 'no',
    ]), 'alumno');

    $response = $this->actingAs($admin)
        ->getJson(route('admin.users.deletion-summary', $student->id));

    $response->assertOk()
        ->assertJsonPath('user.id', $student->id)
        ->assertJsonPath('user.username', 'JESUSNL1')
        ->assertJsonPath('can_delete', true)
        ->assertJsonPath('requires_force_enrollments', false)
        ->assertJsonPath('personal_data_summary', 'nombre y correo electrónico');
});

test('admin can permanently delete a student without enrollments, clean files, pilot list, and send ARCO email', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');

    $photoDir = storage_path('app/images/usuarios');
    if (! is_dir($photoDir)) {
        mkdir($photoDir, 0750, true);
    }
    $photoName = 'test_delete_photo_'.uniqid().'.jpg';
    file_put_contents($photoDir.DIRECTORY_SEPARATOR.$photoName, 'fake-image');

    $student = $this->assignLegacyRole(User::factory()->create([
        'nombre' => 'JESUS',
        'apellido' => 'NUNEZ',
        'username' => 'JESUSNL1',
        'email' => 'jn4566660@gmail.com',
        'foto' => $photoName,
    ]), 'alumno');

    V2PilotUserService::togglePilotUser($student->id);
    expect(V2PilotUserService::isPilotUser($student->id))->toBeTrue();

    DB::table('user_strike_histories')->insert([
        'user_id' => $student->id,
        'action' => 'devtools',
        'details' => 'test',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('homework')->insert([
        'leccion_id' => 1,
        'user_id' => $student->id,
        'is_late' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->actingAs($admin)
        ->delete(route('admin.users.force-destroy', $student->id), [
            'confirm_username' => 'JESUSNL1',
            'send_confirmation_email' => true,
            'request_date' => '26 de noviembre de 2026',
        ]);

    $response->assertRedirect(route('admin.users.index'));
    expect(User::find($student->id))->toBeNull();
    expect(DB::table('role_user')->where('user_id', $student->id)->count())->toBe(0);
    expect(DB::table('user_strike_histories')->where('user_id', $student->id)->count())->toBe(0);
    expect(DB::table('homework')->where('user_id', $student->id)->count())->toBe(0);
    expect(V2PilotUserService::isPilotUser($student->id))->toBeFalse();
    expect(file_exists($photoDir.DIRECTORY_SEPARATOR.$photoName))->toBeFalse();

    Mail::assertSent(AccountDeletedEmail::class, function (AccountDeletedEmail $mail) {
        return $mail->hasTo('jn4566660@gmail.com')
            && $mail->snapshot['username'] === 'JESUSNL1'
            && $mail->snapshot['request_date'] === '26 de noviembre de 2026';
    });
});

test('admin can permanently delete without sending confirmation email when unchecked', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $student = $this->assignLegacyRole(User::factory()->create([
        'username' => 'NOEMAIL1',
    ]), 'alumno');

    $response = $this->actingAs($admin)
        ->delete(route('admin.users.force-destroy', $student->id), [
            'confirm_username' => 'NOEMAIL1',
            'send_confirmation_email' => false,
        ]);

    $response->assertRedirect(route('admin.users.index'));
    expect(User::find($student->id))->toBeNull();
    Mail::assertNotSent(AccountDeletedEmail::class);
});

test('account with enrollments requires explicit force_with_enrollments flag', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $student = $this->assignLegacyRole(User::factory()->create([
        'username' => 'ENROLLED1',
    ]), 'alumno');

    $enrollmentId = DB::table('inscripciones')->insertGetId([
        'user_id' => $student->id,
        'curso_programado_id' => 10,
        'aceptado' => 'si',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('examenes')->insert([
        'inscripcion_id' => $enrollmentId,
        'prueba_id' => 5,
        'finalizado' => 'si',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Without force flag -> rejected
    $failResponse = $this->actingAs($admin)
        ->from(route('admin.users.index'))
        ->delete(route('admin.users.force-destroy', $student->id), [
            'confirm_username' => 'ENROLLED1',
            'force_with_enrollments' => false,
        ]);

    $failResponse->assertSessionHasErrors('force_with_enrollments');
    expect(User::find($student->id))->not->toBeNull();

    // With force flag -> succeeds and cleans enrollments + exams
    $okResponse = $this->actingAs($admin)
        ->delete(route('admin.users.force-destroy', $student->id), [
            'confirm_username' => 'ENROLLED1',
            'force_with_enrollments' => true,
            'send_confirmation_email' => false,
        ]);

    $okResponse->assertRedirect(route('admin.users.index'));
    expect(User::find($student->id))->toBeNull();
    expect(DB::table('inscripciones')->where('user_id', $student->id)->count())->toBe(0);
    expect(DB::table('examenes')->where('inscripcion_id', $enrollmentId)->count())->toBe(0);
});

test('hard blocks prevent self deletion, last admin deletion, course author deletion, and wrong confirmation', function () {
    $admin = $this->assignLegacyRole(User::factory()->create([
        'username' => 'ADMINONE',
    ]), 'admin');

    // Self deletion blocked
    $selfRes = $this->actingAs($admin)
        ->delete(route('admin.users.force-destroy', $admin->id), [
            'confirm_username' => 'ADMINONE',
        ]);
    $selfRes->assertSessionHasErrors('user');
    expect(User::find($admin->id))->not->toBeNull();

    // Course author blocked
    $secondAdmin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $instructor = $this->assignLegacyRole(User::factory()->create([
        'username' => 'INST1',
    ]), 'instructor');

    DB::table('cursos')->insert([
        'user_id' => $instructor->id,
        'titulo' => 'Curso Test',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $instRes = $this->actingAs($secondAdmin)
        ->delete(route('admin.users.force-destroy', $instructor->id), [
            'confirm_username' => 'INST1',
        ]);
    $instRes->assertSessionHasErrors('user');
    expect(User::find($instructor->id))->not->toBeNull();

    // Wrong confirm_username
    $student = $this->assignLegacyRole(User::factory()->create(['username' => 'REALNAME']), 'alumno');
    $wrongRes = $this->actingAs($admin)
        ->delete(route('admin.users.force-destroy', $student->id), [
            'confirm_username' => 'WRONGNAME',
        ]);
    $wrongRes->assertSessionHasErrors('confirm_username');
    expect(User::find($student->id))->not->toBeNull();
});

test('non admin cannot access deletion summary or force delete', function () {
    $student = $this->assignLegacyRole(User::factory()->create(), 'alumno');
    $other = $this->assignLegacyRole(User::factory()->create(['username' => 'OTHER1']), 'alumno');

    $this->actingAs($student)
        ->get(route('admin.users.deletion-summary', $other->id))
        ->assertRedirect();

    $this->actingAs($student)
        ->delete(route('admin.users.force-destroy', $other->id), [
            'confirm_username' => 'OTHER1',
        ])
        ->assertRedirect();

    expect(User::find($other->id))->not->toBeNull();
});

test('student can submit formal ARCO deletion request from profile settings', function () {
    $student = $this->assignLegacyRole(User::factory()->create([
        'nombre' => 'JESUS',
        'apellido' => 'NUNEZ',
        'username' => 'JESUSNL1',
        'email' => 'jn4566660@gmail.com',
    ]), 'alumno');

    $response = $this->actingAs($student)
        ->from(route('profile.edit'))
        ->post(route('profile.request-deletion'), [
            'motivo' => 'Ya no deseo mantener mi cuenta activa.',
        ]);

    $response->assertRedirect(route('profile.edit'))
        ->assertSessionHas('status', 'deletion-request-sent');

    Mail::assertSent(SoporteTecnicoEmail::class, function (SoporteTecnicoEmail $mail) use ($student) {
        return $mail->datos['asunto'] === 'ELIMINAR CUENTA - SOLICITUD ARCO'
            && str_contains($mail->datos['mensaje'], (string) $student->id)
            && str_contains($mail->datos['mensaje'], 'JESUSNL1');
    });
});

test('account deleted email renders with branded Sapius header and footer', function () {
    $mailable = new AccountDeletedEmail([
        'nombre' => 'JESUS',
        'apellido' => 'NUNEZ',
        'nombre_completo' => 'JESUS NUNEZ',
        'username' => 'JESUSNL1',
        'email' => 'jn4566660@gmail.com',
        'role_label' => 'alumno',
        'deleted_data_summary' => 'nombre y correo electrónico',
        'request_date' => '26 de noviembre de 2026',
    ]);

    $html = $mailable->render();

    expect($html)
        ->toContain('#002146')
        ->toContain('logo-sapius-light.png')
        ->toContain('Todos los derechos reservados.')
        ->toContain('JESUSNL1')
        ->toContain('26 de noviembre de 2026')
        ->toContain('nombre y correo electrónico');
});
