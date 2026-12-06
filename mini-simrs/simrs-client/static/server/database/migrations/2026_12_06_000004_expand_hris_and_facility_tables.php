<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('installation_settings', function (Blueprint $table) {
            $table->text('facility_address')->nullable()->after('facility_name');
            $table->string('facility_phone', 40)->nullable()->after('facility_address');
            $table->string('facility_timezone', 12)->default('WIB')->after('facility_phone');
            $table->string('receipt_footer')->nullable()->after('facility_timezone');
        });

        Schema::table('staff_profiles', function (Blueprint $table) {
            $table->string('nik', 32)->nullable()->after('employee_code');
            $table->string('phone', 40)->nullable()->after('sip_number');
            $table->string('email', 160)->nullable()->after('phone');
            $table->string('employment_type', 24)->default('tetap')->after('email'); // tetap | kontrak | mitra | paruh_waktu
            $table->string('str_number', 80)->nullable()->after('specialization');
            $table->date('str_expires_at')->nullable()->after('str_number');
            $table->date('sip_expires_at')->nullable()->after('sip_number');
            $table->date('joined_at')->nullable()->after('employment_type');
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
            $table->foreignId('shift_id')->nullable()->constrained('shifts')->nullOnDelete();
            $table->unsignedTinyInteger('day_of_week'); // 1 (Senin) .. 7 (Minggu)
            $table->string('start_time', 8);
            $table->string('end_time', 8);
            $table->unsignedInteger('quota_per_session')->default(30);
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

        Schema::table('staff_profiles', function (Blueprint $table) {
            $table->dropColumn([
                'nik', 'phone', 'email', 'employment_type',
                'str_number', 'str_expires_at', 'sip_expires_at', 'joined_at',
            ]);
        });

        Schema::table('installation_settings', function (Blueprint $table) {
            $table->dropColumn([
                'facility_address', 'facility_phone', 'facility_timezone', 'receipt_footer',
            ]);
        });
    }
};
