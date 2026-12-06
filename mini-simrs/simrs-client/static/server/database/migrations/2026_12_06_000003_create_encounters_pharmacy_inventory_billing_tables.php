<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('encounters', function (Blueprint $table) {
            $table->id();
            $table->string('encounter_no', 40)->unique();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained('staff_profiles')->nullOnDelete();
            $table->foreignId('queue_id')->nullable()->constrained('queues')->nullOnDelete();
            $table->string('status', 24)->default('registered')->index(); // registered | in_progress | completed | billed | cancelled
            $table->text('chief_complaint')->nullable();
            $table->timestamp('registered_at')->useCurrent();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('balance_deducted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('soap_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('encounter_id')->unique()->constrained('encounters')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('subjective')->nullable();
            $table->text('objective')->nullable();
            $table->text('assessment')->nullable();
            $table->text('plan')->nullable();
            $table->json('vitals')->nullable();
            $table->boolean('is_finalized')->default(false);
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();
        });

        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 40)->unique();
            $table->string('name');
            $table->string('category', 24)->default('medicine')->index(); // medicine | consumable | equipment
            $table->string('unit_label', 24)->default('tablet');
            $table->integer('stock_qty')->default(0);
            $table->integer('min_stock')->default(10);
            $table->unsignedBigInteger('sell_price_idr')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->string('movement_type', 24); // in | out | adjustment
            $table->integer('qty_delta');
            $table->integer('stock_before');
            $table->integer('stock_after');
            $table->string('reference_type', 48)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('note')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('prescriptions', function (Blueprint $table) {
            $table->id();
            $table->string('prescription_no', 40)->unique();
            $table->foreignId('encounter_id')->constrained('encounters')->cascadeOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained('staff_profiles')->nullOnDelete();
            $table->string('status', 24)->default('draft')->index(); // draft | dispensed | cancelled
            $table->foreignId('dispensed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dispensed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('prescription_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prescription_id')->constrained('prescriptions')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->unsignedInteger('qty');
            $table->string('dosage_instruction');
            $table->unsignedBigInteger('unit_price_idr');
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_no', 40)->unique();
            $table->foreignId('encounter_id')->unique()->constrained('encounters')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->unsignedBigInteger('subtotal_idr')->default(0);
            $table->unsignedBigInteger('discount_idr')->default(0);
            $table->unsignedBigInteger('total_idr')->default(0);
            $table->unsignedBigInteger('paid_idr')->default(0);
            $table->string('payment_method', 24)->nullable(); // cash | qris | transfer | debit
            $table->string('status', 24)->default('unpaid')->index(); // unpaid | paid | void
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('cashier_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->string('item_type', 24); // consultation | medicine | procedure
            $table->string('description');
            $table->unsignedInteger('qty')->default(1);
            $table->unsignedBigInteger('unit_price_idr');
            $table->unsignedBigInteger('line_total_idr');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('prescription_items');
        Schema::dropIfExists('prescriptions');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('items');
        Schema::dropIfExists('soap_notes');
        Schema::dropIfExists('encounters');
    }
};
