<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_years', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 120);
            $table->string('semester', 16)->default('ganjil'); // ganjil | genap
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->string('nisn', 24)->unique();
            $table->string('nis', 24)->nullable()->unique();
            $table->string('nik', 24)->nullable();
            $table->string('name', 160);
            $table->date('birth_date')->nullable();
            $table->string('gender', 8)->default('L'); // L | P
            $table->string('grade_level', 16)->default('10');
            $table->string('guardian_name', 160)->nullable();
            $table->string('guardian_phone', 40)->nullable();
            $table->text('address')->nullable();
            $table->unsignedBigInteger('funding_source_id')->nullable()->index();
            $table->string('status', 24)->default('active')->index(); // active | graduated | transferred
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('classrooms', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 80);
            $table->string('grade_level', 16)->default('10');
            $table->unsignedBigInteger('unit_id')->nullable()->index();
            $table->unsignedBigInteger('room_id')->nullable()->index();
            $table->unsignedBigInteger('homeroom_staff_id')->nullable()->index();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->unsignedInteger('capacity')->default(36);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('student_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('classroom_id')->constrained('classrooms')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->string('status', 24)->default('active'); // active | promoted | completed
            $table->timestamp('enrolled_at')->useCurrent();
            $table->timestamps();

            $table->unique(['student_id', 'academic_year_id']);
        });

        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('name', 120);
            $table->string('category', 32)->default('wajib'); // wajib | peminatan | muatan_lokal | ekstrakurikuler
            $table->unsignedTinyInteger('credit_hours')->default(2);
            $table->unsignedTinyInteger('kkm_score')->default(75);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('class_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('session_code', 40)->unique();
            $table->foreignId('classroom_id')->constrained('classrooms')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->unsignedBigInteger('teacher_staff_id')->nullable()->index();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->date('session_date')->index();
            $table->string('topic', 200);
            $table->text('notes')->nullable();
            $table->string('status', 24)->default('scheduled'); // scheduled | ongoing | completed
            $table->json('attendance_summary')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();
        });

        Schema::create('student_assessments', function (Blueprint $table) {
            $table->id();
            $table->string('assessment_code', 48)->unique();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('classroom_id')->constrained('classrooms')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->unsignedBigInteger('teacher_staff_id')->nullable()->index();
            $table->string('assessment_type', 24)->default('rapor'); // tugas | uts | uas | praktik | rapor
            $table->decimal('score', 5, 2)->default(0);
            $table->string('predicate', 8)->nullable(); // A | B | C | D
            $table->text('teacher_note')->nullable();
            $table->boolean('is_finalized')->default(false)->index();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();
        });

        Schema::create('counseling_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->unsignedBigInteger('counselor_staff_id')->nullable()->index();
            $table->date('note_date')->index();
            $table->string('category', 24)->default('konseling'); // prestasi | konseling | pelanggaran
            $table->integer('points')->default(0);
            $table->string('summary', 255);
            $table->text('follow_up')->nullable();
            $table->boolean('parent_notified')->default(false);
            $table->timestamps();
        });

        Schema::create('school_service_catalog', function (Blueprint $table) {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('name', 160);
            $table->string('category', 32)->default('surat'); // surat | legalisir | ujian | ekstrakurikuler | lab
            $table->unsignedBigInteger('fee_idr')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('student_service_requests', function (Blueprint $table) {
            $table->id();
            $table->string('request_code', 40)->unique();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('service_catalog_id')->constrained('school_service_catalog')->restrictOnDelete();
            $table->foreignId('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 24)->default('requested'); // requested | processing | completed
            $table->text('result_note')->nullable();
            $table->unsignedBigInteger('fee_idr')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('academic_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 64)->index();
            $table->string('target_type', 64);
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('summary');
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_audit_logs');
        Schema::dropIfExists('student_service_requests');
        Schema::dropIfExists('school_service_catalog');
        Schema::dropIfExists('counseling_notes');
        Schema::dropIfExists('student_assessments');
        Schema::dropIfExists('class_sessions');
        Schema::dropIfExists('subjects');
        Schema::dropIfExists('student_enrollments');
        Schema::dropIfExists('classrooms');
        Schema::dropIfExists('students');
        Schema::dropIfExists('academic_years');
    }
};
