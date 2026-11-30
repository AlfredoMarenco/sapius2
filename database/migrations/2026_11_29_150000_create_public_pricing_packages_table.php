<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('public_pricing_packages')) {
            Schema::create('public_pricing_packages', function (Blueprint $table) {
                $table->id();
                $table->string('page_scope', 60)->index();
                $table->string('section_group', 40)->default('main');
                $table->string('title');
                $table->string('ribbon', 80)->nullable();
                $table->string('price', 80);
                $table->string('old_price', 80)->nullable();
                $table->string('payment_note', 100)->default('Un solo pago');
                $table->text('description')->nullable();
                $table->json('features')->nullable();
                $table->string('footnote', 500)->nullable();
                $table->string('cta_label', 60)->default('Comprar');
                $table->string('cta_mode', 30)->default('buy');
                $table->string('border_variant', 20)->default('coral');
                $table->unsignedBigInteger('scheduled_course_id')->nullable()->index();
                $table->json('keywords')->nullable();
                $table->string('whatsapp_label', 255)->nullable();
                $table->string('custom_href', 255)->nullable();
                $table->integer('position')->default(1);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('public_pricing_packages');
    }
};
