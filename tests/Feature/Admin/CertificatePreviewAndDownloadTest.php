<?php

use App\Models\Category;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\ScheduledCourse;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesLegacySchema;

uses(CreatesLegacySchema::class);

beforeEach(function () {
    $this->setUpAcademicSchema();
    $this->seedLegacyRoles();

    if (! Schema::hasTable('certificates')) {
        Schema::create('certificates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('curso_programado_id')->index();
            $table->string('codigo_validacion')->unique();
            $table->date('fecha_emision');
            $table->timestamps();
        });
    }
});

test('admin can view certificates index and stream live template preview pdf', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $student = $this->assignLegacyRole(User::factory()->create(), 'alumno');
    $instructor = $this->assignLegacyRole(User::factory()->create([
        'nombre' => 'Alejandro',
        'apellido' => 'Méndez',
    ]), 'instructor');
    $category = Category::create(['name' => 'Cursos', 'slug' => 'cursos']);

    $course = Course::create([
        'user_id' => $admin->id,
        'title' => 'Curso Completo EGEL Plus Nutrición',
        'slug' => 'curso-egel-plus-nutricion',
        'activo' => 'si',
    ]);

    $cohort = ScheduledCourse::create([
        'curso_id' => $course->id,
        'category_id' => $category->id,
        'user_id' => $instructor->id,
        'identificador' => 'NUT-2026-A',
        'fecha_inicio' => now(),
        'fecha_fin' => now()->addMonths(2),
        'precio' => 2500,
        'activo' => 'si',
    ]);

    $this->actingAs($student)
        ->get('/admin/certificates/preview')
        ->assertRedirect();

    $this->actingAs($admin)
        ->get('/admin/certificates')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Certificates/Index')
            ->has('cohorts', 1)
        );

    $defaultPreview = $this->actingAs($admin)
        ->get('/admin/certificates/preview')
        ->assertOk();

    expect($defaultPreview->headers->get('content-type'))->toContain('application/pdf');
    expect($defaultPreview->getContent())->toStartWith('%PDF-');

    $cohortPreview = $this->actingAs($admin)
        ->get('/admin/certificates/preview?curso_programado_id='.$cohort->id.'&student_name=Ana+Lucia+Perez')
        ->assertOk();

    expect($cohortPreview->headers->get('content-type'))->toContain('application/pdf');
    expect($cohortPreview->getContent())->toStartWith('%PDF-');
});

test('admin and owning student can download emitted certificate pdf while other students are blocked', function () {
    $admin = $this->assignLegacyRole(User::factory()->create(), 'admin');
    $owner = $this->assignLegacyRole(User::factory()->create([
        'nombre' => 'Carlos',
        'apellido' => 'Ramírez',
    ]), 'alumno');
    $otherStudent = $this->assignLegacyRole(User::factory()->create(), 'alumno');
    $category = Category::create(['name' => 'Cursos', 'slug' => 'cursos']);

    $course = Course::create([
        'user_id' => $admin->id,
        'title' => 'Curso EGEL Medicina',
        'slug' => 'curso-egel-medicina',
        'activo' => 'si',
    ]);

    $cohort = ScheduledCourse::create([
        'curso_id' => $course->id,
        'category_id' => $category->id,
        'user_id' => $admin->id,
        'identificador' => 'MED-2026-B',
        'fecha_inicio' => now(),
        'fecha_fin' => now()->addMonths(2),
        'precio' => 3000,
        'activo' => 'si',
    ]);

    $certificate = Certificate::create([
        'user_id' => $owner->id,
        'curso_programado_id' => $cohort->id,
        'codigo_validacion' => 'SAP2026XYZ',
        'fecha_emision' => now(),
    ]);

    $adminDownload = $this->actingAs($admin)
        ->get("/admin/certificates/{$certificate->id}/download")
        ->assertOk();
    expect($adminDownload->headers->get('content-type'))->toContain('application/pdf');
    expect($adminDownload->getContent())->toStartWith('%PDF-');

    $adminPreviewById = $this->actingAs($admin)
        ->get("/admin/certificates/preview?certificate_id={$certificate->id}")
        ->assertOk();
    expect($adminPreviewById->headers->get('content-type'))->toContain('application/pdf');

    $studentDownload = $this->actingAs($owner)
        ->get("/alumno/certificados/{$certificate->id}/descargar")
        ->assertOk();
    expect($studentDownload->headers->get('content-type'))->toContain('application/pdf');

    $this->actingAs($otherStudent)
        ->get("/alumno/certificados/{$certificate->id}/descargar")
        ->assertNotFound();
});
