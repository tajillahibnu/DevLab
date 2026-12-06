<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('installation_settings', function (Blueprint $table) {
            $table->boolean('require_initial_assessment_before_soap')->default(false)->after('receipt_footer');
        });

        Schema::table('patients', function (Blueprint $table) {
            $table->string('bpjs_number', 32)->nullable()->after('nik')->index();
        });

        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 120);
            $table->string('floor_label', 40)->default('Lantai 1');
            $table->string('room_type', 24)->default('consultation'); // consultation | triage | action | supporting
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('doctor_schedules', function (Blueprint $table) {
            $table->foreignId('room_id')->nullable()->after('unit_id')->constrained('rooms')->nullOnDelete();
            $table->unsignedInteger('reservation_quota')->default(10)->after('quota_per_session');
            $table->unsignedInteger('walkin_quota')->default(20)->after('reservation_quota');
            $table->unsignedInteger('reservation_grace_minutes')->default(30)->after('walkin_quota');
        });

        Schema::create('queue_channels', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 120);
            $table->string('category', 24)->index(); // general | consultation | supporting
            $table->string('prefix', 8);
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->boolean('requires_identity')->default(false);
            $table->boolean('requires_doctor_schedule')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('queues', function (Blueprint $table) {
            $table->dropUnique(['queue_date', 'unit_id', 'sequence_no']);
            $table->foreignId('queue_channel_id')->nullable()->after('unit_id')->constrained('queue_channels')->nullOnDelete();
            $table->foreignId('doctor_schedule_id')->nullable()->after('patient_id')->constrained('doctor_schedules')->nullOnDelete();
            $table->foreignId('doctor_id')->nullable()->after('doctor_schedule_id')->constrained('staff_profiles')->nullOnDelete();
            $table->foreignId('room_id')->nullable()->after('doctor_id')->constrained('rooms')->nullOnDelete();
            $table->string('source', 24)->default('loket')->after('status'); // kiosk | loket | reservation | referral
        });

        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->string('reservation_code', 40)->unique();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('doctor_schedule_id')->constrained('doctor_schedules')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->foreignId('doctor_id')->constrained('staff_profiles')->cascadeOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->date('reservation_date')->index();
            $table->string('slot_time', 8); // HH:MM
            $table->timestamp('scheduled_at');
            $table->timestamp('checkin_deadline_at')->index();
            $table->string('status', 24)->default('booked')->index(); // booked | checked_in | expired | cancelled
            $table->foreignId('queue_id')->nullable()->constrained('queues')->nullOnDelete();
            $table->timestamp('checked_in_at')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->index(['doctor_schedule_id', 'reservation_date', 'status']);
        });

        Schema::table('encounters', function (Blueprint $table) {
            $table->foreignId('doctor_schedule_id')->nullable()->after('doctor_id')->constrained('doctor_schedules')->nullOnDelete();
            $table->foreignId('room_id')->nullable()->after('doctor_schedule_id')->constrained('rooms')->nullOnDelete();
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
    }

    public function down(): void
    {
        Schema::dropIfExists('initial_assessments');

        Schema::table('encounters', function (Blueprint $table) {
            $table->dropConstrainedForeignId('room_id');
            $table->dropConstrainedForeignId('doctor_schedule_id');
        });

        Schema::dropIfExists('reservations');

        Schema::table('queues', function (Blueprint $table) {
            $table->dropConstrainedForeignId('room_id');
            $table->dropConstrainedForeignId('doctor_id');
            $table->dropConstrainedForeignId('doctor_schedule_id');
            $table->dropConstrainedForeignId('queue_channel_id');
            $table->dropColumn('source');
            $table->unique(['queue_date', 'unit_id', 'sequence_no']);
        });

        Schema::dropIfExists('queue_channels');

        Schema::table('doctor_schedules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('room_id');
            $table->dropColumn(['reservation_quota', 'walkin_quota', 'reservation_grace_minutes']);
        });

        Schema::dropIfExists('rooms');

        Schema::table('patients', function (Blueprint $table) {
            $table->dropColumn('bpjs_number');
        });

        Schema::table('installation_settings', function (Blueprint $table) {
            $table->dropColumn('require_initial_assessment_before_soap');
        });
    }
};
