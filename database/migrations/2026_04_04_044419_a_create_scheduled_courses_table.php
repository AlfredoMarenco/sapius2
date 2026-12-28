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
        if (! Schema::hasTable('scheduled_courses')) {
            Schema::create('scheduled_courses', function (Blueprint $table) {
                $table->id();
                $table->foreignId('course_id')->constrained()->onDelete('cascade');
                $table->foreignId('instructor_id')->constrained('users')->onDelete('cascade');
                $table->dateTime('start_date');
                $table->dateTime('end_date');
                $table->decimal('price', 10, 2)->nullable();
                $table->string('internal_id')->unique()->nullable(); // Identificador
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scheduled_courses');
    }
};
