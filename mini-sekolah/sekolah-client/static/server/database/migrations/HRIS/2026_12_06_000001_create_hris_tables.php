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
            $table->string('name', 120);
            $table->string('unit_type', 32)->default('jurusan'); // jurusan | jenjang | tata_usaha | layanan_khusus
            $table->string('queue_prefix', 8)->default('A');
            $table->string('floor_label', 40)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->string('code', 24)->unique();
            $table->string('name', 120);
            $table->string('room_type', 32)->default('kelas'); // kelas | lab | kantor_guru | perpustakaan | tu
            $table->string('floor_label', 40)->default('Lantai 1');
            $table->unsignedInteger('capacity')->default(32);
            $table->unsignedInteger('map_x')->default(10);
            $table->unsignedInteger('map_y')->default(10);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('staff_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->string('employee_code', 32)->unique();
            $table->string('nik', 24)->nullable();
            $table->string('nuptk', 24)->nullable();
            $table->string('name', 160);
            $table->string('profession', 32)->default('guru'); // guru | wali_kelas | bk | tu | pustakawan | bendahara | kepala_sekolah
            $table->string('specialization', 120)->nullable();
            $table->string('employment_type', 24)->default('tetap'); // pns | pppk | tetap | honorer
            $table->string('sertifikasi_number', 64)->nullable();
            $table->string('sertifikasi_status', 24)->default('none'); // valid | expiring_soon | expired | none
            $table->date('sertifikasi_expires_at')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 160)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('name', 80);
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedInteger('grace_minutes')->default(15);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('teaching_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_profile_id')->constrained('staff_profiles')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('shifts')->nullOnDelete();
            $table->unsignedTinyInteger('day_of_week'); // 1 (Senin) .. 7 (Minggu)
            $table->time('start_time');
            $table->time('end_time');
            $table->string('subject_name', 120)->default('KBM Reguler');
            $table->unsignedInteger('daily_quota')->default(40);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('staff_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_profile_id')->constrained('staff_profiles')->cascadeOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('shifts')->nullOnDelete();
            $table->date('attendance_date')->index();
            $table->timestamp('check_in_at')->nullable();
            $table->timestamp('check_out_at')->nullable();
            $table->string('status', 24)->default('present'); // present | late | leave | absent
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['staff_profile_id', 'attendance_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_attendances');
        Schema::dropIfExists('teaching_schedules');
        Schema::dropIfExists('shifts');
        Schema::dropIfExists('staff_profiles');
        Schema::dropIfExists('rooms');
        Schema::dropIfExists('units');
    }
};
