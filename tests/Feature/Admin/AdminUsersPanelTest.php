<?php

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesLegacySchema;

uses(CreatesLegacySchema::class);

beforeEach(function () {
    $this->setUpAcademicSchema();
    $this->seedLegacyRoles();
    Mail::fake();
});

test('admin can access users index, filter tabs, and search', function () {
    $admin = $this->assignLegacyRole(User::factory()->create([
        'nombre' => 'Admin',
        'apellido' => 'Principal',
    ]), 'admin');

    $this->assignLegacyRole(User::factory()->create([
        'nombre' => 'Alumno',
        'apellido' => 'Activo',
        'activo' => 'si',
        'is_blocked' => false,
    ]), 'alumno');

    $this->assignLegacyRole(User::factory()->create([
        'nombre' => 'Alumno',
        'apellido' => 'Inactivo',
        'activo' => 'no',
        'is_blocked' => false,
    ]), 'alumno');

    $this->assignLegacyRole(User::factory()->create([
        'nombre' => 'Alumno',
        'apellido' => 'Bloqueado',
        'activo' => 'si',
        'is_blocked' => true,
    ]), 'alumno');

    $this->actingAs($admin)
        ->get('/admin/users')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Users/Index')
            ->has('users.data', 3)
            ->has('roles', 3)
        );

    $this->actingAs($admin)->get('/admin/users/enable')->assertOk();
    $this->actingAs($admin)->get('/admin/users/disable')->assertOk();
    $this->actingAs($admin)->get('/admin/users/blocked')->assertOk();
    $this->actingAs($admin)->get('/admin/users/enable?search=Activo')->assertOk();
});

test('admin can create a new user from users panel', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $alumnoRole = Role::where('slug', 'alumno')->firstOrFail();

    $response = $this->actingAs($admin)
        ->post('/admin/users/store', [
            'nombre' => 'Maria',
            'apellido' => 'Lopez',
            'username' => 'marialopez',
            'email' => 'maria.lopez@example.com',
            'password' => 'Password123!',
            'rol_id' => $alumnoRole->id,
        ]);

    $response->assertRedirect(route('admin.users.index'));

    $created = User::where('email', 'maria.lopez@example.com')->first();
    expect($created)->not->toBeNull();
    expect($created->hasRole('alumno'))->toBeTrue();
});
