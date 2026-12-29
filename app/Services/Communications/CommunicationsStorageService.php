<?php

namespace App\Services\Communications;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CommunicationsStorageService
{
    public const CONNECTION_NAME = 'communications_sqlite';

    protected static bool $schemaEnsured = false;

    public static function sqlitePath(): string
    {
        $configured = config('elearning.communications_sqlite_path');
        if (is_string($configured) && trim($configured) !== '') {
            return trim($configured);
        }

        return storage_path('app/private/communications/communications.sqlite');
    }

    public function configureConnection(): void
    {
        $path = self::sqlitePath();
        $dir = dirname($path);

        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        if (! file_exists($path)) {
            @touch($path);
            @chmod($path, 0664);
        }

        $current = config('database.connections.'.self::CONNECTION_NAME.'.database');
        if ($current !== $path) {
            config([
                'database.connections.'.self::CONNECTION_NAME => [
                    'driver' => 'sqlite',
                    'database' => $path,
                    'prefix' => '',
                    'foreign_key_constraints' => false,
                ],
            ]);
            DB::purge(self::CONNECTION_NAME);
            self::$schemaEnsured = false;
        }
    }

    public function ensureStorageReady(): void
    {
        $this->configureConnection();

        if (self::$schemaEnsured) {
            return;
        }

        $schema = Schema::connection(self::CONNECTION_NAME);

        if (! $schema->hasTable('communication_categories')) {
            $schema->create('communication_categories', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('slug')->index();
                $table->string('color', 32)->default('#101E33');
                $table->text('description')->nullable();
                $table->integer('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! $schema->hasTable('communication_templates')) {
            $schema->create('communication_templates', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('category_id')->nullable()->index();
                $table->string('name');
                $table->string('subject');
                $table->longText('body_html');
                $table->text('variables_json')->nullable();
                $table->text('notes')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->string('source_filename')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (! $schema->hasTable('communication_visual_settings')) {
            $schema->create('communication_visual_settings', function (Blueprint $table) {
                $table->id();
                $table->string('logo_url')->nullable();
                $table->string('primary_color', 32)->default('#101E33');
                $table->string('accent_color', 32)->default('#FF6B52');
                $table->string('background_color', 32)->default('#F4F6FA');
                $table->string('surface_color', 32)->default('#FFFFFF');
                $table->string('text_color', 32)->default('#1E293B');
                $table->string('font_family')->default("'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif");
                $table->string('header_title')->nullable();
                $table->string('header_subtitle')->nullable();
                $table->boolean('show_accent_bar')->default(true);
                $table->boolean('show_header_badge')->default(false);
                $table->string('header_badge_text')->nullable();
                $table->string('banner_image_url')->nullable();
                $table->text('signature_html')->nullable();
                $table->text('footer_html')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (! $schema->hasTable('communication_logs')) {
            $schema->create('communication_logs', function (Blueprint $table) {
                $table->id();
                $table->string('status', 32)->index();
                $table->unsignedBigInteger('template_id')->nullable()->index();
                $table->string('template_name')->nullable();
                $table->unsignedBigInteger('student_user_id')->nullable()->index();
                $table->string('recipient_name');
                $table->string('recipient_email')->index();
                $table->string('subject');
                $table->longText('body_html');
                $table->longText('rendered_html');
                $table->text('variables_payload_json')->nullable();
                $table->unsignedBigInteger('admin_user_id')->index();
                $table->string('admin_name');
                $table->string('admin_email')->nullable();
                $table->string('mailer_used', 64)->nullable();
                $table->text('error_message')->nullable();
                $table->timestamp('sent_at')->nullable()->index();
                $table->timestamps();
            });
        }

        $this->seedDefaultVisualSettingsIfEmpty();
        self::$schemaEnsured = true;
    }

    public static function defaultVisualAttributes(): array
    {
        return [
            'logo_url' => '/img/brand2026/logo-sapius-light.png',
            'primary_color' => '#101E33',
            'accent_color' => '#FF6B52',
            'background_color' => '#F4F6FA',
            'surface_color' => '#FFFFFF',
            'text_color' => '#1E293B',
            'font_family' => "'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif",
            'header_title' => 'SAPIUS',
            'header_subtitle' => 'Tu formación, nuestra pasión',
            'show_accent_bar' => true,
            'show_header_badge' => false,
            'header_badge_text' => 'Comunicado Institucional',
            'banner_image_url' => null,
            'signature_html' => '<p>Atentamente,<br><strong>Equipo de Atención a Alumnos Sapius</strong><br>WhatsApp Soporte: 999 364 8594 · atencion@sapius.com.mx</p>',
            'footer_html' => '<p>© Sapius Capacitación · Este comunicado institucional fue enviado a {{correo}}.</p>',
        ];
    }

    protected function seedDefaultVisualSettingsIfEmpty(): void
    {
        $conn = DB::connection(self::CONNECTION_NAME);
        if ($conn->table('communication_visual_settings')->count() === 0) {
            $now = now()->toDateTimeString();
            $conn->table('communication_visual_settings')->insert(array_merge(
                self::defaultVisualAttributes(),
                ['created_at' => $now, 'updated_at' => $now]
            ));
        }
    }
}
