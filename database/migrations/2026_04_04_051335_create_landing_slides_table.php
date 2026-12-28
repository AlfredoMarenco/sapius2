<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('landing_slides')) {
            Schema::create('landing_slides', function (Blueprint $table) {
                $table->id();
                $table->string('title')->nullable();
                $table->string('img');
                $table->string('section')->default('slider-index');
                $table->integer('position')->default(0);
                $table->boolean('active')->default(true);
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('landing_slides');
    }
};
