<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('queue_channels', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 120);
            $table->string('category', 24)->index(); // general | consultation | supporting
            $table->string('prefix', 8);
            $table->unsignedBigInteger('unit_id')->nullable()->index();
            $table->boolean('requires_identity')->default(false);
            $table->boolean('requires_doctor_schedule')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('queues', function (Blueprint $table) {
            $table->id();
            $table->date('queue_date')->index();
            $table->unsignedBigInteger('unit_id')->index();
            $table->foreignId('queue_channel_id')->nullable()->constrained('queue_channels')->nullOnDelete();
            $table->unsignedBigInteger('patient_id')->nullable()->index();
            $table->unsignedBigInteger('doctor_schedule_id')->nullable()->index();
            $table->unsignedBigInteger('doctor_id')->nullable()->index();
            $table->unsignedBigInteger('room_id')->nullable()->index();
            $table->unsignedInteger('sequence_no');
            $table->string('queue_number', 24);
            $table->string('status', 24)->default('waiting')->index(); // waiting | called | serving | done | cancelled
            $table->string('source', 24)->default('loket'); // kiosk | loket | reservation | referral
            $table->timestamp('called_at')->nullable();
            $table->timestamps();
        });

        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->string('reservation_code', 40)->unique();
            $table->unsignedBigInteger('patient_id')->index();
            $table->unsignedBigInteger('doctor_schedule_id')->index();
            $table->unsignedBigInteger('unit_id')->index();
            $table->unsignedBigInteger('doctor_id')->index();
            $table->unsignedBigInteger('room_id')->nullable()->index();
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
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
        Schema::dropIfExists('queues');
        Schema::dropIfExists('queue_channels');
    }
};
