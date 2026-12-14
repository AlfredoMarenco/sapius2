<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('course_default_settings')) {
            Schema::table('course_default_settings', function (Blueprint $table) {
                if (! Schema::hasColumn('course_default_settings', 'is_in_review')) {
                    $table->boolean('is_in_review')->default(false)->after('default_modality');
                }
            });
        }

        if (Schema::hasTable('scheduled_course_settings')) {
            Schema::table('scheduled_course_settings', function (Blueprint $table) {
                if (! Schema::hasColumn('scheduled_course_settings', 'is_in_review')) {
                    $table->boolean('is_in_review')->default(false)->after('modality');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('course_default_settings') && Schema::hasColumn('course_default_settings', 'is_in_review')) {
            Schema::table('course_default_settings', function (Blueprint $table) {
                $table->dropColumn('is_in_review');
            });
        }

        if (Schema::hasTable('scheduled_course_settings') && Schema::hasColumn('scheduled_course_settings', 'is_in_review')) {
            Schema::table('scheduled_course_settings', function (Blueprint $table) {
                $table->dropColumn('is_in_review');
            });
        }
    }
};
