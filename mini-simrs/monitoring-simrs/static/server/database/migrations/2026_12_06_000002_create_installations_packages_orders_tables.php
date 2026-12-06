<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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

        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name');
            $table->string('billing_mode', 16)->index(); // balance | monthly
            $table->unsignedInteger('quota_amount')->nullable();
            $table->unsignedInteger('duration_days')->nullable();
            $table->unsignedBigInteger('price_idr');
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 40)->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('installation_id')->constrained('installations')->cascadeOnDelete();
            $table->foreignId('package_id')->constrained('packages')->restrictOnDelete();
            $table->unsignedBigInteger('amount_idr');
            $table->string('payment_status', 24)->default('pending')->index(); // pending | verified | rejected
            $table->string('payment_reference')->nullable();
            $table->text('payment_notes')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
        Schema::dropIfExists('packages');
        Schema::dropIfExists('installations');
    }
};
