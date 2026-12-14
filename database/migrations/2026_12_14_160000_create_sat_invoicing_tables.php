<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_fiscal_profiles')) {
            Schema::create('user_fiscal_profiles', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->unique();
                $table->string('person_type', 16)->default('fisica');
                $table->string('rfc', 13)->index();
                $table->string('legal_name', 255);
                $table->string('tax_regime', 5);
                $table->string('postal_code', 5);
                $table->string('default_cfdi_use', 5)->default('G03');
                $table->string('default_payment_form', 5)->default('04');
                $table->string('billing_email', 180)->nullable();
                $table->string('constancia_pdf_path', 255)->nullable();
                $table->timestamp('constancia_uploaded_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('sat_invoices')) {
            Schema::create('sat_invoices', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->unsignedBigInteger('issued_by_user_id')->nullable();
                $table->string('invoice_scope', 20)->default('individual');
                $table->string('source_type', 32)->nullable();
                $table->unsignedBigInteger('source_id')->nullable();
                $table->string('provider', 24)->default('facturapi');
                $table->boolean('is_live')->default(false);
                $table->string('facturapi_invoice_id', 80)->nullable()->unique();
                $table->string('uuid', 64)->nullable()->index();
                $table->string('series', 25)->nullable();
                $table->string('folio_number', 40)->nullable();
                $table->string('status', 24)->default('valid');
                $table->string('cancellation_status', 32)->nullable();
                $table->string('cancellation_motive', 4)->nullable();
                $table->string('substitution_uuid', 64)->nullable();
                $table->string('receiver_rfc', 13)->index();
                $table->string('receiver_legal_name', 255);
                $table->string('receiver_tax_regime', 5);
                $table->string('receiver_postal_code', 5);
                $table->string('cfdi_use', 5);
                $table->string('payment_form', 5);
                $table->string('payment_method', 5)->default('PUE');
                $table->string('currency', 5)->default('MXN');
                $table->decimal('subtotal', 12, 2);
                $table->decimal('tax_amount', 12, 2);
                $table->decimal('total', 12, 2);
                $table->string('tax_mode', 16)->default('iva_16');
                $table->string('concept_description', 500);
                $table->string('product_key', 16)->default('86101700');
                $table->string('global_periodicity', 16)->nullable();
                $table->string('global_month', 4)->nullable();
                $table->unsignedSmallInteger('global_year')->nullable();
                $table->string('pdf_local_path', 255)->nullable();
                $table->string('xml_local_path', 255)->nullable();
                $table->json('raw_response')->nullable();
                $table->timestamp('stamped_at')->nullable();
                $table->timestamp('canceled_at')->nullable();
                $table->timestamps();

                $table->index(['source_type', 'source_id', 'status']);
            });
        }

        if (! Schema::hasTable('sat_invoice_items')) {
            Schema::create('sat_invoice_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('sat_invoice_id')->index();
                $table->string('source_type', 32)->nullable();
                $table->unsignedBigInteger('source_id')->nullable();
                $table->string('description', 500);
                $table->string('product_key', 16);
                $table->string('unit_key', 10)->default('E48');
                $table->unsignedInteger('quantity')->default(1);
                $table->decimal('unit_price', 12, 2);
                $table->decimal('total_amount', 12, 2);
                $table->string('tax_mode', 16)->default('iva_16');
                $table->timestamps();

                $table->index(['source_type', 'source_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sat_invoice_items');
        Schema::dropIfExists('sat_invoices');
        Schema::dropIfExists('user_fiscal_profiles');
    }
};
