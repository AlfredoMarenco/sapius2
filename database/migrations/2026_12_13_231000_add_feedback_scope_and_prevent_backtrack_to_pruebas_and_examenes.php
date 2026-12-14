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
                if (! Schema::hasColumn('pruebas', 'feedback_scope')) {
                    $table->string('feedback_scope', 32)->default('incorrect_only');
                }
                if (! Schema::hasColumn('pruebas', 'prevent_backtrack')) {
                    $table->boolean('prevent_backtrack')->default(false);
                }
            });
        }

        if (Schema::hasTable('examenes')) {
            Schema::table('examenes', function (Blueprint $table) {
                if (! Schema::hasColumn('examenes', 'current_group_index')) {
                    $table->unsignedInteger('current_group_index')->default(0);
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pruebas')) {
            Schema::table('pruebas', function (Blueprint $table) {
                if (Schema::hasColumn('pruebas', 'feedback_scope')) {
                    $table->dropColumn('feedback_scope');
                }
                if (Schema::hasColumn('pruebas', 'prevent_backtrack')) {
                    $table->dropColumn('prevent_backtrack');
                }
            });
        }

        if (Schema::hasTable('examenes')) {
            Schema::table('examenes', function (Blueprint $table) {
                if (Schema::hasColumn('examenes', 'current_group_index')) {
                    $table->dropColumn('current_group_index');
                }
            });
        }
    }
};
