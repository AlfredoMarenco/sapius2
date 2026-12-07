<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('shipping_package_presets')) {
            Schema::create('shipping_package_presets', function (Blueprint $table) {
                $table->id();
                $table->string('name', 150);
                $table->string('description')->nullable();
                $table->decimal('weight_kg', 8, 2)->default(1.00);
                $table->decimal('length_cm', 8, 2)->default(30.00);
                $table->decimal('width_cm', 8, 2)->default(23.00);
                $table->decimal('height_cm', 8, 2)->default(8.00);
                $table->string('sat_consignment_note', 32)->default('55101500');
                $table->string('sat_package_type', 32)->default('4G');
                $table->decimal('declared_value', 10, 2)->default(500.00);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('course_default_settings')) {
            Schema::create('course_default_settings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('curso_id')->unique();
                $table->string('default_modality', 32)->default('synchronous');
                $table->boolean('default_includes_physical_material')->default(false);
                $table->unsignedBigInteger('default_package_preset_id')->nullable();
                $table->string('allowed_delivery_modes', 32)->default('both');
                $table->string('default_shipping_payment_mode', 32)->default('included');
                $table->decimal('default_shipping_max_covered_amount', 10, 2)->nullable();
                $table->string('default_physical_material_notes', 255)->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('scheduled_course_settings')) {
            Schema::table('scheduled_course_settings', function (Blueprint $table) {
                if (! Schema::hasColumn('scheduled_course_settings', 'default_package_preset_id')) {
                    $table->unsignedBigInteger('default_package_preset_id')->nullable()->after('physical_material_notes');
                }
                if (! Schema::hasColumn('scheduled_course_settings', 'allowed_delivery_modes')) {
                    $table->string('allowed_delivery_modes', 32)->default('both')->after('default_package_preset_id');
                }
            });
        }

        if (! Schema::hasTable('cohort_delivery_rounds')) {
            Schema::create('cohort_delivery_rounds', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('curso_programado_id')->index();
                $table->unsignedInteger('round_number')->default(1);
                $table->string('title', 150);
                $table->unsignedBigInteger('package_preset_id')->nullable();
                $table->date('confirmation_deadline')->nullable();
                $table->date('planned_shipping_date')->nullable();
                $table->date('planned_classroom_date')->nullable();
                $table->string('classroom_time_window', 100)->nullable();
                $table->string('classroom_location', 255)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('student_shipping_addresses')) {
            Schema::create('student_shipping_addresses', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('recipient_name', 150);
                $table->string('phone', 30);
                $table->string('email', 150)->nullable();
                $table->string('street', 180);
                $table->string('ext_number', 40);
                $table->string('int_number', 40)->nullable();
                $table->string('neighborhood', 150);
                $table->string('postal_code', 10);
                $table->string('city', 120);
                $table->string('state', 120);
                $table->string('country_code', 5)->default('MX');
                $table->string('references', 255)->nullable();
                $table->boolean('is_default')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('material_shipments')) {
            Schema::create('material_shipments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('inscripcion_id')->index();
                $table->unsignedBigInteger('curso_programado_id')->index();
                $table->unsignedBigInteger('delivery_round_id')->nullable()->index();
                $table->unsignedBigInteger('package_preset_id')->nullable();
                $table->string('delivery_mode', 24)->default('pending_choice');
                $table->string('status', 32)->default('pending_student');
                $table->boolean('is_late_cutoff')->default(false);
                $table->timestamp('confirmed_at')->nullable();
                $table->json('address_snapshot')->nullable();
                $table->string('provider', 32)->nullable();
                $table->string('carrier', 80)->nullable();
                $table->string('service_level', 100)->nullable();
                $table->string('external_quotation_id', 120)->nullable();
                $table->string('external_rate_id', 120)->nullable();
                $table->string('external_shipment_id', 120)->nullable();
                $table->string('tracking_number', 120)->nullable()->index();
                $table->string('tracking_url', 500)->nullable();
                $table->string('label_url', 500)->nullable();
                $table->string('label_local_path', 255)->nullable();
                $table->decimal('shipping_cost', 10, 2)->nullable();
                $table->string('paid_by', 24)->default('sapius');
                $table->json('tracking_events')->nullable();
                $table->timestamp('delivered_at')->nullable();
                $table->unsignedBigInteger('delivered_by_user_id')->nullable();
                $table->string('delivery_notes', 500)->nullable();
                $table->timestamps();

                $table->unique(['inscripcion_id', 'delivery_round_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('material_shipments');
        Schema::dropIfExists('student_shipping_addresses');
        Schema::dropIfExists('cohort_delivery_rounds');

        if (Schema::hasTable('scheduled_course_settings')) {
            Schema::table('scheduled_course_settings', function (Blueprint $table) {
                $columns = array_filter([
                    Schema::hasColumn('scheduled_course_settings', 'default_package_preset_id') ? 'default_package_preset_id' : null,
                    Schema::hasColumn('scheduled_course_settings', 'allowed_delivery_modes') ? 'allowed_delivery_modes' : null,
                ]);

                if (! empty($columns)) {
                    $table->dropColumn($columns);
                }
            });
        }

        Schema::dropIfExists('course_default_settings');
        Schema::dropIfExists('shipping_package_presets');
    }
};
