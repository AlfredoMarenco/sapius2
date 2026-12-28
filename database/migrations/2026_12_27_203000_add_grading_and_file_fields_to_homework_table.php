<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('homework')) {
            return;
        }

        Schema::table('homework', function (Blueprint $table): void {
            if (! Schema::hasColumn('homework', 'file_path')) {
                $table->string('file_path', 255)->nullable()->after('is_late');
            }
            if (! Schema::hasColumn('homework', 'score')) {
                $table->decimal('score', 6, 2)->nullable()->after('file_path');
            }
            if (! Schema::hasColumn('homework', 'teacher_feedback')) {
                $table->text('teacher_feedback')->nullable()->after('score');
            }
            if (! Schema::hasColumn('homework', 'graded_at')) {
                $table->timestamp('graded_at')->nullable()->after('teacher_feedback');
            }
            if (! Schema::hasColumn('homework', 'graded_by')) {
                $table->unsignedBigInteger('graded_by')->nullable()->after('graded_at');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('homework')) {
            return;
        }

        Schema::table('homework', function (Blueprint $table): void {
            foreach (['graded_by', 'graded_at', 'teacher_feedback', 'score', 'file_path'] as $col) {
                if (Schema::hasColumn('homework', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
