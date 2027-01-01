<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('file_guias')) {
            return;
        }

        Schema::table('file_guias', function (Blueprint $table) {
            if (! Schema::hasColumn('file_guias', 'original_name')) {
                $table->string('original_name', 255)->nullable()->after('url');
            }
            if (! Schema::hasColumn('file_guias', 'size_bytes')) {
                $table->unsignedBigInteger('size_bytes')->nullable()->after('original_name');
            }
            if (! Schema::hasColumn('file_guias', 'uploaded_by')) {
                $table->unsignedBigInteger('uploaded_by')->nullable()->after('size_bytes');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('file_guias')) {
            return;
        }

        Schema::table('file_guias', function (Blueprint $table) {
            $columns = array_values(array_filter(
                ['uploaded_by', 'size_bytes', 'original_name'],
                fn (string $column) => Schema::hasColumn('file_guias', $column)
            ));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
