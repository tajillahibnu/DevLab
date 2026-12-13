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
            $table->string('code', 24)->unique();
            $table->string('name', 120);
            $table->string('category', 24)->default('general'); // general | ppdb | akademik | keuangan
            $table->string('prefix', 8)->default('A');
            $table->unsignedBigInteger('unit_id')->nullable()->index();
            $table->boolean('requires_student_verification')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('queues', function (Blueprint $table) {
            $table->id();
            $table->date('queue_date')->index();
            $table->foreignId('queue_channel_id')->nullable()->constrained('queue_channels')->nullOnDelete();
            $table->unsignedBigInteger('unit_id')->nullable()->index();
            $table->unsignedBigInteger('student_id')->nullable()->index();
            $table->unsignedBigInteger('teaching_schedule_id')->nullable()->index();
            $table->string('queue_number', 24)->index();
            $table->string('visitor_name', 160)->nullable();
            $table->string('visitor_phone', 40)->nullable();
            $table->string('service_purpose', 160)->nullable();
            $table->string('source', 24)->default('desk'); // desk | kiosk | reservation
            $table->string('status', 24)->default('waiting')->index(); // waiting | called | in_service | done | skipped
            $table->timestamp('called_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->string('reservation_code', 32)->unique();
            $table->foreignId('queue_channel_id')->nullable()->constrained('queue_channels')->nullOnDelete();
            $table->unsignedBigInteger('unit_id')->nullable()->index();
            $table->unsignedBigInteger('student_id')->nullable()->index();
            $table->string('visitor_name', 160);
            $table->string('visitor_phone', 40)->nullable();
            $table->string('nisn', 24)->nullable();
            $table->date('birth_date')->nullable();
            $table->date('reserved_date')->index();
            $table->string('slot_time', 24)->default('09:00');
            $table->string('status', 24)->default('booked')->index(); // booked | checked_in | cancelled
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
        Schema::dropIfExists('queues');
        Schema::dropIfExists('queue_channels');
    }
};
