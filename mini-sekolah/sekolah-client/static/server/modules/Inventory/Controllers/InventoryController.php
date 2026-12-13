<?php

namespace Modules\Inventory\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\ItemBatch;
use Modules\Inventory\Models\StockMovement;

class InventoryController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'items' => Item::with('batches')->orderBy('category')->orderBy('name')->get(),
            'movements' => StockMovement::with(['item', 'batch', 'actor'])
                ->orderByDesc('id')
                ->limit(100)
                ->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:40', 'unique:items,sku'],
            'name' => ['required', 'string', 'max:160'],
            'category' => ['required', Rule::in(['sarpras', 'buku_perpus', 'alat_lab', 'seragam'])],
            'unit_label' => ['required', 'string', 'max:24'],
            'location_label' => ['nullable', 'string', 'max:80'],
            'min_stock' => ['sometimes', 'integer', 'min:0'],
            'unit_cost_idr' => ['sometimes', 'integer', 'min:0'],
            'sell_price_idr' => ['sometimes', 'integer', 'min:0'],
        ]);

        return response()->json(['item' => Item::create($data)], 201);
    }

    public function receiveBatch(Request $request, Item $item): JsonResponse
    {
        $data = $request->validate([
            'batch_number' => ['required', 'string', 'max:64'],
            'condition_status' => ['sometimes', Rule::in(['baik', 'rusak_ringan', 'rusak_berat'])],
            'acquired_at' => ['nullable', 'date'],
            'warranty_until' => ['nullable', 'date'],
            'qty' => ['required', 'integer', 'min:1'],
            'unit_cost_idr' => ['sometimes', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $batch = DB::transaction(function () use ($request, $item, $data): ItemBatch {
            $locked = Item::lockForUpdate()->findOrFail($item->id);
            $newStock = $locked->stock_qty + (int) $data['qty'];

            $batch = ItemBatch::create([
                'item_id' => $locked->id,
                'batch_number' => $data['batch_number'],
                'condition_status' => $data['condition_status'] ?? 'baik',
                'acquired_at' => $data['acquired_at'] ?? today()->format('Y-m-d'),
                'warranty_until' => $data['warranty_until'] ?? null,
                'qty_received' => $data['qty'],
                'qty_remaining' => $data['qty'],
                'unit_cost_idr' => $data['unit_cost_idr'] ?? $locked->unit_cost_idr,
                'notes' => $data['notes'] ?? null,
            ]);

            $locked->update([
                'stock_qty' => $newStock,
                'unit_cost_idr' => $data['unit_cost_idr'] ?? $locked->unit_cost_idr,
            ]);

            StockMovement::create([
                'item_id' => $locked->id,
                'item_batch_id' => $batch->id,
                'movement_type' => 'in',
                'qty_delta' => $data['qty'],
                'balance_after' => $newStock,
                'note' => "Pengadaan batch {$data['batch_number']}",
                'actor_id' => $request->user()?->id,
                'created_at' => now(),
            ]);

            return $batch;
        });

        return response()->json([
            'batch' => $batch,
            'item' => $item->fresh()->load('batches'),
        ], 201);
    }

    public function adjust(Request $request, Item $item): JsonResponse
    {
        $data = $request->validate([
            'movement_type' => ['required', Rule::in(['out_pinjam', 'return_kembali', 'adjustment'])],
            'qty' => ['required', 'integer'],
            'borrower_name' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $movement = DB::transaction(function () use ($request, $item, $data): StockMovement {
            $locked = Item::lockForUpdate()->findOrFail($item->id);

            $delta = match ($data['movement_type']) {
                'out_pinjam' => -abs((int) $data['qty']),
                'return_kembali' => abs((int) $data['qty']),
                default => (int) $data['qty'],
            };

            $after = $locked->stock_qty + $delta;
            if ($after < 0) {
                throw ValidationException::withMessages(['qty' => ['Stok sarpras/buku tidak mencukupi untuk peminjaman/pengurangan.']]);
            }

            $locked->update(['stock_qty' => $after]);

            return StockMovement::create([
                'item_id' => $locked->id,
                'movement_type' => $data['movement_type'],
                'qty_delta' => $delta,
                'balance_after' => $after,
                'borrower_name' => $data['borrower_name'] ?? null,
                'note' => $data['note'] ?? null,
                'actor_id' => $request->user()?->id,
                'created_at' => now(),
            ]);
        });

        return response()->json([
            'movement' => $movement,
            'item' => $item->fresh()->load('batches'),
        ], 201);
    }
}
