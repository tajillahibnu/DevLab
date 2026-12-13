<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_banks', function (Blueprint $table) {
            $table->id();
            $table->string('question_code', 40)->unique();
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            $table->string('target_level', 16)->default('sd')->index(); // sd | smp | umum
            $table->string('question_type', 32)->index(); // pilihan_ganda | benar_salah_stimulus | benar_salah | jawaban_singkat | uraian
            $table->string('illustration_key', 32)->nullable();
            $table->string('stimulus_title', 200)->nullable();
            $table->text('stimulus_story')->nullable();
            $table->text('question_text');
            $table->json('payload')->nullable(); // options / stimulus_items / unit_suffix / rubric_guide / placeholder
            $table->json('answer_key')->nullable(); // correct_option / correct_tf / stimulus_answers / accepted_answers
            $table->unsignedInteger('default_points')->default(10);
            $table->unsignedInteger('default_seconds')->nullable();
            $table->text('friendly_tip')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('online_exams', function (Blueprint $table) {
            $table->id();
            $table->string('exam_code', 32)->unique();
            $table->string('title', 160);
            $table->string('target_level', 16)->default('sd')->index(); // sd | smp
            $table->string('grade_label', 64)->nullable(); // e.g. Kelas 3 - 5
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignId('classroom_id')->nullable()->constrained('classrooms')->nullOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->string('assessment_type', 24)->default('kuis'); // kuis | uts | uas
            $table->string('timing_mode', 24)->default('per_exam')->index(); // per_exam | per_question
            $table->unsignedInteger('duration_minutes')->default(30);
            $table->unsignedInteger('default_question_seconds')->nullable(); // used when timing_mode = per_question
            $table->boolean('shuffle_questions')->default(false);
            $table->boolean('shuffle_options')->default(false);
            $table->boolean('allow_anonymous_nisn')->default(true);
            $table->string('token_code', 24)->unique();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('exam_question_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('online_exam_id')->constrained('online_exams')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('question_banks')->restrictOnDelete();
            $table->unsignedInteger('order_num')->default(1);
            $table->unsignedInteger('points')->default(10);
            $table->unsignedInteger('question_seconds_override')->nullable();
            $table->timestamps();

            $table->unique(['online_exam_id', 'question_id']);
        });

        Schema::create('exam_attempts', function (Blueprint $table) {
            $table->id();
            $table->string('attempt_code', 40)->unique();
            $table->foreignId('online_exam_id')->constrained('online_exams')->cascadeOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->string('participant_name', 160);
            $table->string('submitted_nisn', 24)->nullable()->index();
            $table->string('storage_mode', 24)->default('nilai_umum')->index(); // relasi_nisn | nilai_umum
            $table->unsignedInteger('current_question_order')->default(1);
            $table->timestamp('question_started_at')->nullable();
            $table->timestamp('started_at')->useCurrent();
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->json('answers')->nullable(); // raw summary snapshot
            $table->decimal('objective_score', 5, 2)->default(0);
            $table->decimal('manual_score', 5, 2)->default(0);
            $table->decimal('score', 5, 2)->nullable();
            $table->unsignedInteger('correct_count')->default(0);
            $table->unsignedInteger('total_questions')->default(0);
            $table->unsignedInteger('essay_pending_count')->default(0);
            $table->string('status', 28)->default('in_progress')->index(); // in_progress | pending_review | submitted
            $table->timestamps();
        });

        Schema::create('exam_attempt_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_attempt_id')->constrained('exam_attempts')->cascadeOnDelete();
            $table->foreignId('exam_question_item_id')->constrained('exam_question_items')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('question_banks')->restrictOnDelete();
            $table->unsignedInteger('display_order')->default(1);
            $table->json('shuffled_options')->nullable(); // {"A":"C","B":"A","C":"D","D":"B"}
            $table->json('answer_payload')->nullable();
            $table->boolean('is_locked')->default(false);
            $table->boolean('is_correct')->nullable();
            $table->decimal('earned_points', 6, 2)->default(0);
            $table->decimal('max_points', 6, 2)->default(0);
            $table->decimal('teacher_score', 6, 2)->nullable();
            $table->text('teacher_comment')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->timestamps();

            $table->unique(['exam_attempt_id', 'exam_question_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_attempt_answers');
        Schema::dropIfExists('exam_attempts');
        Schema::dropIfExists('exam_question_items');
        Schema::dropIfExists('online_exams');
        Schema::dropIfExists('question_banks');
    }
};
