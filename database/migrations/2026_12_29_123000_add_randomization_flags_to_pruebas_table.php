<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pruebas')) {
            return;
        }

        Schema::table('pruebas', function (Blueprint $table) {
            if (! Schema::hasColumn('pruebas', 'shuffle_questions')) {
                $table->boolean('shuffle_questions')->default(true)->after('prevent_backtrack');
            }
            if (! Schema::hasColumn('pruebas', 'shuffle_answers')) {
                $table->boolean('shuffle_answers')->default(true)->after('shuffle_questions');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('pruebas')) {
            return;
        }

        Schema::table('pruebas', function (Blueprint $table) {
            if (Schema::hasColumn('pruebas', 'shuffle_answers')) {
                $table->dropColumn('shuffle_answers');
            }
            if (Schema::hasColumn('pruebas', 'shuffle_questions')) {
                $table->dropColumn('shuffle_questions');
            }
        });
    }
};
