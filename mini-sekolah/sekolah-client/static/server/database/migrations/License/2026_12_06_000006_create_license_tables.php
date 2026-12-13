<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installation_settings', function (Blueprint $table) {
            $table->id();
            $table->string('school_name', 160)->default('Sekolah Lokal');
            $table->string('npsn', 20)->nullable();
            $table->string('installation_uid', 80)->unique();
            $table->string('connectivity_mode', 16)->default('offline'); // offline | online
            $table->string('monitoring_base_url', 255)->nullable();
            $table->text('api_token_encrypted')->nullable();
            $table->text('public_key_pem')->nullable();
            $table->string('signing_kid', 48)->nullable();
            $table->string('license_status', 24)->default('unactivated'); // unactivated | active | expired | revoked
            $table->string('active_plan_type', 16)->nullable(); // balance | monthly
            $table->unsignedInteger('local_balance')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->unsignedInteger('last_applied_sequence_no')->default(0);
            $table->unsignedBigInteger('last_monotonic_ts')->default(0);
            $table->text('last_signed_payload')->nullable();
            $table->boolean('allow_partial_payment')->default(true);
            $table->boolean('require_counseling_clearance_for_rapor')->default(false);
            $table->timestamps();
        });

        Schema::create('local_usage_ledgers', function (Blueprint $table) {
            $table->id();
            $table->string('reference_code', 64)->nullable()->index();
            $table->string('event_type', 32); // grant | deduct | reset
            $table->integer('delta');
            $table->unsignedInteger('balance_before');
            $table->unsignedInteger('balance_after');
            $table->string('note', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('sync_outbox', function (Blueprint $table) {
            $table->id();
            $table->string('event_type', 48);
            $table->string('reference_code', 64)->index();
            $table->json('payload');
            $table->string('status', 24)->default('pending')->index(); // pending | synced | failed
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_outbox');
        Schema::dropIfExists('local_usage_ledgers');
        Schema::dropIfExists('installation_settings');
    }
};
