<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('installation_settings', function (Blueprint $table) {
            $table->string('stock_allocation_strategy', 16)->default('fefo')->after('require_initial_assessment_before_soap'); // fefo | fifo
            $table->boolean('require_pharmacy_verification')->default(true)->after('stock_allocation_strategy');
            $table->unsignedInteger('default_embalase_fee_idr')->default(2000)->after('require_pharmacy_verification');
            $table->unsignedInteger('default_racikan_fee_idr')->default(5000)->after('default_embalase_fee_idr');
            $table->boolean('allow_partial_payment')->default(true)->after('default_racikan_fee_idr');
        });

        Schema::create('service_catalog', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 160);
            $table->string('category', 24)->index(); // consultation | procedure | laboratory | radiology | nursing
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->foreignId('queue_channel_id')->nullable()->constrained('queue_channels')->nullOnDelete();
            $table->unsignedBigInteger('facility_fee_idr')->default(0);
            $table->unsignedBigInteger('doctor_fee_idr')->default(0);
            $table->unsignedBigInteger('total_price_idr')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('encounter_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('encounter_id')->constrained('encounters')->cascadeOnDelete();
            $table->foreignId('service_id')->constrained('service_catalog')->restrictOnDelete();
            $table->foreignId('performed_by')->nullable()->constrained('staff_profiles')->nullOnDelete();
            $table->unsignedInteger('qty')->default(1);
            $table->unsignedBigInteger('unit_price_idr');
            $table->unsignedBigInteger('line_total_idr');
            $table->string('status', 24)->default('ordered')->index(); // ordered | in_progress | completed | cancelled
            $table->text('result_notes')->nullable();
            $table->foreignId('supporting_queue_id')->nullable()->constrained('queues')->nullOnDelete();
            $table->foreignId('ordered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::table('items', function (Blueprint $table) {
            $table->string('drug_class', 24)->default('bebas')->after('category'); // bebas | bebas_terbatas | keras | psikotropika | narkotika | alkes
            $table->string('dosage_form', 32)->nullable()->after('drug_class'); // tablet | kapsul | sirup | injeksi | salep | alat
            $table->string('strength', 40)->nullable()->after('dosage_form');
            $table->string('kfa_code', 40)->nullable()->after('strength');
            $table->boolean('requires_prescription')->default(false)->after('kfa_code');
        });

        Schema::create('item_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->string('batch_no', 64);
            $table->date('expired_at')->index();
            $table->unsignedInteger('qty_received');
            $table->unsignedInteger('qty_remaining');
            $table->unsignedBigInteger('buy_price_idr')->default(0);
            $table->timestamp('received_at')->useCurrent();
            $table->timestamps();

            $table->unique(['item_id', 'batch_no']);
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('item_batch_id')->nullable()->after('item_id')->constrained('item_batches')->nullOnDelete();
        });

        Schema::table('prescriptions', function (Blueprint $table) {
            $table->json('verification_checklist')->nullable()->after('status');
            $table->foreignId('verified_by')->nullable()->after('verification_checklist')->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable()->after('verified_by');
            $table->unsignedInteger('embalase_fee_idr')->default(0)->after('verified_at');
            $table->text('notes')->nullable()->after('embalase_fee_idr');
        });

        // Rebuild prescription_items cleanly to allow nullable item_id (for compound racikan)
        Schema::create('prescription_items_v2', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prescription_id')->constrained('prescriptions')->cascadeOnDelete();
            $table->foreignId('item_id')->nullable()->constrained('items')->restrictOnDelete();
            $table->boolean('is_compound')->default(false);
            $table->string('compound_name', 120)->nullable();
            $table->unsignedInteger('qty');
            $table->string('compound_unit', 32)->nullable();
            $table->string('dosage_instruction');
            $table->unsignedBigInteger('unit_price_idr');
            $table->unsignedInteger('compound_fee_idr')->default(0);
            $table->timestamps();
        });

        Schema::drop('prescription_items');
        Schema::rename('prescription_items_v2', 'prescription_items');

        Schema::create('prescription_compound_ingredients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prescription_item_id')->constrained('prescription_items')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->unsignedInteger('qty');
            $table->unsignedBigInteger('unit_price_idr');
            $table->timestamps();
        });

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

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('insurer_id')->nullable()->after('patient_id')->constrained('insurers')->nullOnDelete();
            $table->string('insurance_claim_type', 24)->default('none')->after('insurer_id'); // none | direct_deduct | reimburse
            $table->string('insurance_policy_no', 64)->nullable()->after('insurance_claim_type');
            $table->unsignedBigInteger('insurer_covered_idr')->default(0)->after('total_idr');
            $table->unsignedBigInteger('patient_payable_idr')->default(0)->after('insurer_covered_idr');
            $table->string('insurance_claim_status', 24)->default('none')->after('status'); // none | pending_claim | submitted | settled
            $table->timestamp('claim_settled_at')->nullable()->after('paid_at');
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

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('insurer_id');
            $table->dropColumn([
                'insurance_claim_type',
                'insurance_policy_no',
                'insurer_covered_idr',
                'patient_payable_idr',
                'insurance_claim_status',
                'claim_settled_at',
            ]);
        });

        Schema::dropIfExists('insurers');
        Schema::dropIfExists('prescription_compound_ingredients');

        Schema::table('prescriptions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('verified_by');
            $table->dropColumn(['verification_checklist', 'verified_at', 'embalase_fee_idr', 'notes']);
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('item_batch_id');
        });

        Schema::dropIfExists('item_batches');

        Schema::table('items', function (Blueprint $table) {
            $table->dropColumn(['drug_class', 'dosage_form', 'strength', 'kfa_code', 'requires_prescription']);
        });

        Schema::dropIfExists('encounter_services');
        Schema::dropIfExists('service_catalog');

        Schema::table('installation_settings', function (Blueprint $table) {
            $table->dropColumn([
                'stock_allocation_strategy',
                'require_pharmacy_verification',
                'default_embalase_fee_idr',
                'default_racikan_fee_idr',
                'allow_partial_payment',
            ]);
        });
    }
};
