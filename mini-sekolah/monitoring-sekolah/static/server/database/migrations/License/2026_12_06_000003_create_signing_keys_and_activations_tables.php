<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signing_keys', function (Blueprint $table) {
            $table->id();
            $table->string('kid', 48)->unique();
            $table->string('algorithm', 16)->default('ES256');
            $table->text('public_key_pem');
            $table->text('private_key_encrypted');
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('activations', function (Blueprint $table) {
            $table->id();
            $table->string('activation_code', 48)->unique();
            $table->unsignedBigInteger('order_id')->index();
            $table->unsignedBigInteger('installation_id')->index();
            $table->unsignedBigInteger('package_id')->index();
            $table->foreignId('signing_key_id')->constrained('signing_keys')->restrictOnDelete();
            $table->unsignedInteger('sequence_no');
            $table->string('channel', 24); // offline_secret | online_link
            $table->text('request_code_raw')->nullable();
            $table->string('request_nonce', 96)->nullable();
            $table->unsignedInteger('reported_remaining_balance')->nullable();
            $table->text('signed_payload');
            $table->string('claim_token_hash', 64)->nullable()->unique();
            $table->text('claim_token_encrypted')->nullable();
            $table->string('status', 24)->default('issued')->index(); // issued | claimed | revoked | expired
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoke_reason')->nullable();
            $table->timestamp('valid_from');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->unique(['installation_id', 'sequence_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activations');
        Schema::dropIfExists('signing_keys');
    }
};
