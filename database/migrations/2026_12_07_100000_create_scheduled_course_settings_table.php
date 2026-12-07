<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('scheduled_course_settings')) {
            Schema::create('scheduled_course_settings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('curso_programado_id')->unique();
                $table->string('modality', 32)->default('synchronous');
                $table->boolean('has_zoom_advisories')->default(true);
                $table->boolean('includes_physical_material')->default(false);
                $table->string('shipping_payment_mode', 32)->default('included');
                $table->decimal('shipping_max_covered_amount', 10, 2)->nullable();
                $table->string('physical_material_notes', 255)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_course_settings');
    }
};
