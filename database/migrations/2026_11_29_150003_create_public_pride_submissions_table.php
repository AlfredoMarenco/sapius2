<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('public_pride_submissions')) {
            Schema::create('public_pride_submissions', function (Blueprint $table) {
                $table->id();
                $table->string('name', 180);
                $table->string('email', 255)->nullable();
                $table->string('phone', 40)->nullable();
                $table->string('headline', 255);
                $table->text('testimonial');
                $table->unsignedTinyInteger('rating')->default(5);
                $table->string('img')->nullable();
                $table->string('status', 20)->default('pending')->index();
                $table->unsignedBigInteger('approved_pride_id')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('public_pride_submissions');
    }
};
