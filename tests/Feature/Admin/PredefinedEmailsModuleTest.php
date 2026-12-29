<?php

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->tempSqlite = sys_get_temp_dir().DIRECTORY_SEPARATOR.'comm_test_'.uniqid().'.sqlite';
    config(['elearning.communications_sqlite_path' => $this->tempSqlite]);
});

afterEach(function () {
    if (isset($this->tempSqlite) && is_file($this->tempSqlite)) {
        @unlink($this->tempSqlite);
    }
});

function createAdminUser(): User
{
    $role = Role::firstOrCreate(
        ['slug' => 'admin'],
        ['name' => 'Admin', 'description' => 'Administrator']
    );

    $user = User::factory()->create([
        'email_verified_at' => now(),
        'activo' => 'si',
    ]);
    $user->roles()->attach($role->id);

    return $user;
}

it('restricts access to admins only and starts with zero invented templates', function () {
    $this->get('/admin/comunicaciones/correos-predefinidos')->assertRedirect('/login');

    $student = User::factory()->create(['email_verified_at' => now(), 'activo' => 'si']);
    $this->actingAs($student)->get('/admin/comunicaciones/correos-predefinidos')->assertForbidden();

    $admin = createAdminUser();
    $this->actingAs($admin)
        ->get('/admin/comunicaciones/correos-predefinidos')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Communications/PredefinedEmails')
            ->has('templates', 0)
            ->has('categories', 0)
            ->has('visualSettings')
        );
});

it('supports category and template CRUD, duplication, toggle, and deletion', function () {
    $admin = createAdminUser();

    $catRes = $this->actingAs($admin)->postJson('/admin/comunicaciones/categorias', [
        'name' => 'Inscripciones',
        'color' => '#FF6B52',
    ])->assertCreated();

    $categoryId = $catRes->json('category.id');

    $tplRes = $this->actingAs($admin)->postJson('/admin/comunicaciones/plantillas', [
        'category_id' => $categoryId,
        'name' => 'Bienvenida',
        'subject' => 'Hola {{nombre}}',
        'body_html' => '<p>Tu fecha límite es {{fecha_limite}}.</p>',
        'is_active' => true,
    ])->assertCreated();

    $tplId = $tplRes->json('template.id');
    expect(collect($tplRes->json('template.variables'))->pluck('key')->all())
        ->toContain('nombre', 'fecha_limite');

    $this->actingAs($admin)->putJson("/admin/comunicaciones/plantillas/{$tplId}", [
        'category_id' => $categoryId,
        'name' => 'Bienvenida Editada',
        'subject' => 'Hola {{nombre}}',
        'body_html' => '<p>Actualizado {{fecha_limite}}</p>',
        'is_active' => true,
    ])->assertOk();

    $dupRes = $this->actingAs($admin)->postJson("/admin/comunicaciones/plantillas/{$tplId}/duplicar")->assertCreated();
    expect($dupRes->json('template.is_active'))->toBeFalse();

    $this->actingAs($admin)->patchJson("/admin/comunicaciones/plantillas/{$tplId}/toggle")->assertOk();
    $this->actingAs($admin)->deleteJson("/admin/comunicaciones/plantillas/{$tplId}")->assertOk();
});

it('parses .docx files with formatting and dynamic variables and persists confirmed templates', function () {
    $admin = createAdminUser();

    $docxPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'test_'.uniqid().'.docx';
    $zip = new ZipArchive;
    $zip->open($docxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/></Types>');
    $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8"?>
        <w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
            <w:body>
                <w:p><w:pPr><w:pStyle w:val="Heading1"/></w:pPr><w:r><w:t>Recordatorio de Pago</w:t></w:r></w:p>
                <w:p><w:r><w:t>Asunto: Recordatorio para [Alumno]</w:t></w:r></w:p>
                <w:p><w:r><w:rPr><w:b/></w:rPr><w:t>Hola [Alumno]</w:t></w:r><w:r><w:t>, tu monto pendiente es {{monto_pendiente}}.</w:t></w:r></w:p>
            </w:body>
        </w:document>');
    $zip->close();

    $uploaded = new UploadedFile($docxPath, 'plantilla_prueba.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);

    $parseRes = $this->actingAs($admin)->post('/admin/comunicaciones/plantillas/importar-docx', [
        'file' => $uploaded,
    ])->assertOk();

    $candidates = $parseRes->json('candidates');
    expect($candidates)->toHaveCount(1);
    expect($candidates[0]['subject'])->toBe('Recordatorio para {{nombre}}');
    expect(collect($candidates[0]['variables'])->pluck('key')->all())->toContain('nombre', 'monto_pendiente');

    $this->actingAs($admin)->postJson('/admin/comunicaciones/plantillas/importar-docx/confirmar', [
        'filename' => 'plantilla_prueba.docx',
        'items' => [
            [
                'name' => $candidates[0]['name'],
                'subject' => $candidates[0]['subject'],
                'body_html' => $candidates[0]['body_html'],
                'variables' => $candidates[0]['variables'],
                'is_active' => true,
            ],
        ],
    ])->assertCreated();

    @unlink($docxPath);
});

it('validates required variables, saves drafts, sends emails via Mail, and filters history by student', function () {
    $admin = createAdminUser();
    $student = User::factory()->create(['nombre' => 'Juan', 'apellido' => 'Pérez', 'email' => 'juan@example.com', 'activo' => 'si']);

    config([
        'mail.default' => 'smtp',
        'mail.mailers.smtp.host' => 'smtp.example.com',
        'mail.from.address' => 'atencion@sapius.com.mx',
    ]);
    Mail::fake();

    $this->actingAs($admin)->postJson('/admin/comunicaciones/borradores', [
        'student_user_id' => $student->id,
        'recipient_name' => 'Juan Pérez',
        'recipient_email' => 'juan@example.com',
        'subject' => 'Hola {{nombre}}',
        'body_html' => '<p>Monto: {{monto}}</p>',
        'variables' => ['nombre' => 'Juan Pérez'],
    ])->assertOk();

    // Missing {{monto}} must fail with 422
    $this->actingAs($admin)->postJson('/admin/comunicaciones/enviar', [
        'student_user_id' => $student->id,
        'recipient_name' => 'Juan Pérez',
        'recipient_email' => 'juan@example.com',
        'subject' => 'Hola {{nombre}}',
        'body_html' => '<p>Monto: {{monto}}</p>',
        'variables' => ['nombre' => 'Juan Pérez'],
    ])->assertStatus(422);

    // Complete variables -> sends and logs
    $this->actingAs($admin)->postJson('/admin/comunicaciones/enviar', [
        'student_user_id' => $student->id,
        'recipient_name' => 'Juan Pérez',
        'recipient_email' => 'juan@example.com',
        'subject' => 'Hola {{nombre}}',
        'body_html' => '<p>Monto: {{monto}}</p>',
        'variables' => ['nombre' => 'Juan Pérez', 'monto' => '$500 MXN'],
    ])->assertOk();

    $historyRes = $this->actingAs($admin)->getJson("/admin/comunicaciones/alumnos/{$student->id}/historial")->assertOk();
    expect($historyRes->json('history'))->toHaveCount(2);
});
