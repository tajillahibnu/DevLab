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
            $table->string('facility_name')->default('Klinik / RS Lokal');
            $table->text('facility_address')->nullable();
            $table->string('facility_phone', 40)->nullable();
            $table->string('facility_timezone', 12)->default('WIB');
            $table->string('receipt_footer')->nullable();
            $table->boolean('require_initial_assessment_before_soap')->default(false);
            $table->string('stock_allocation_strategy', 16)->default('fefo'); // fefo | fifo
            $table->boolean('require_pharmacy_verification')->default(true);
            $table->unsignedInteger('default_embalase_fee_idr')->default(2000);
            $table->unsignedInteger('default_racikan_fee_idr')->default(5000);
            $table->boolean('allow_partial_payment')->default(true);
            $table->string('installation_uid', 80)->unique();
            $table->string('connectivity_mode', 16)->default('offline'); // offline | online
            $table->string('monitoring_base_url')->nullable();
            $table->text('api_token_encrypted')->nullable();
            $table->text('public_key_pem')->nullable();
            $table->string('signing_kid', 48)->nullable();
            $table->string('license_status', 24)->default('unactivated'); // unactivated | active | expired | revoked
            $table->string('active_plan_type', 16)->nullable(); // monthly | balance
            $table->unsignedInteger('local_balance')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->unsignedInteger('last_applied_sequence_no')->default(0);
            $table->unsignedBigInteger('last_monotonic_ts')->default(0);
            $table->text('last_signed_payload')->nullable();
            $table->timestamps();
        });

        Schema::create('local_usage_ledgers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('encounter_id')->nullable()->unique();
            $table->string('event_type', 32); // grant | deduct_encounter | reset
            $table->integer('delta');
            $table->unsignedInteger('balance_before');
            $table->unsignedInteger('balance_after');
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('sync_outbox', function (Blueprint $table) {
            $table->id();
            $table->string('event_type', 48);
            $table->string('idempotency_key', 96)->unique();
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
