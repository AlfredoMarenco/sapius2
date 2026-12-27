<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\Module;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CourseBuilderModuleCrudTest extends TestCase
{
    protected Role $adminRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createDatabaseSchema();
        $this->adminRole = Role::firstOrCreate(['slug' => 'admin'], [
            'name' => 'Administrador',
            'special' => 'all-access',
        ]);
    }

    protected function createDatabaseSchema(): void
    {
        if (! Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('nombre')->nullable();
                $table->string('apellido')->nullable();
                $table->string('first_name')->nullable();
                $table->string('last_name')->nullable();
                $table->string('email')->unique();
                $table->string('username')->nullable();
                $table->string('password');
                $table->string('foto')->nullable();
                $table->string('avatar')->nullable();
                $table->boolean('is_active')->default(true);
                $table->string('activo')->default('si');
                $table->rememberToken();
                $table->timestamp('email_verified_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('roles')) {
            Schema::create('roles', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('slug')->unique();
                $table->text('description')->nullable();
                $table->string('special')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('role_user')) {
            Schema::create('role_user', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('role_id');
                $table->unsignedBigInteger('user_id');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('cursos')) {
            Schema::create('cursos', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('titulo');
                $table->string('title')->nullable();
                $table->string('slug')->nullable();
                $table->text('descripcion')->nullable();
                $table->string('imagen')->nullable();
                $table->string('activo')->default('si');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('lecciones')) {
            Schema::create('lecciones', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('curso_id')->nullable();
                $table->unsignedBigInteger('leccion_id')->default(0);
                $table->string('titulo');
                $table->string('slug')->nullable();
                $table->text('imagen')->nullable();
                $table->longText('contenido')->nullable();
                $table->text('resumen')->nullable();
                $table->integer('posicion')->default(1);
                $table->string('activo')->default('si');
                $table->string('homework_title', 255)->nullable();
                $table->unsignedInteger('homework_points')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('pruebas')) {
            Schema::create('pruebas', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('curso_id')->nullable();
                $table->unsignedBigInteger('leccion_id');
                $table->string('titulo');
                $table->longText('descripcion')->nullable();
                $table->string('tipo')->default('EGEL');
                $table->string('tiempo')->default('00:30:00');
                $table->integer('tiempo_caducidad')->default(3);
                $table->string('tiempo_vigencia')->default('01:00:00');
                $table->decimal('passing_score', 5, 2)->nullable();
                $table->integer('oportunidades')->default(1);
                $table->string('feedback_scope')->nullable();
                $table->string('activo')->default('si');
                $table->string('homework_title', 255)->nullable();
                $table->unsignedInteger('homework_points')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('media')) {
            Schema::create('media', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('leccion_id');
                $table->string('tipo')->default('video');
                $table->text('ruta');
                $table->boolean('downloadable')->default(false);
                $table->string('activo')->default('si');
                $table->string('programable')->default('si');
                $table->timestamps();
            });
        }
    }

    protected function createAdmin(): User
    {
        $user = User::create([
            'first_name' => 'Admin',
            'last_name' => 'Root',
            'email' => 'admin_'.uniqid().'@example.com',
            'password' => Hash::make('password123'),
            'email_verified_at' => now(),
            'activo' => 'si',
            'is_active' => true,
        ]);
        $user->roles()->syncWithoutDetaching([$this->adminRole->id]);
        $user->load('roles');

        return $user;
    }

    protected function createCourse(): Course
    {
        return Course::create([
            'titulo' => 'Curso Nutrición '.uniqid(),
            'slug' => 'nutricion-'.uniqid(),
            'descripcion' => 'Descripción',
            'activo' => 'si',
        ]);
    }

    public function test_admin_can_create_module_with_image_and_rich_content(): void
    {
        Storage::fake('public');
        $admin = $this->createAdmin();
        $course = $this->createCourse();

        $response = $this->actingAs($admin)->post("/admin/courses/{$course->id}/modules", [
            'title' => 'Atención Nutricia',
            'content' => '<p>Descripción <strong>enriquecida</strong></p><script>alert(1)</script>',
            'is_active' => true,
            'image' => UploadedFile::fake()->image('modulo.png', 400, 400),
        ]);

        $response->assertRedirect();

        $module = Module::where('curso_id', $course->id)->first();
        $this->assertNotNull($module);
        $this->assertSame('Atención Nutricia', $module->title);
        $this->assertStringContainsString('<strong>enriquecida</strong>', (string) $module->content);
        $this->assertStringNotContainsString('<script>', (string) $module->content);
        $this->assertTrue($module->is_active);
        $this->assertNotNull($module->image);
        $this->assertNotEmpty($module->slug);
        Storage::disk('public')->assertExists('modules/'.$module->image);
    }

    public function test_admin_can_update_module_deactivate_and_remove_image(): void
    {
        $admin = $this->createAdmin();
        $course = $this->createCourse();

        $module = $course->modules()->create([
            'title' => 'Módulo Inicial',
            'slug' => 'modulo-inicial',
            'image' => 'old_image.png',
            'content' => '<p>Texto inicial</p>',
            'position' => 1,
            'is_active' => true,
        ]);

        $response = $this->actingAs($admin)->post("/admin/modules/{$module->id}", [
            '_method' => 'PATCH',
            'title' => 'Módulo Actualizado',
            'content' => '<p>Nuevo contenido</p>',
            'is_active' => false,
            'remove_image' => true,
        ]);

        $response->assertRedirect();

        $module->refresh();
        $this->assertSame('Módulo Actualizado', $module->title);
        $this->assertSame('<p>Nuevo contenido</p>', $module->content);
        $this->assertFalse($module->is_active);
        $this->assertNull($module->image);
    }

    public function test_admin_can_reorder_modules(): void
    {
        $admin = $this->createAdmin();
        $course = $this->createCourse();

        $modA = $course->modules()->create(['title' => 'Módulo A', 'slug' => 'mod-a', 'position' => 1]);
        $modB = $course->modules()->create(['title' => 'Módulo B', 'slug' => 'mod-b', 'position' => 2]);

        $response = $this->actingAs($admin)->post("/admin/courses/{$course->id}/modules/reorder", [
            'modules' => [
                ['id' => $modB->id, 'position' => 1],
                ['id' => $modA->id, 'position' => 2],
            ],
        ]);

        $response->assertRedirect();

        $this->assertSame(1, $modB->fresh()->posicion);
        $this->assertSame(2, $modA->fresh()->posicion);
    }

    public function test_admin_can_attach_quiz_and_media_directly_to_module(): void
    {
        $admin = $this->createAdmin();
        $course = $this->createCourse();
        $module = $course->modules()->create(['title' => 'Simulador Global', 'slug' => 'sim-global', 'position' => 1]);

        $quizResponse = $this->actingAs($admin)->post("/admin/lessons/{$module->id}/quiz", [
            'title' => 'Examen del Módulo',
            'type' => 'EGEL',
            'time_limit' => 45,
            'attempts_allowed' => 2,
        ]);
        $quizResponse->assertRedirect();
        $this->assertDatabaseHas('pruebas', [
            'leccion_id' => $module->id,
            'titulo' => 'Examen del Módulo',
        ]);

        $mediaResponse = $this->actingAs($admin)->post("/admin/lessons/{$module->id}/media", [
            'file_type' => 'video',
            'file_path' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ]);
        $mediaResponse->assertRedirect();
        $this->assertDatabaseHas('media', [
            'leccion_id' => $module->id,
            'tipo' => 'video',
        ]);
    }

    public function test_admin_creating_lessons_assigns_sequential_positions_and_can_reorder(): void
    {
        $admin = $this->createAdmin();
        $course = $this->createCourse();
        $module = $course->modules()->create(['title' => 'Módulo Orden', 'slug' => 'mod-orden', 'position' => 1]);

        $this->actingAs($admin)->post("/admin/modules/{$module->id}/lessons", ['title' => 'Clase Uno'])->assertRedirect();
        $this->actingAs($admin)->post("/admin/modules/{$module->id}/lessons", ['title' => 'Clase Dos'])->assertRedirect();
        $this->actingAs($admin)->post("/admin/modules/{$module->id}/lessons", ['title' => 'Clase Tres'])->assertRedirect();

        $lessons = $module->lessons()->get();
        $this->assertCount(3, $lessons);
        $this->assertSame(['Clase Uno', 'Clase Dos', 'Clase Tres'], $lessons->pluck('title')->all());
        $this->assertSame([1, 2, 3], $lessons->pluck('posicion')->map(fn ($p) => (int) $p)->all());

        $reversedIds = $lessons->reverse()->values();
        $this->actingAs($admin)->post("/admin/modules/{$module->id}/lessons/reorder", [
            'lessons' => $reversedIds->map(fn ($l, $idx) => ['id' => $l->id, 'position' => $idx + 1])->all(),
        ])->assertRedirect();

        $reordered = $module->lessons()->get();
        $this->assertSame(['Clase Tres', 'Clase Dos', 'Clase Uno'], $reordered->pluck('title')->all());
        $this->assertSame([1, 2, 3], $reordered->pluck('posicion')->map(fn ($p) => (int) $p)->all());
    }

    public function test_admin_can_upload_image_and_pdf_document_media_files(): void
    {
        $admin = $this->createAdmin();
        $course = $this->createCourse();
        $module = $course->modules()->create(['title' => 'Módulo Media', 'slug' => 'mod-media', 'position' => 1]);
        $lesson = $module->lessons()->create(['course_id' => $course->id, 'title' => 'Clase Media', 'slug' => 'clase-media', 'position' => 1]);

        $imgResponse = $this->actingAs($admin)->post("/admin/lessons/{$lesson->id}/media", [
            'file_type' => 'image',
            'file' => UploadedFile::fake()->image('diagrama.png', 300, 300),
            'is_downloadable' => true,
        ]);
        $imgResponse->assertRedirect();

        $imageMedia = $lesson->media()->where('tipo', 'imagen')->first();
        $this->assertNotNull($imageMedia);
        $this->assertFileExists(storage_path('app/images/medias/'.$imageMedia->ruta));
        @unlink(storage_path('app/images/medias/'.$imageMedia->ruta));

        $pdfFile = UploadedFile::fake()->createWithContent('guia-estudio.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF");
        $pdfResponse = $this->actingAs($admin)->post("/admin/lessons/{$lesson->id}/media", [
            'file_type' => 'document',
            'file' => $pdfFile,
            'is_downloadable' => false,
        ]);
        $pdfResponse->assertRedirect();

        $docMedia = $lesson->media()->where('tipo', 'archivo')->first();
        $this->assertNotNull($docMedia);
        $this->assertStringEndsWith('.pdf', $docMedia->ruta);
        $this->assertFileExists(storage_path('app/files/medias/'.$docMedia->ruta));
        @unlink(storage_path('app/files/medias/'.$docMedia->ruta));

        $invalidDoc = UploadedFile::fake()->create('notas.txt', 10, 'text/plain');
        $this->actingAs($admin)->post("/admin/lessons/{$lesson->id}/media", [
            'file_type' => 'document',
            'file' => $invalidDoc,
        ])->assertSessionHasErrors('file');
    }
}
