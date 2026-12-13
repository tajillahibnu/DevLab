<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('npsn', 20)->nullable()->unique();
            $table->string('name');
            $table->string('school_level', 24)->default('sma'); // sd | smp | sma | smk | yayasan
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->text('address')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('installations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('name');
            $table->string('installation_uid', 80)->unique();
            $table->string('connectivity_mode', 16)->default('offline')->index(); // offline | online
            $table->string('license_status', 24)->default('pending')->index(); // pending | active | expired | revoked
            $table->string('active_plan_type', 16)->nullable(); // balance | monthly
            $table->unsignedInteger('current_balance')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->unsignedInteger('last_sequence_no')->default(0);
            $table->timestamp('last_seen_at')->nullable();
            $table->string('api_token_hash', 64)->nullable()->unique();
            $table->text('hardware_notes')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('role')->constrained('organizations')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organization_id');
        });

        Schema::dropIfExists('installations');
        Schema::dropIfExists('organizations');
    }
};
