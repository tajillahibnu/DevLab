<?php

namespace Modules\Pharmacy\Controllers;

use App\Http\Controllers\Controller;

use Modules\His\Models\Encounter;
use Modules\Inventory\Models\Item;
use Modules\Pharmacy\Models\Prescription;
use Modules\Pharmacy\Models\PrescriptionCompoundIngredient;
use Modules\Pharmacy\Models\PrescriptionItem;
use Modules\His\Services\ClinicalAuditService;
use Modules\His\Services\ClinicalWorkflowService;
use Modules\License\Services\LicenseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PharmacyController extends Controller
{
    public function index(LicenseService $license): JsonResponse
    {
        $prescriptions = Prescription::with([
            'encounter.patient',
            'encounter.unit',
            'encounter.initialAssessment',
            'verifier',
            'items.item',
            'items.ingredients.item',
        ])
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return response()->json([
            'prescriptions' => $prescriptions,
            'policy' => $license->currentSetting()->only([
                'stock_allocation_strategy',
                'require_pharmacy_verification',
                'default_embalase_fee_idr',
                'default_racikan_fee_idr',
            ]),
        ]);
    }

    public function store(Request $request, LicenseService $license): JsonResponse
    {
        $data = $request->validate([
            'encounter_id' => ['required', 'exists:encounters,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.is_compound' => ['sometimes', 'boolean'],
            'items.*.item_id' => ['nullable', 'exists:items,id'],
            'items.*.compound_name' => ['nullable', 'string', 'max:120'],
            'items.*.compound_unit' => ['nullable', 'string', 'max:32'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'items.*.dosage_instruction' => ['required', 'string', 'max:255'],
            'items.*.ingredients' => ['nullable', 'array'],
            'items.*.ingredients.*.item_id' => ['required_with:items.*.ingredients', 'exists:items,id'],
            'items.*.ingredients.*.qty' => ['required_with:items.*.ingredients', 'integer', 'min:1'],
        ]);

        $encounter = Encounter::findOrFail($data['encounter_id']);
        $setting = $license->currentSetting();

        $prescription = DB::transaction(function () use ($encounter, $data, $setting): Prescription {
            $rx = Prescription::create([
                'prescription_no' => 'RX-' . now()->format('Ymd') . '-' . Str::upper(Str::random(5)),
                'encounter_id' => $encounter->id,
                'doctor_id' => $encounter->doctor_id,
                'status' => 'draft',
                'embalase_fee_idr' => (int) $setting->default_embalase_fee_idr,
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($data['items'] as $line) {
                $isCompound = (bool) ($line['is_compound'] ?? false);

                if ($isCompound) {
                    $ingredients = $line['ingredients'] ?? [];
                    if (empty($ingredients) || blank($line['compound_name'] ?? null)) {
                        throw ValidationException::withMessages([
                            'items' => ['Obat racikan wajib memiliki nama racikan dan minimal 1 komponen bahan obat.'],
                        ]);
                    }

                    $rxItem = PrescriptionItem::create([
                        'prescription_id' => $rx->id,
                        'item_id' => null,
                        'is_compound' => true,
                        'compound_name' => $line['compound_name'],
                        'qty' => (int) $line['qty'],
                        'compound_unit' => $line['compound_unit'] ?? 'Bungkus',
                        'dosage_instruction' => $line['dosage_instruction'],
                        'unit_price_idr' => 0,
                        'compound_fee_idr' => (int) $setting->default_racikan_fee_idr,
                    ]);

                    $ingredientsTotal = 0;
                    foreach ($ingredients as $ing) {
                        $ingItem = Item::findOrFail($ing['item_id']);
                        PrescriptionCompoundIngredient::create([
                            'prescription_item_id' => $rxItem->id,
                            'item_id' => $ingItem->id,
                            'qty' => (int) $ing['qty'],
                            'unit_price_idr' => $ingItem->sell_price_idr,
                        ]);
                        $ingredientsTotal += ((int) $ing['qty']) * $ingItem->sell_price_idr;
                    }

                    $rxItem->update(['unit_price_idr' => $ingredientsTotal + $rxItem->compound_fee_idr]);
                } else {
                    if (empty($line['item_id'])) {
                        throw ValidationException::withMessages([
                            'items' => ['Item obat standar wajib memilih obat dari master inventaris.'],
                        ]);
                    }

                    $item = Item::findOrFail($line['item_id']);
                    PrescriptionItem::create([
                        'prescription_id' => $rx->id,
                        'item_id' => $item->id,
                        'is_compound' => false,
                        'qty' => (int) $line['qty'],
                        'dosage_instruction' => $line['dosage_instruction'],
                        'unit_price_idr' => $item->sell_price_idr,
                        'compound_fee_idr' => 0,
                    ]);
                }
            }

            return $rx;
        })->load(['encounter.patient', 'encounter.initialAssessment', 'items.item', 'items.ingredients.item']);

        return response()->json(['prescription' => $prescription], 201);
    }

    public function verify(Request $request, Prescription $prescription, ClinicalAuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'benar_pasien' => ['required', 'accepted'],
            'benar_obat' => ['required', 'accepted'],
            'benar_dosis' => ['required', 'accepted'],
            'benar_rute' => ['required', 'accepted'],
            'benar_waktu' => ['required', 'accepted'],
            'bebas_alergi_interaksi' => ['required', 'accepted'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        if ($prescription->status !== 'draft') {
            throw ValidationException::withMessages(['status' => ['Hanya resep berstatus draft yang dapat ditelaah.']]);
        }

        $prescription->update([
            'verification_checklist' => [
                'benar_pasien' => true,
                'benar_obat' => true,
                'benar_dosis' => true,
                'benar_rute' => true,
                'benar_waktu' => true,
                'bebas_alergi_interaksi' => true,
            ],
            'verified_by' => $request->user()->id,
            'verified_at' => now(),
            'notes' => $data['notes'] ?? $prescription->notes,
        ]);

        $audit->record($request->user(), 'pharmacy.verified', 'Prescription', $prescription->id, "Telaah resep {$prescription->prescription_no} (7 Benar)", null, $request);

        return response()->json([
            'prescription' => $prescription->fresh(['encounter.patient', 'encounter.initialAssessment', 'verifier', 'items.item', 'items.ingredients.item']),
        ]);
    }

    public function dispense(Request $request, Prescription $prescription, ClinicalWorkflowService $workflow): JsonResponse
    {
        $dispensed = $workflow->dispensePrescription($prescription, $request->user(), $request);

        return response()->json(['prescription' => $dispensed]);
    }
}
