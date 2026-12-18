<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_platform_licenses')) {
            Schema::create('user_platform_licenses', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('platform', 20);
                $table->unsignedSmallInteger('base_slots')->default(1);
                $table->unsignedSmallInteger('extra_slots')->default(0);
                $table->unsignedSmallInteger('max_slots')->default(2);
                $table->boolean('is_demo_unlimited')->default(false);
                $table->timestamp('last_self_replace_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'platform']);
            });
        }

        if (! Schema::hasTable('user_devices')) {
            Schema::create('user_devices', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('platform', 20);
                $table->string('device_identifier', 120);
                $table->string('device_name', 120)->nullable();
                $table->string('app_version', 40)->nullable();
                $table->string('status', 20)->default('active');
                $table->timestamp('last_active_at')->nullable();
                $table->string('last_ip', 45)->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->string('revoked_reason', 255)->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'device_identifier']);
                $table->index(['user_id', 'platform', 'status']);
            });
        }

        if (! Schema::hasTable('device_slot_orders')) {
            Schema::create('device_slot_orders', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('platform', 20);
                $table->unsignedSmallInteger('slots_added')->default(1);
                $table->decimal('amount', 10, 2);
                $table->string('currency', 10)->default('MXN');
                $table->string('status', 30)->default('pending');
                $table->string('openpay_charge_id', 100)->nullable()->index();
                $table->string('order_reference', 100)->unique();
                $table->timestamp('paid_at')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('device_slot_orders');
        Schema::dropIfExists('user_devices');
        Schema::dropIfExists('user_platform_licenses');
    }
};
