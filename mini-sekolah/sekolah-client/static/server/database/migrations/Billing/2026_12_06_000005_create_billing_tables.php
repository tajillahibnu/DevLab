<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('funding_sources', function (Blueprint $table) {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('name', 120);
            $table->string('scheme', 24)->default('mandiri'); // mandiri | bos | beasiswa_pip | yayasan
            $table->unsignedTinyInteger('discount_percent')->default(0);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number', 40)->unique();
            $table->unsignedBigInteger('student_id')->index();
            $table->foreignId('funding_source_id')->nullable()->constrained('funding_sources')->nullOnDelete();
            $table->string('billing_period', 32)->default('2026-12');
            $table->unsignedBigInteger('subtotal_idr')->default(0);
            $table->unsignedBigInteger('discount_idr')->default(0);
            $table->unsignedBigInteger('covered_by_fund_idr')->default(0);
            $table->unsignedBigInteger('student_due_idr')->default(0);
            $table->unsignedBigInteger('paid_amount_idr')->default(0);
            $table->string('fund_claim_status', 24)->default('none'); // none | pending | settled
            $table->string('status', 24)->default('unpaid')->index(); // unpaid | partial | paid | cancelled
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at')->useCurrent();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->string('item_type', 32)->default('spp'); // spp | kegiatan | seragam | denda_perpus | layanan_surat
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('description', 200);
            $table->unsignedInteger('qty')->default(1);
            $table->unsignedBigInteger('unit_price_idr')->default(0);
            $table->unsignedBigInteger('total_idr')->default(0);
            $table->timestamps();
        });

        Schema::create('invoice_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->string('receipt_number', 40)->unique();
            $table->string('payment_method', 24)->default('tunai'); // tunai | qris | transfer | va_bank
            $table->unsignedBigInteger('amount_idr')->default(0);
            $table->string('paid_by_name', 120)->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->useCurrent();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_payments');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('funding_sources');
    }
};
