<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->string('mrn', 32)->unique(); // No. Rekam Medis
            $table->string('nik', 32)->nullable()->index();
            $table->string('bpjs_number', 32)->nullable()->index();
            $table->string('name');
            $table->date('birth_date')->nullable();
            $table->string('gender', 8)->default('L'); // L | P
            $table->string('phone', 40)->nullable();
            $table->text('address')->nullable();
            $table->timestamps();
        });

        Schema::create('encounters', function (Blueprint $table) {
            $table->id();
            $table->string('encounter_no', 40)->unique();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->unsignedBigInteger('unit_id')->index();
            $table->unsignedBigInteger('doctor_id')->nullable()->index();
            $table->unsignedBigInteger('doctor_schedule_id')->nullable()->index();
            $table->unsignedBigInteger('room_id')->nullable()->index();
            $table->unsignedBigInteger('queue_id')->nullable()->index();
            $table->string('status', 24)->default('registered')->index(); // registered | in_progress | completed | billed | cancelled
            $table->text('chief_complaint')->nullable();
            $table->timestamp('registered_at')->useCurrent();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('balance_deducted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('initial_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('encounter_id')->unique()->constrained('encounters')->cascadeOnDelete();
            $table->foreignId('assessed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('height_cm', 5, 2)->nullable();
            $table->decimal('weight_kg', 5, 2)->nullable();
            $table->decimal('bmi', 4, 1)->nullable();
            $table->unsignedSmallInteger('systolic_bp')->nullable();
            $table->unsignedSmallInteger('diastolic_bp')->nullable();
            $table->unsignedSmallInteger('heart_rate')->nullable();
            $table->decimal('temperature_c', 4, 1)->nullable();
            $table->unsignedSmallInteger('respiratory_rate')->nullable();
            $table->unsignedSmallInteger('spo2')->nullable();
            $table->unsignedTinyInteger('pain_scale')->nullable();
            $table->string('allergies')->nullable();
            $table->text('chief_complaint')->nullable();
            $table->text('nursing_notes')->nullable();
            $table->timestamp('assessed_at')->useCurrent();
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

        Schema::create('service_catalog', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 160);
            $table->string('category', 24)->index(); // consultation | procedure | laboratory | radiology | nursing
            $table->unsignedBigInteger('unit_id')->nullable()->index();
            $table->unsignedBigInteger('queue_channel_id')->nullable()->index();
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
            $table->unsignedBigInteger('performed_by')->nullable()->index();
            $table->unsignedInteger('qty')->default(1);
            $table->unsignedBigInteger('unit_price_idr');
            $table->unsignedBigInteger('line_total_idr');
            $table->string('status', 24)->default('ordered')->index(); // ordered | in_progress | completed | cancelled
            $table->text('result_notes')->nullable();
            $table->unsignedBigInteger('supporting_queue_id')->nullable()->index();
            $table->foreignId('ordered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('clinical_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_role', 32)->nullable();
            $table->string('action', 64)->index();
            $table->string('target_type', 64);
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('summary');
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical_audit_logs');
        Schema::dropIfExists('encounter_services');
        Schema::dropIfExists('service_catalog');
        Schema::dropIfExists('soap_notes');
        Schema::dropIfExists('initial_assessments');
        Schema::dropIfExists('encounters');
        Schema::dropIfExists('patients');
    }
};
