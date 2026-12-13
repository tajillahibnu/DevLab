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
            $table->string('name', 160);
            $table->string('category', 32)->default('sarpras'); // sarpras | buku_perpus | alat_lab | seragam
            $table->string('unit_label', 24)->default('unit');
            $table->string('location_label', 80)->nullable();
            $table->integer('stock_qty')->default(0);
            $table->integer('min_stock')->default(5);
            $table->unsignedBigInteger('unit_cost_idr')->default(0);
            $table->unsignedBigInteger('sell_price_idr')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('item_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->string('batch_number', 64);
            $table->string('condition_status', 24)->default('baik'); // baik | rusak_ringan | rusak_berat
            $table->date('acquired_at')->nullable();
            $table->date('warranty_until')->nullable();
            $table->integer('qty_received')->default(0);
            $table->integer('qty_remaining')->default(0);
            $table->unsignedBigInteger('unit_cost_idr')->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignId('item_batch_id')->nullable()->constrained('item_batches')->nullOnDelete();
            $table->string('movement_type', 24); // in | out_pinjam | return_kembali | adjustment
            $table->integer('qty_delta');
            $table->integer('balance_after');
            $table->string('reference_type', 64)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('borrower_name', 120)->nullable();
            $table->string('note', 255)->nullable();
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
