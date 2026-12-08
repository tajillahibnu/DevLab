<?php

namespace Modules\Inventory\Controllers;

use App\Http\Controllers\Controller;

use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\StockMovement;
use Modules\His\Services\ClinicalWorkflowService;
use Modules\License\Services\LicenseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InventoryController extends Controller
{
    public function index(LicenseService $license): JsonResponse
    {
        $setting = $license->currentSetting();

        return response()->json([
            'items' => Item::with('batches')->orderBy('name')->get(),
            'movements' => StockMovement::with('item')->orderByDesc('id')->limit(60)->get(),
            'policy' => $setting->only([
                'stock_allocation_strategy',
                'require_pharmacy_verification',
                'default_embalase_fee_idr',
                'default_racikan_fee_idr',
                'allow_partial_payment',
            ]),
        ]);
    }

    public function updatePolicy(Request $request, LicenseService $license): JsonResponse
    {
        $data = $request->validate([
            'stock_allocation_strategy' => ['sometimes', Rule::in(['fefo', 'fifo'])],
            'require_pharmacy_verification' => ['sometimes', 'boolean'],
            'default_embalase_fee_idr' => ['sometimes', 'integer', 'min:0'],
            'default_racikan_fee_idr' => ['sometimes', 'integer', 'min:0'],
            'allow_partial_payment' => ['sometimes', 'boolean'],
        ]);

        $setting = $license->currentSetting();
        $setting->update($data);

        return response()->json([
            'policy' => $setting->fresh()->only([
                'stock_allocation_strategy',
                'require_pharmacy_verification',
                'default_embalase_fee_idr',
                'default_racikan_fee_idr',
                'allow_partial_payment',
            ]),
        ]);
    }

    public function store(Request $request, ClinicalWorkflowService $workflow): JsonResponse
    {
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:40', 'unique:items,sku'],
            'name' => ['required', 'string', 'max:160'],
            'category' => ['required', Rule::in(['medicine', 'consumable', 'equipment'])],
            'drug_class' => ['sometimes', Rule::in(['bebas', 'bebas_terbatas', 'keras', 'psikotropika', 'narkotika', 'alkes'])],
            'dosage_form' => ['nullable', 'string', 'max:32'],
            'strength' => ['nullable', 'string', 'max:40'],
            'kfa_code' => ['nullable', 'string', 'max:40'],
            'requires_prescription' => ['sometimes', 'boolean'],
            'unit_label' => ['required', 'string', 'max:24'],
            'stock_qty' => ['required', 'integer', 'min:0'],
            'min_stock' => ['required', 'integer', 'min:0'],
            'sell_price_idr' => ['required', 'integer', 'min:0'],
            'initial_batch_no' => ['nullable', 'string', 'max:64'],
            'initial_expired_at' => ['nullable', 'date'],
            'initial_buy_price_idr' => ['nullable', 'integer', 'min:0'],
        ]);

        $drugClass = $data['drug_class'] ?? ($data['category'] === 'medicine' ? 'bebas' : 'alkes');
        $requiresRx = $data['requires_prescription'] ?? in_array($drugClass, ['keras', 'psikotropika', 'narkotika'], true);

        $hasInitialBatch = ! empty($data['initial_batch_no']) && ! empty($data['initial_expired_at']) && (int) $data['stock_qty'] > 0;

        $item = Item::create([
            'sku' => strtoupper($data['sku']),
            'name' => $data['name'],
            'category' => $data['category'],
            'drug_class' => $drugClass,
            'dosage_form' => $data['dosage_form'] ?? null,
            'strength' => $data['strength'] ?? null,
            'kfa_code' => $data['kfa_code'] ?? null,
            'requires_prescription' => $requiresRx,
            'unit_label' => $data['unit_label'],
            'stock_qty' => $hasInitialBatch ? 0 : (int) $data['stock_qty'],
            'min_stock' => (int) $data['min_stock'],
            'sell_price_idr' => (int) $data['sell_price_idr'],
        ]);

        if ($hasInitialBatch) {
            $workflow->receiveBatch(
                $item,
                $data['initial_batch_no'],
                $data['initial_expired_at'],
                (int) $data['stock_qty'],
                (int) ($data['initial_buy_price_idr'] ?? 0),
                $request->user(),
                $request,
            );
        }

        return response()->json(['item' => $item->fresh('batches')], 201);
    }

    public function receiveBatch(Request $request, Item $item, ClinicalWorkflowService $workflow): JsonResponse
    {
        $data = $request->validate([
            'batch_no' => ['required', 'string', 'max:64'],
            'expired_at' => ['required', 'date'],
            'qty' => ['required', 'integer', 'min:1'],
            'buy_price_idr' => ['sometimes', 'integer', 'min:0'],
        ]);

        $batch = $workflow->receiveBatch(
            $item,
            $data['batch_no'],
            $data['expired_at'],
            (int) $data['qty'],
            (int) ($data['buy_price_idr'] ?? 0),
            $request->user(),
            $request,
        );

        return response()->json([
            'batch' => $batch,
            'item' => $item->fresh('batches'),
        ], 201);
    }

    public function adjust(Request $request, Item $item, ClinicalWorkflowService $workflow): JsonResponse
    {
        $data = $request->validate([
            'qty_delta' => ['required', 'integer', 'not_in:0'],
            'note' => ['required', 'string', 'max:255'],
        ]);

        $updated = $workflow->adjustStock($item, (int) $data['qty_delta'], $data['note'], $request->user(), $request);

        return response()->json(['item' => $updated]);
    }
}
