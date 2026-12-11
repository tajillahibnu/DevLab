<?php

namespace Database\Seeders\Inventory;

use Illuminate\Database\Seeder;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\ItemBatch;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $pct = Item::updateOrCreate(
            ['sku' => 'OBT-PCT-500'],
            [
                'name' => 'Paracetamol 500mg',
                'category' => 'medicine',
                'drug_class' => 'bebas',
                'dosage_form' => 'tablet',
                'strength' => '500 mg',
                'requires_prescription' => false,
                'unit_label' => 'tablet',
                'stock_qty' => 250,
                'min_stock' => 30,
                'sell_price_idr' => 1500,
            ]
        );

        $amx = Item::updateOrCreate(
            ['sku' => 'OBT-AMX-500'],
            [
                'name' => 'Amoxicillin 500mg',
                'category' => 'medicine',
                'drug_class' => 'keras',
                'dosage_form' => 'kapsul',
                'strength' => '500 mg',
                'requires_prescription' => true,
                'unit_label' => 'kapsul',
                'stock_qty' => 120,
                'min_stock' => 20,
                'sell_price_idr' => 3500,
            ]
        );

        ItemBatch::firstOrCreate(
            ['item_id' => $pct->id, 'batch_no' => 'BATCH-PCT-26A'],
            [
                'expired_at' => now()->addMonths(10)->toDateString(),
                'qty_received' => 250,
                'qty_remaining' => 250,
                'buy_price_idr' => 800,
            ]
        );

        ItemBatch::firstOrCreate(
            ['item_id' => $amx->id, 'batch_no' => 'BATCH-AMX-26A'],
            [
                'expired_at' => now()->addMonths(8)->toDateString(),
                'qty_received' => 120,
                'qty_remaining' => 120,
                'buy_price_idr' => 2100,
            ]
        );
    }
}
