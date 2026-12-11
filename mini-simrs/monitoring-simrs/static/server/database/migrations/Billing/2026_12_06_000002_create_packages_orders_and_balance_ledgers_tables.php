<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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
            $table->unsignedBigInteger('organization_id')->index();
            $table->unsignedBigInteger('installation_id')->index();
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

        Schema::create('balance_ledgers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('installation_id')->index();
            $table->unsignedBigInteger('activation_id')->nullable()->index();
            $table->string('event_type', 32)->index(); // grant | deduct_encounter | reset_forfeited | manual_adjustment
            $table->integer('delta');
            $table->unsignedInteger('balance_before');
            $table->unsignedInteger('balance_after');
            $table->string('external_encounter_ref', 96)->nullable();
            $table->text('handling_note')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['installation_id', 'external_encounter_ref']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('balance_ledgers');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('packages');
    }
};
