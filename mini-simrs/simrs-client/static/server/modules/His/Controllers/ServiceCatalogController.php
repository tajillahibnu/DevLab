<?php

namespace Modules\His\Controllers;

use App\Http\Controllers\Controller;

use Modules\His\Models\Encounter;
use Modules\His\Models\EncounterService;
use Modules\His\Models\ServiceCatalog;
use Modules\His\Services\ClinicalAuditService;
use Modules\His\Services\ClinicalWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ServiceCatalogController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'services' => ServiceCatalog::with(['unit', 'queueChannel'])->orderBy('category')->orderBy('name')->get(),
            'orders' => EncounterService::with(['encounter.patient', 'service', 'performer', 'supportingQueue'])
                ->orderByDesc('id')
                ->limit(100)
                ->get(),
        ]);
    }

    public function store(Request $request, ClinicalAuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'unique:service_catalog,code'],
            'name' => ['required', 'string', 'max:160'],
            'category' => ['required', Rule::in(['consultation', 'procedure', 'laboratory', 'radiology', 'nursing'])],
            'unit_id' => ['nullable', 'exists:units,id'],
            'queue_channel_id' => ['nullable', 'exists:queue_channels,id'],
            'facility_fee_idr' => ['required', 'integer', 'min:0'],
            'doctor_fee_idr' => ['required', 'integer', 'min:0'],
        ]);

        $total = (int) $data['facility_fee_idr'] + (int) $data['doctor_fee_idr'];

        $service = ServiceCatalog::create([
            ...$data,
            'code' => strtoupper($data['code']),
            'total_price_idr' => $total,
        ])->load(['unit', 'queueChannel']);

        $audit->record($request->user(), 'service_catalog.created', 'ServiceCatalog', $service->id, "Menambahkan layanan {$service->name}", null, $request);

        return response()->json(['service' => $service], 201);
    }

    public function update(Request $request, ServiceCatalog $service): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'facility_fee_idr' => ['sometimes', 'integer', 'min:0'],
            'doctor_fee_idr' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $fac = $data['facility_fee_idr'] ?? $service->facility_fee_idr;
        $doc = $data['doctor_fee_idr'] ?? $service->doctor_fee_idr;
        $data['total_price_idr'] = (int) $fac + (int) $doc;

        $service->update($data);

        return response()->json(['service' => $service->fresh(['unit', 'queueChannel'])]);
    }

    public function orderForEncounter(
        Request $request,
        Encounter $encounter,
        ClinicalWorkflowService $workflow,
        ClinicalAuditService $audit,
    ): JsonResponse {
        $data = $request->validate([
            'service_id' => ['required', 'exists:service_catalog,id'],
            'qty' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'performed_by' => ['nullable', 'exists:staff_profiles,id'],
            'result_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $service = ServiceCatalog::with(['unit', 'queueChannel'])->findOrFail($data['service_id']);
        $qty = (int) ($data['qty'] ?? 1);

        $order = DB::transaction(function () use ($encounter, $service, $qty, $data, $request, $workflow): EncounterService {
            $supportingQueueId = null;
            if (in_array($service->category, ['laboratory', 'radiology'], true) && $service->unit) {
                $q = $workflow->takeQueue(
                    $service->unit,
                    $encounter->patient_id,
                    $service->queueChannel,
                    null,
                    'referral',
                );
                $supportingQueueId = $q->id;
            }

            return EncounterService::create([
                'encounter_id' => $encounter->id,
                'service_id' => $service->id,
                'performed_by' => $data['performed_by'] ?? $encounter->doctor_id,
                'qty' => $qty,
                'unit_price_idr' => $service->total_price_idr,
                'line_total_idr' => $service->total_price_idr * $qty,
                'status' => in_array($service->category, ['laboratory', 'radiology'], true) ? 'ordered' : 'completed',
                'result_notes' => $data['result_notes'] ?? null,
                'supporting_queue_id' => $supportingQueueId,
                'ordered_by' => $request->user()->id,
                'completed_at' => in_array($service->category, ['laboratory', 'radiology'], true) ? null : now(),
            ]);
        })->load(['service', 'performer', 'supportingQueue']);

        $audit->record($request->user(), 'encounter_service.ordered', 'Encounter', $encounter->id, "Order layanan {$service->name} (×{$qty})", null, $request);

        return response()->json(['order' => $order], 201);
    }

    public function completeOrder(Request $request, EncounterService $encounterService): JsonResponse
    {
        $data = $request->validate([
            'result_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $encounterService->update([
            'status' => 'completed',
            'result_notes' => $data['result_notes'] ?? $encounterService->result_notes,
            'completed_at' => now(),
        ]);

        if ($encounterService->supportingQueue) {
            $encounterService->supportingQueue->update(['status' => 'done']);
        }

        return response()->json(['order' => $encounterService->fresh(['encounter.patient', 'service', 'supportingQueue'])]);
    }
}
