<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('public_faqs')) {
            Schema::create('public_faqs', function (Blueprint $table) {
                $table->id();
                $table->string('group_key', 60)->index();
                $table->string('category_key', 80)->index();
                $table->string('category_title', 200);
                $table->string('question', 500);
                $table->text('answer');
                $table->boolean('is_featured')->default(false);
                $table->integer('position')->default(1);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('public_faqs');
    }
};
