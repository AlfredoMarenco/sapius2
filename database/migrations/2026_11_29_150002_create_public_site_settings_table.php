<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('public_site_settings')) {
            Schema::create('public_site_settings', function (Blueprint $table) {
                $table->id();
                $table->string('group_key', 80)->unique();
                $table->json('payload');
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('public_site_settings');
    }
};
