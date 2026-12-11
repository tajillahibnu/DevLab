<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prescriptions', function (Blueprint $table) {
            $table->id();
            $table->string('prescription_no', 40)->unique();
            $table->unsignedBigInteger('encounter_id')->index();
            $table->unsignedBigInteger('doctor_id')->nullable()->index();
            $table->string('status', 24)->default('draft')->index(); // draft | dispensed | cancelled
            $table->json('verification_checklist')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->unsignedInteger('embalase_fee_idr')->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('dispensed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dispensed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('prescription_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prescription_id')->constrained('prescriptions')->cascadeOnDelete();
            $table->unsignedBigInteger('item_id')->nullable()->index();
            $table->boolean('is_compound')->default(false);
            $table->string('compound_name', 120)->nullable();
            $table->unsignedInteger('qty');
            $table->string('compound_unit', 32)->nullable();
            $table->string('dosage_instruction');
            $table->unsignedBigInteger('unit_price_idr');
            $table->unsignedInteger('compound_fee_idr')->default(0);
            $table->timestamps();
        });

        Schema::create('prescription_compound_ingredients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prescription_item_id')->constrained('prescription_items')->cascadeOnDelete();
            $table->unsignedBigInteger('item_id')->index();
            $table->unsignedInteger('qty');
            $table->unsignedBigInteger('unit_price_idr');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prescription_compound_ingredients');
        Schema::dropIfExists('prescription_items');
        Schema::dropIfExists('prescriptions');
    }
};
