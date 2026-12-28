<?php

use App\Models\Category;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ScheduledCourse;
use App\Models\ScheduledCourseSetting;
use App\Models\User;
use App\Models\ZoomClass;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesLegacySchema;

uses(CreatesLegacySchema::class);

beforeEach(function () {
    $this->setUpAcademicSchema();
    $this->seedLegacyRoles();

    if (! Schema::hasTable('scheduled_course_settings')) {
        Schema::create('scheduled_course_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('curso_programado_id')->unique();
            $table->string('modality', 32)->default('synchronous');
            $table->boolean('has_zoom_advisories')->default(true);
            $table->boolean('includes_physical_material')->default(false);
            $table->string('shipping_payment_mode', 32)->default('included');
            $table->decimal('shipping_max_covered_amount', 10, 2)->nullable();
            $table->string('physical_material_notes', 255)->nullable();
            $table->timestamps();
        });
    }

    if (! Schema::hasTable('zoom_classes')) {
        Schema::create('zoom_classes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('curso_programado_id');
            $table->unsignedBigInteger('curso_id')->nullable();
            $table->unsignedBigInteger('module_id')->nullable();
            $table->unsignedBigInteger('leccion_id')->nullable();
            $table->unsignedBigInteger('instructor_id')->nullable();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('creation_mode')->default('manual');
            $table->string('meeting_number');
            $table->string('passcode')->nullable();
            $table->text('join_url')->nullable();
            $table->text('start_url')->nullable();
            $table->dateTime('scheduled_at');
            $table->integer('duration_minutes')->default(60);
            $table->string('status')->default('scheduled');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }
});

test('cohort without settings defaults to synchronous with zoom and no physical material', function () {
    $course = Course::create([
        'user_id' => 1,
        'title' => 'Curso Default',
        'slug' => 'curso-default',
        'activo' => 'si',
    ]);

    $schedule = ScheduledCourse::create([
        'curso_id' => $course->id,
        'user_id' => 1,
        'fecha_inicio' => now(),
        'fecha_fin' => now()->addDays(30),
        'precio' => 3000,
        'activo' => 'si',
    ]);

    expect($schedule->isAsynchronous())->toBeFalse()
        ->and($schedule->hasZoomAdvisories())->toBeTrue()
        ->and($schedule->includesPhysicalMaterial())->toBeFalse();
});

test('admin can create and update cohort modality and physical material settings and filter by modality', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $instructor = $this->assignLegacyRole(User::factory()->create(), 'instructor');

    $course = Course::create([
        'user_id' => $admin->id,
        'title' => 'EGEL Nutrición',
        'slug' => 'egel-nutricion',
        'activo' => 'si',
    ]);

    $createRes = $this->actingAs($admin)->post("/admin/courses/{$course->id}/schedules", [
        'instructor_id' => $instructor->id,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(60)->toDateString(),
        'price' => 4499,
        'internal_id' => 'ASYNC-2026',
        'modality' => 'asynchronous',
        'includes_physical_material' => true,
        'shipping_payment_mode' => 'included',
        'physical_material_notes' => 'Guía impresa',
    ]);

    $createRes->assertRedirect();

    $schedule = ScheduledCourse::where('identificador', 'ASYNC-2026')->firstOrFail();
    expect($schedule->isAsynchronous())->toBeTrue()
        ->and($schedule->hasZoomAdvisories())->toBeFalse()
        ->and($schedule->includesPhysicalMaterial())->toBeTrue();

    // Quick update via PATCH /admin/schedules/{schedule}/settings
    $this->actingAs($admin)
        ->patch(route('admin.schedules.settings', $schedule->id), [
            'modality' => 'synchronous',
            'includes_physical_material' => true,
            'shipping_payment_mode' => 'capped',
            'shipping_max_covered_amount' => 180,
            'physical_material_notes' => 'Kit Premium',
        ])
        ->assertRedirect();

    $schedule->unsetRelation('setting');
    expect($schedule->isAsynchronous())->toBeFalse()
        ->and($schedule->hasZoomAdvisories())->toBeTrue()
        ->and($schedule->resolvedSetting()['shipping_max_covered_amount'])->toBe(180.0);

    // Filter by physical_material
    $this->actingAs($admin)
        ->get(route('admin.schedule', ['modality' => 'physical_material']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('schedules.data', 1)
            ->where('schedules.data.0.internal_id', 'ASYNC-2026')
        );
});

test('creating a zoom class on an asynchronous cohort is rejected', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $course = Course::create(['user_id' => $admin->id, 'title' => 'Async Course', 'slug' => 'async', 'activo' => 'si']);
    $schedule = ScheduledCourse::create([
        'curso_id' => $course->id,
        'user_id' => $admin->id,
        'fecha_inicio' => now(),
        'fecha_fin' => now()->addDays(30),
        'precio' => 4499,
        'activo' => 'si',
    ]);

    ScheduledCourseSetting::create([
        'curso_programado_id' => $schedule->id,
        'modality' => 'asynchronous',
        'has_zoom_advisories' => false,
        'includes_physical_material' => false,
    ]);

    $response = $this->actingAs($admin)
        ->from(route('admin.schedules.zoom.index', $schedule->id))
        ->post(route('admin.schedules.zoom.store', $schedule->id), [
            'title' => 'Sesión Dominical',
            'creation_mode' => 'manual',
            'meeting_input' => '1234567890',
            'scheduled_at' => now()->addDay()->format('Y-m-d H:i:s'),
            'duration_minutes' => 60,
        ]);

    $response->assertSessionHasErrors('title');
    expect(ZoomClass::where('curso_programado_id', $schedule->id)->count())->toBe(0);
});

test('student in asynchronous cohort does not see zoom classes and gets 403 on zoom room', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $student = $this->assignLegacyRole(User::factory()->create(), 'alumno');

    $course = Course::create(['user_id' => $admin->id, 'title' => 'Curso Async', 'slug' => 'curso-async', 'activo' => 'si']);
    $schedule = ScheduledCourse::create([
        'curso_id' => $course->id,
        'user_id' => $admin->id,
        'fecha_inicio' => now()->subDay(),
        'fecha_fin' => now()->addDays(30),
        'precio' => 4499,
        'activo' => 'si',
    ]);

    ScheduledCourseSetting::create([
        'curso_programado_id' => $schedule->id,
        'modality' => 'asynchronous',
        'has_zoom_advisories' => false,
        'includes_physical_material' => true,
    ]);

    Enrollment::create([
        'user_id' => $student->id,
        'curso_programado_id' => $schedule->id,
        'aceptado' => 'si',
    ]);

    $zoomClass = ZoomClass::create([
        'curso_programado_id' => $schedule->id,
        'curso_id' => $course->id,
        'instructor_id' => $admin->id,
        'title' => 'Clase oculta',
        'meeting_number' => '9876543210',
        'scheduled_at' => now()->addHour(),
        'duration_minutes' => 60,
        'status' => 'scheduled',
        'is_active' => true,
    ]);

    $this->actingAs($student)
        ->get("/alumno/curso/{$schedule->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('scheduled.is_asynchronous', true)
            ->where('scheduled.includes_physical_material', true)
            ->has('zoomClasses', 0)
        );

    $this->actingAs($student)
        ->get(route('alumno.calendario'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('zoomClasses', 0)
        );

    $this->actingAs($student)
        ->get(route('alumno.zoom.room', $zoomClass->id))
        ->assertForbidden();
});

test('catalog and checkout expose modality and physical material flags', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $student = $this->assignLegacyRole(User::factory()->create(), 'alumno');

    $category = Category::firstOrCreate(['name' => 'Cursos'], ['slug' => 'cursos']);
    $course = Course::create(['user_id' => $admin->id, 'title' => 'Curso Premium', 'slug' => 'curso-premium', 'activo' => 'si']);
    $schedule = ScheduledCourse::create([
        'curso_id' => $course->id,
        'category_id' => $category->id,
        'user_id' => $admin->id,
        'fecha_inicio' => now()->subDay(),
        'fecha_fin' => now()->addDays(30),
        'precio' => 5999,
        'activo' => 'si',
    ]);

    ScheduledCourseSetting::create([
        'curso_programado_id' => $schedule->id,
        'modality' => 'synchronous',
        'has_zoom_advisories' => true,
        'includes_physical_material' => true,
    ]);

    $this->actingAs($student)
        ->get(route('cursos.disponibles'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('courses.0.is_asynchronous', false)
            ->where('courses.0.has_zoom_advisories', true)
            ->where('courses.0.includes_physical_material', true)
        );

    $this->actingAs($student)
        ->get(route('alumno.checkout', $schedule->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('course.is_asynchronous', false)
            ->where('course.has_zoom_advisories', true)
            ->where('course.includes_physical_material', true)
        );
});
