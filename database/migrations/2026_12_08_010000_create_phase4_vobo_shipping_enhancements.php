<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('yucatan_delivery_universities')) {
            Schema::create('yucatan_delivery_universities', function (Blueprint $table) {
                $table->id();
                $table->string('name', 180)->unique();
                $table->string('short_name', 80);
                $table->string('city', 80)->default('Mérida');
                $table->boolean('is_local_delivery')->default(true);
                $table->string('delivery_point', 255)->nullable();
                $table->dateTime('planned_delivery_at')->nullable();
                $table->string('delivery_time_window', 120)->nullable();
                $table->string('delivery_instructions', 255)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (Schema::hasTable('material_shipments')) {
            Schema::table('material_shipments', function (Blueprint $table) {
                if (! Schema::hasColumn('material_shipments', 'university_name')) {
                    $table->string('university_name', 180)->nullable()->index()->after('user_id');
                }
                if (! Schema::hasColumn('material_shipments', 'yucatan_university_id')) {
                    $table->unsignedBigInteger('yucatan_university_id')->nullable()->index()->after('university_name');
                }
                if (! Schema::hasColumn('material_shipments', 'is_local_exception_shipping')) {
                    $table->boolean('is_local_exception_shipping')->default(false)->after('yucatan_university_id');
                }
                if (! Schema::hasColumn('material_shipments', 'payment_settled')) {
                    $table->boolean('payment_settled')->default(true)->after('paid_by');
                }
                if (! Schema::hasColumn('material_shipments', 'disclaimer_accepted_at')) {
                    $table->timestamp('disclaimer_accepted_at')->nullable()->after('confirmed_at');
                }
                if (! Schema::hasColumn('material_shipments', 'shipment_number')) {
                    $table->unsignedTinyInteger('shipment_number')->default(1)->after('status');
                }
                if (! Schema::hasColumn('material_shipments', 'reship_base_cost')) {
                    $table->decimal('reship_base_cost', 10, 2)->nullable()->after('shipping_cost');
                }
                if (! Schema::hasColumn('material_shipments', 'reship_charge_amount')) {
                    $table->decimal('reship_charge_amount', 10, 2)->nullable()->after('reship_base_cost');
                }
                if (! Schema::hasColumn('material_shipments', 'reship_paid_at')) {
                    $table->timestamp('reship_paid_at')->nullable()->after('reship_charge_amount');
                }
                if (! Schema::hasColumn('material_shipments', 'reship_payment_reference')) {
                    $table->string('reship_payment_reference', 120)->nullable()->after('reship_paid_at');
                }
                if (! Schema::hasColumn('material_shipments', 'incident_notified_at')) {
                    $table->timestamp('incident_notified_at')->nullable()->after('tracking_events');
                }
                if (! Schema::hasColumn('material_shipments', 'deadline_reminder_sent_at')) {
                    $table->timestamp('deadline_reminder_sent_at')->nullable()->after('incident_notified_at');
                }
                if (! Schema::hasColumn('material_shipments', 'pickup_id')) {
                    $table->string('pickup_id', 120)->nullable()->after('external_shipment_id');
                }
                if (! Schema::hasColumn('material_shipments', 'pickup_scheduled_date')) {
                    $table->date('pickup_scheduled_date')->nullable()->after('pickup_id');
                }
            });
        }

        if (! Schema::hasTable('shipping_pickups')) {
            Schema::create('shipping_pickups', function (Blueprint $table) {
                $table->id();
                $table->string('provider', 32);
                $table->string('carrier', 80);
                $table->string('external_pickup_id', 120)->nullable();
                $table->date('scheduled_date');
                $table->string('time_window_start', 16)->default('09:00');
                $table->string('time_window_end', 16)->default('18:00');
                $table->unsignedInteger('packages_count')->default(1);
                $table->decimal('total_weight_kg', 8, 2)->default(1.00);
                $table->json('shipment_ids');
                $table->string('status', 32)->default('scheduled');
                $table->json('provider_response')->nullable();
                $table->unsignedBigInteger('created_by_user_id')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('cohort_delivery_rounds')) {
            Schema::table('cohort_delivery_rounds', function (Blueprint $table) {
                if (! Schema::hasColumn('cohort_delivery_rounds', 'tracking_available_date')) {
                    $table->date('tracking_available_date')->nullable()->after('planned_shipping_date');
                }
                if (! Schema::hasColumn('cohort_delivery_rounds', 'auto_pickup_date')) {
                    $table->date('auto_pickup_date')->nullable()->after('tracking_available_date');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cohort_delivery_rounds')) {
            Schema::table('cohort_delivery_rounds', function (Blueprint $table) {
                $cols = array_filter([
                    Schema::hasColumn('cohort_delivery_rounds', 'tracking_available_date') ? 'tracking_available_date' : null,
                    Schema::hasColumn('cohort_delivery_rounds', 'auto_pickup_date') ? 'auto_pickup_date' : null,
                ]);
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }

        Schema::dropIfExists('shipping_pickups');

        if (Schema::hasTable('material_shipments')) {
            Schema::table('material_shipments', function (Blueprint $table) {
                $cols = array_filter([
                    Schema::hasColumn('material_shipments', 'university_name') ? 'university_name' : null,
                    Schema::hasColumn('material_shipments', 'yucatan_university_id') ? 'yucatan_university_id' : null,
                    Schema::hasColumn('material_shipments', 'is_local_exception_shipping') ? 'is_local_exception_shipping' : null,
                    Schema::hasColumn('material_shipments', 'payment_settled') ? 'payment_settled' : null,
                    Schema::hasColumn('material_shipments', 'disclaimer_accepted_at') ? 'disclaimer_accepted_at' : null,
                    Schema::hasColumn('material_shipments', 'shipment_number') ? 'shipment_number' : null,
                    Schema::hasColumn('material_shipments', 'reship_base_cost') ? 'reship_base_cost' : null,
                    Schema::hasColumn('material_shipments', 'reship_charge_amount') ? 'reship_charge_amount' : null,
                    Schema::hasColumn('material_shipments', 'reship_paid_at') ? 'reship_paid_at' : null,
                    Schema::hasColumn('material_shipments', 'reship_payment_reference') ? 'reship_payment_reference' : null,
                    Schema::hasColumn('material_shipments', 'incident_notified_at') ? 'incident_notified_at' : null,
                    Schema::hasColumn('material_shipments', 'deadline_reminder_sent_at') ? 'deadline_reminder_sent_at' : null,
                    Schema::hasColumn('material_shipments', 'pickup_id') ? 'pickup_id' : null,
                    Schema::hasColumn('material_shipments', 'pickup_scheduled_date') ? 'pickup_scheduled_date' : null,
                ]);
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }

        Schema::dropIfExists('yucatan_delivery_universities');
    }
};
