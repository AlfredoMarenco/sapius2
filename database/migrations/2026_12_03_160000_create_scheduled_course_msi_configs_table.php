<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('scheduled_course_msi_configs')) {
            Schema::create('scheduled_course_msi_configs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('curso_programado_id')->unique();
                $table->boolean('enabled')->default(false);
                $table->json('allowed_months')->nullable();
                $table->boolean('allow_with_coupons')->default(true);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_course_msi_configs');
    }
};
