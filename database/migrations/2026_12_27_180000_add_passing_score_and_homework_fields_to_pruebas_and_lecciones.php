<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pruebas')) {
            Schema::table('pruebas', function (Blueprint $table) {
                if (! Schema::hasColumn('pruebas', 'passing_score')) {
                    $table->decimal('passing_score', 5, 2)->nullable();
                }
            });
        }

        if (Schema::hasTable('lecciones')) {
            Schema::table('lecciones', function (Blueprint $table) {
                if (! Schema::hasColumn('lecciones', 'homework_title')) {
                    $table->string('homework_title', 255)->nullable();
                }
                if (! Schema::hasColumn('lecciones', 'homework_points')) {
                    $table->unsignedInteger('homework_points')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pruebas')) {
            Schema::table('pruebas', function (Blueprint $table) {
                if (Schema::hasColumn('pruebas', 'passing_score')) {
                    $table->dropColumn('passing_score');
                }
            });
        }

        if (Schema::hasTable('lecciones')) {
            Schema::table('lecciones', function (Blueprint $table) {
                if (Schema::hasColumn('lecciones', 'homework_title')) {
                    $table->dropColumn('homework_title');
                }
                if (Schema::hasColumn('lecciones', 'homework_points')) {
                    $table->dropColumn('homework_points');
                }
            });
        }
    }
};
