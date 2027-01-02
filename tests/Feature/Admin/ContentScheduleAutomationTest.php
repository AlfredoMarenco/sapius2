<?php

namespace Tests\Feature\Admin;

use App\Models\ContenidoProgramado;
use App\Models\Course;
use App\Models\Role;
use App\Models\ScheduledCourse;
use App\Models\User;
use App\Services\EnrollmentAccessService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ContentScheduleAutomationTest extends TestCase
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
                $table->string('activo')->default('si');
                $table->boolean('is_active')->default(true);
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

        if (! Schema::hasTable('categories')) {
            Schema::create('categories', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('slug')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('cursos')) {
            Schema::create('cursos', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('titulo');
                $table->string('slug')->nullable();
                $table->text('descripcion')->nullable();
                $table->string('imagen')->nullable();
                $table->string('activo')->default('si');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('cursos_programados')) {
            Schema::create('cursos_programados', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('curso_id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->unsignedBigInteger('category_id')->nullable();
                $table->string('identificador')->nullable();
                $table->dateTime('fecha_inicio')->nullable();
                $table->dateTime('fecha_fin')->nullable();
                $table->decimal('precio', 10, 2)->nullable();
                $table->string('activo')->default('si');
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
                $table->integer('posicion')->default(1);
                $table->string('activo')->default('si');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('contenidos_programados')) {
            Schema::create('contenidos_programados', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('curso_programado_id');
                $table->longText('contenido')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('lesson_unlocks')) {
            Schema::create('lesson_unlocks', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('curso_programado_id');
                $table->unsignedBigInteger('leccion_id');
                $table->dateTime('until_date')->nullable();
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

    public function test_content_schedule_exposes_source_cohorts_and_persists_staggered_dates_without_touching_titles(): void
    {
        $admin = $this->createAdmin();

        $courseA = Course::create(['titulo' => 'Curso Premium', 'slug' => 'premium', 'activo' => 'si']);
        $modA = $courseA->modules()->create(['title' => 'Atención nutricia', 'slug' => 'atencion', 'position' => 1]);
        $lesA1 = $modA->lessons()->create(['course_id' => $courseA->id, 'title' => 'Primer año', 'slug' => 'primer-ano', 'position' => 1]);
        $lesA2 = $modA->lessons()->create(['course_id' => $courseA->id, 'title' => 'Adolescente', 'slug' => 'adolescente', 'position' => 2]);

        $cohortA = ScheduledCourse::create([
            'curso_id' => $courseA->id,
            'user_id' => $admin->id,
            'identificador' => 'MAYO-2027-PREM',
            'fecha_inicio' => '2027-03-01 00:00:00',
            'fecha_fin' => '2027-05-07 00:00:00',
            'activo' => 'si',
        ]);

        ContenidoProgramado::create([
            'curso_programado_id' => $cohortA->id,
            'contenido' => [
                ['id' => $modA->id, 'orden' => 1, 'fecha_inicial' => '01/03/2027', 'fecha_final' => '07/05/2027', 'hora_inicial' => '00:00', 'hora_final' => '23:59'],
                ['id' => $lesA1->id, 'orden' => 1, 'fecha_inicial' => '01/03/2027', 'fecha_final' => '07/05/2027', 'hora_inicial' => '00:00', 'hora_final' => '23:59'],
                ['id' => $lesA2->id, 'orden' => 2, 'fecha_inicial' => '02/03/2027', 'fecha_final' => '07/05/2027', 'hora_inicial' => '00:00', 'hora_final' => '23:59'],
            ],
        ]);

        $courseB = Course::create(['titulo' => 'Curso Asincrónico', 'slug' => 'async', 'activo' => 'si']);
        $modB = $courseB->modules()->create(['title' => 'Atención nutricia', 'slug' => 'atencion-b', 'position' => 1]);
        $lesB1 = $modB->lessons()->create(['course_id' => $courseB->id, 'title' => 'Primer año', 'slug' => 'primer-ano-b', 'position' => 1]);
        $lesB2 = $modB->lessons()->create(['course_id' => $courseB->id, 'title' => 'Adolescente', 'slug' => 'adolescente-b', 'position' => 2]);

        $cohortB = ScheduledCourse::create([
            'curso_id' => $courseB->id,
            'user_id' => $admin->id,
            'identificador' => 'MAYO-2027-ASYNC',
            'fecha_inicio' => '2027-03-01 00:00:00',
            'fecha_fin' => '2027-05-07 00:00:00',
            'activo' => 'si',
        ]);

        $this->actingAs($admin)
            ->get("/admin/registro/contenido?cp_id={$cohortB->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Schedules/Content')
                ->where('cohort.start_date_ymd', '2027-03-01')
                ->where('cohort.end_date_ymd', '2027-05-07')
                ->has('sourceCohorts', 1)
                ->where('sourceCohorts.0.id', $cohortA->id)
                ->where('sourceCohorts.0.entries.0.fecha_inicial', '2027-03-01')
                ->where('sourceCohorts.0.entries.1.fecha_inicial', '2027-03-02')
            );

        $this->actingAs($admin)->post('/admin/registro/contenido/store', [
            'curso_programado_id' => $cohortB->id,
            'items' => [
                ['id' => $modB->id, 'orden' => 1, 'fecha_inicial' => '2027-03-01', 'fecha_final' => '2027-05-07', 'hora_inicial' => '00:00', 'hora_final' => '23:59'],
                ['id' => $lesB1->id, 'orden' => 1, 'fecha_inicial' => '2027-03-01', 'fecha_final' => '2027-05-07', 'hora_inicial' => '00:00', 'hora_final' => '23:59'],
                ['id' => $lesB2->id, 'orden' => 2, 'fecha_inicial' => '2027-03-02', 'fecha_final' => '2027-05-07', 'hora_inicial' => '00:00', 'hora_final' => '23:59'],
            ],
        ])->assertRedirect();

        // Títulos intactos
        $this->assertSame('Primer año', $lesB1->fresh()->title);
        $this->assertSame('Adolescente', $lesB2->fresh()->title);

        // Evaluación de fechas: día 1 abre clase 1, clase 2 sigue bloqueada hasta día 2, y ambas cierran el 07/05
        $access = app(EnrollmentAccessService::class);
        $day1 = Carbon::parse('2027-03-01 12:00:00');
        $day2 = Carbon::parse('2027-03-02 12:00:00');
        $afterClose = Carbon::parse('2027-05-08 00:05:00');

        $this->assertTrue($access->evaluateSchedule($cohortB->id, $admin->id, $lesB1->id, $modB->id, null, $day1)['is_available']);
        $this->assertFalse($access->evaluateSchedule($cohortB->id, $admin->id, $lesB2->id, $modB->id, null, $day1)['is_available']);
        $this->assertTrue($access->evaluateSchedule($cohortB->id, $admin->id, $lesB2->id, $modB->id, null, $day2)['is_available']);
        $this->assertFalse($access->evaluateSchedule($cohortB->id, $admin->id, $lesB1->id, $modB->id, null, $afterClose)['is_available']);
        $this->assertFalse($access->evaluateSchedule($cohortB->id, $admin->id, $lesB2->id, $modB->id, null, $afterClose)['is_available']);
    }
}
