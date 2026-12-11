<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insurers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 160);
            $table->string('insurer_type', 32)->default('private_insurance'); // private_insurance | corporate | bpjs_non_bridging
            $table->string('default_claim_type', 24)->default('direct_deduct'); // direct_deduct | reimburse
            $table->string('coverage_mode', 24)->default('full'); // full | percentage | fixed_cap
            $table->unsignedBigInteger('coverage_value')->default(100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_no', 40)->unique();
            $table->unsignedBigInteger('encounter_id')->unique();
            $table->unsignedBigInteger('patient_id')->index();
            $table->foreignId('insurer_id')->nullable()->constrained('insurers')->nullOnDelete();
            $table->string('insurance_claim_type', 24)->default('none'); // none | direct_deduct | reimburse
            $table->string('insurance_policy_no', 64)->nullable();
            $table->unsignedBigInteger('subtotal_idr')->default(0);
            $table->unsignedBigInteger('discount_idr')->default(0);
            $table->unsignedBigInteger('total_idr')->default(0);
            $table->unsignedBigInteger('insurer_covered_idr')->default(0);
            $table->unsignedBigInteger('patient_payable_idr')->default(0);
            $table->unsignedBigInteger('paid_idr')->default(0);
            $table->string('payment_method', 24)->nullable(); // cash | qris | transfer | debit
            $table->string('status', 24)->default('unpaid')->index(); // unpaid | paid | void
            $table->string('insurance_claim_status', 24)->default('none'); // none | pending_claim | submitted | settled
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('claim_settled_at')->nullable();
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

        Schema::create('invoice_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->unsignedBigInteger('amount_idr');
            $table->string('payment_method', 24);
            $table->string('reference_no', 80)->nullable();
            $table->string('note')->nullable();
            $table->foreignId('cashier_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->useCurrent();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_payments');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('insurers');
    }
};
