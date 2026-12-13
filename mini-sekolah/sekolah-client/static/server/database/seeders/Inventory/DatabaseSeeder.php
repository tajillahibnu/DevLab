<?php

namespace Database\Seeders\Inventory;

use Illuminate\Database\Seeder;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\ItemBatch;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $buku = Item::updateOrCreate(
            ['sku' => 'BK-MTK-X'],
            ['name' => 'Buku Paket Matematika Kelas X Kurikulum Merdeka', 'category' => 'buku_perpus', 'unit_label' => 'eks', 'location_label' => 'Rak Perpus A-01', 'stock_qty' => 80, 'min_stock' => 15, 'unit_cost_idr' => 65000]
        );
        ItemBatch::updateOrCreate(
            ['item_id' => $buku->id, 'batch_number' => 'BOS-2026-01'],
            ['condition_status' => 'baik', 'acquired_at' => '2026-07-10', 'qty_received' => 80, 'qty_remaining' => 80, 'unit_cost_idr' => 65000]
        );

        $proyektor = Item::updateOrCreate(
            ['sku' => 'SRP-PROJ-01'],
            ['name' => 'Proyektor LCD Ruang Kelas', 'category' => 'sarpras', 'unit_label' => 'unit', 'location_label' => 'Gudang Sarpras', 'stock_qty' => 12, 'min_stock' => 3, 'unit_cost_idr' => 4500000]
        );
        ItemBatch::updateOrCreate(
            ['item_id' => $proyektor->id, 'batch_number' => 'INV-SARPRAS-2026'],
            ['condition_status' => 'baik', 'acquired_at' => '2026-06-01', 'qty_received' => 12, 'qty_remaining' => 12, 'unit_cost_idr' => 4500000]
        );
    }
}
