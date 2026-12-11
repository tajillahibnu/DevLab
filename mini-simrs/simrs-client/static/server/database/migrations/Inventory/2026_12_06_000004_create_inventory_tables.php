<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 40)->unique();
            $table->string('name');
            $table->string('category', 24)->default('medicine')->index(); // medicine | consumable | equipment
            $table->string('drug_class', 24)->default('bebas'); // bebas | bebas_terbatas | keras | psikotropika | narkotika | alkes
            $table->string('dosage_form', 32)->nullable(); // tablet | kapsul | sirup | injeksi | salep | alat
            $table->string('strength', 40)->nullable();
            $table->string('kfa_code', 40)->nullable();
            $table->boolean('requires_prescription')->default(false);
            $table->string('unit_label', 24)->default('tablet');
            $table->integer('stock_qty')->default(0);
            $table->integer('min_stock')->default(10);
            $table->unsignedBigInteger('sell_price_idr')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('item_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->string('batch_no', 64);
            $table->date('expired_at')->index();
            $table->unsignedInteger('qty_received');
            $table->unsignedInteger('qty_remaining');
            $table->unsignedBigInteger('buy_price_idr')->default(0);
            $table->timestamp('received_at')->useCurrent();
            $table->timestamps();

            $table->unique(['item_id', 'batch_no']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignId('item_batch_id')->nullable()->constrained('item_batches')->nullOnDelete();
            $table->string('movement_type', 24); // in | out | adjustment
            $table->integer('qty_delta');
            $table->integer('stock_before');
            $table->integer('stock_after');
            $table->string('reference_type', 48)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('note')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('item_batches');
        Schema::dropIfExists('items');
    }
};
