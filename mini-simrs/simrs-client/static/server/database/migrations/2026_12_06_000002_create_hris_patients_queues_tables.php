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
            $table->string('unit_type', 24)->default('poli'); // poli | igd | farmasi | kasir | gudang
            $table->string('queue_prefix', 8)->default('A');
            $table->string('floor_label', 40)->default('Lantai 1');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('staff_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->string('employee_code', 32)->unique();
            $table->string('name');
            $table->string('profession', 32)->index(); // dokter | perawat | apoteker | kasir | gudang | admin
            $table->string('specialization', 80)->nullable();
            $table->string('sip_number', 80)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->string('mrn', 32)->unique(); // No. Rekam Medis
            $table->string('nik', 32)->nullable()->index(); // Disiapkan nullable untuk SATUSEHAT nanti
            $table->string('name');
            $table->date('birth_date')->nullable();
            $table->string('gender', 8)->default('L'); // L | P
            $table->string('phone', 40)->nullable();
            $table->text('address')->nullable();
            $table->timestamps();
        });

        Schema::create('queues', function (Blueprint $table) {
            $table->id();
            $table->date('queue_date')->index();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->foreignId('patient_id')->nullable()->constrained('patients')->nullOnDelete();
            $table->unsignedInteger('sequence_no');
            $table->string('queue_number', 24);
            $table->string('status', 24)->default('waiting')->index(); // waiting | called | serving | done | cancelled
            $table->timestamp('called_at')->nullable();
            $table->timestamps();

            $table->unique(['queue_date', 'unit_id', 'sequence_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('queues');
        Schema::dropIfExists('patients');
        Schema::dropIfExists('staff_profiles');
        Schema::dropIfExists('units');
    }
};
