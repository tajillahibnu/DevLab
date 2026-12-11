<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('name');
            $table->string('unit_type', 24)->default('general'); // general | poli | igd | farmasi | kasir | gudang
            $table->string('queue_prefix', 8)->default('A');
            $table->string('floor_label', 40)->default('Lantai 1');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 120);
            $table->string('floor_label', 40)->default('Lantai 1');
            $table->string('room_type', 24)->default('general'); // general | consultation | triage | action | supporting
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('staff_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->string('employee_code', 32)->unique();
            $table->string('nik', 32)->nullable();
            $table->string('name');
            $table->string('profession', 32)->index();
            $table->string('specialization', 80)->nullable();
            $table->string('str_number', 80)->nullable();
            $table->date('str_expires_at')->nullable();
            $table->string('sip_number', 80)->nullable();
            $table->date('sip_expires_at')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 160)->nullable();
            $table->string('employment_type', 24)->default('tetap'); // tetap | kontrak | mitra | paruh_waktu
            $table->date('joined_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('name', 80);
            $table->string('start_time', 8); // HH:MM
            $table->string('end_time', 8);   // HH:MM
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('doctor_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_id')->constrained('staff_profiles')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('shifts')->nullOnDelete();
            $table->unsignedTinyInteger('day_of_week'); // 1 (Senin) .. 7 (Minggu)
            $table->string('start_time', 8);
            $table->string('end_time', 8);
            $table->unsignedInteger('quota_per_session')->default(30);
            $table->unsignedInteger('reservation_quota')->default(10);
            $table->unsignedInteger('walkin_quota')->default(20);
            $table->unsignedInteger('reservation_grace_minutes')->default(30);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['unit_id', 'day_of_week', 'is_active']);
        });

        Schema::create('staff_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_id')->constrained('staff_profiles')->cascadeOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('shifts')->nullOnDelete();
            $table->date('attendance_date')->index();
            $table->timestamp('check_in_at')->nullable();
            $table->timestamp('check_out_at')->nullable();
            $table->string('status', 24)->default('present'); // present | late | leave | sick | off
            $table->string('note')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['staff_id', 'attendance_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_attendances');
        Schema::dropIfExists('doctor_schedules');
        Schema::dropIfExists('shifts');
        Schema::dropIfExists('staff_profiles');
        Schema::dropIfExists('rooms');
        Schema::dropIfExists('units');
    }
};
