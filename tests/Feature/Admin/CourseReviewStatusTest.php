<?php

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseDefaultSetting;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\ScheduledCourse;
use App\Models\ScheduledCourseSetting;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesLegacySchema;

uses(CreatesLegacySchema::class);

beforeEach(function () {
    $this->setUpAcademicSchema();
    $this->seedLegacyRoles();

    if (! Schema::hasTable('course_default_settings')) {
        Schema::create('course_default_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('curso_id')->unique();
            $table->string('default_modality', 32)->default('synchronous');
            $table->boolean('is_in_review')->default(false);
            $table->boolean('default_includes_physical_material')->default(false);
            $table->unsignedBigInteger('default_package_preset_id')->nullable();
            $table->string('allowed_delivery_modes', 32)->default('both');
            $table->string('default_shipping_payment_mode', 32)->default('included');
            $table->decimal('default_shipping_max_covered_amount', 10, 2)->nullable();
            $table->string('default_physical_material_notes', 255)->nullable();
            $table->timestamps();
        });
    }

    if (! Schema::hasTable('scheduled_course_settings')) {
        Schema::create('scheduled_course_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('curso_programado_id')->unique();
            $table->string('modality', 32)->default('synchronous');
            $table->boolean('is_in_review')->default(false);
            $table->boolean('has_zoom_advisories')->default(true);
            $table->boolean('includes_physical_material')->default(false);
            $table->string('shipping_payment_mode', 32)->default('included');
            $table->decimal('shipping_max_covered_amount', 10, 2)->nullable();
            $table->string('physical_material_notes', 255)->nullable();
            $table->timestamps();
        });
    }
});

test('course in review mode is hidden from public catalog and blocked from checkout, but accessible to manually enrolled students', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $enrolledStudent = $this->assignLegacyRole(User::factory()->create(), 'alumno');
    $outsiderStudent = $this->assignLegacyRole(User::factory()->create(), 'alumno');
    $category = Category::create(['name' => 'Cursos', 'slug' => 'cursos']);

    $course = Course::create([
        'user_id' => $admin->id,
        'title' => 'Curso Privado Revisión',
        'slug' => 'curso-privado-revision',
        'activo' => 'si',
    ]);

    $module = Module::create([
        'curso_id' => $course->id,
        'leccion_id' => 0,
        'titulo' => 'Módulo 1',
        'activo' => 'si',
        'posicion' => 1,
    ]);

    $lesson = Lesson::create([
        'curso_id' => $course->id,
        'leccion_id' => $module->id,
        'titulo' => 'Lección de Prueba',
        'activo' => 'si',
        'posicion' => 1,
    ]);

    $schedule = ScheduledCourse::create([
        'curso_id' => $course->id,
        'category_id' => $category->id,
        'user_id' => $admin->id,
        'fecha_inicio' => now()->subDay(),
        'fecha_fin' => now()->addDays(30),
        'fecha_inicio_venta' => now()->addDays(10), // ventana de venta futura
        'precio' => 2500,
        'identificador' => 'REV-2026',
        'activo' => 'si',
    ]);

    // 1. Admin activa modo revisión en el curso maestro
    $this->actingAs($admin)
        ->patch("/admin/courses/{$course->id}/review")
        ->assertRedirect();

    expect($course->fresh()->isInReview())->toBeTrue()
        ->and($schedule->fresh()->isInReview())->toBeTrue();

    // 2. Alumno NO inscrito no lo ve en el catálogo ni en la landing pública
    $this->actingAs($outsiderStudent)
        ->get('/alumno/cursos')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('courses', 0));

    $this->get('/cursos')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('scheduledCourses', 0));

    // 3. Alumno NO inscrito no puede entrar a inscripción ni checkout
    $this->actingAs($outsiderStudent)
        ->get("/alumno/inscripcion/{$schedule->id}")
        ->assertRedirect(route('cursos.disponibles'));

    $this->actingAs($outsiderStudent)
        ->get("/alumno/checkout/{$schedule->id}")
        ->assertRedirect(route('cursos.disponibles'));

    // 4. Alumno inscrito manualmente SÍ lo ve en su Dashboard y accede al curso y lección
    Enrollment::create([
        'user_id' => $enrolledStudent->id,
        'curso_programado_id' => $schedule->id,
        'aceptado' => 'si',
        'tipo_pago' => 'Administrativo',
        'referencia' => 'Inscripción manual por Administrador',
    ]);

    $this->actingAs($enrolledStudent)
        ->get('/alumno')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('enrolledCourses', 1)
            ->where('enrolledCourses.0.scheduled_id', $schedule->id)
            ->where('enrolledCourses.0.is_in_review', true));

    $this->actingAs($enrolledStudent)
        ->get("/alumno/curso/{$schedule->id}")
        ->assertOk();

    $this->actingAs($enrolledStudent)
        ->get("/alumno/modulo/{$lesson->id}/{$schedule->id}")
        ->assertOk();

    // 5. Al quitar el modo revisión (con ventana de venta activa), vuelve a aparecer en el catálogo público
    $schedule->update(['fecha_inicio_venta' => now()->subDay()]);
    $this->actingAs($admin)
        ->patch("/admin/courses/{$course->id}/review")
        ->assertRedirect();

    $this->actingAs($outsiderStudent)
        ->get('/alumno/cursos')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('courses', 1));
});

test('individual cohort can be placed in review mode independently of parent course', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $student = $this->assignLegacyRole(User::factory()->create(), 'alumno');
    $category = Category::create(['name' => 'Cursos', 'slug' => 'cursos']);

    $course = Course::create([
        'user_id' => $admin->id,
        'title' => 'Curso Público General',
        'slug' => 'curso-publico-general',
        'activo' => 'si',
    ]);

    $publicSchedule = ScheduledCourse::create([
        'curso_id' => $course->id,
        'category_id' => $category->id,
        'user_id' => $admin->id,
        'fecha_inicio' => now()->subDay(),
        'fecha_fin' => now()->addDays(30),
        'precio' => 2500,
        'identificador' => 'PUB-01',
        'activo' => 'si',
    ]);

    $reviewSchedule = ScheduledCourse::create([
        'curso_id' => $course->id,
        'category_id' => $category->id,
        'user_id' => $admin->id,
        'fecha_inicio' => now()->subDay(),
        'fecha_fin' => now()->addDays(30),
        'precio' => 2500,
        'identificador' => 'REV-02',
        'activo' => 'si',
    ]);

    $this->actingAs($admin)
        ->patch("/admin/schedules/{$reviewSchedule->id}/review")
        ->assertRedirect();

    $this->actingAs($student)
        ->get('/alumno/cursos')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('courses', 1)
            ->where('courses.0.id', $publicSchedule->id));
});
