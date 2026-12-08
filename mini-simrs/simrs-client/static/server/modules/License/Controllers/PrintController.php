<?php

namespace Modules\License\Controllers;

use App\Http\Controllers\Controller;

use Modules\His\Models\Encounter;
use Modules\Billing\Models\Invoice;
use Modules\Pharmacy\Models\Prescription;
use Modules\Queue\Models\Queue;
use Modules\His\Services\ClinicalAuditService;
use Modules\License\Services\LicenseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PrintController extends Controller
{
    public function eligibility(LicenseService $license): JsonResponse
    {
        return response()->json($license->checkPrintEligibility());
    }

    public function printDocument(Request $request, LicenseService $license, ClinicalAuditService $audit): JsonResponse
    {
        $eligibility = $license->checkPrintEligibility();
        if (! $eligibility['allowed']) {
            return response()->json([
                'message' => $eligibility['reason'] ?? 'Sistem cetak terkunci.',
                'print_eligibility' => $eligibility,
            ], 402);
        }

        $data = $request->validate([
            'document_type' => ['required', Rule::in(['queue_ticket', 'soap_resume', 'pharmacy_label', 'billing_receipt'])],
            'reference_id' => ['required', 'integer'],
        ]);

        $setting = $license->currentSetting();
        $facility = [
            'name' => $setting->facility_name,
            'address' => $setting->facility_address,
            'phone' => $setting->facility_phone,
            'timezone' => $setting->facility_timezone ?: 'WIB',
            'footer' => $setting->receipt_footer ?: 'Terima kasih atas kepercayaan Anda.',
        ];

        $document = match ($data['document_type']) {
            'queue_ticket' => $this->buildQueueTicket((int) $data['reference_id'], $facility),
            'soap_resume' => $this->buildSoapResume((int) $data['reference_id'], $facility),
            'pharmacy_label' => $this->buildPharmacyLabel((int) $data['reference_id'], $facility),
            'billing_receipt' => $this->buildBillingReceipt((int) $data['reference_id'], $facility),
        };

        $audit->record(
            $request->user(),
            "print.{$data['document_type']}",
            $data['document_type'],
            (int) $data['reference_id'],
            "Mencetak dokumen {$data['document_type']} #{$data['reference_id']}",
            null,
            $request,
        );

        return response()->json([
            'document_type' => $data['document_type'],
            'facility' => $facility,
            'document' => $document,
            'printed_at' => now()->toIso8601String(),
            'print_eligibility' => $eligibility,
        ]);
    }

    /**
     * @param  array<string, mixed>  $facility
     * @return array<string, mixed>
     */
    private function buildQueueTicket(int $id, array $facility): array
    {
        $queue = Queue::with(['unit', 'patient'])->findOrFail($id);

        return [
            'title' => 'KARTU ANTREAN PASIEN',
            'facility' => $facility,
            'queue_number' => $queue->queue_number,
            'qr_value' => "antrian_tiket:{$queue->id}",
            'unit_name' => $queue->unit->name,
            'floor_label' => $queue->unit->floor_label,
            'patient_name' => $queue->patient?->name,
            'mrn' => $queue->patient?->mrn,
            'date' => $queue->queue_date->toDateString(),
            'taken_at' => $queue->created_at?->format('H.i') . ' ' . $facility['timezone'],
        ];
    }

    /**
     * @param  array<string, mixed>  $facility
     * @return array<string, mixed>
     */
    private function buildSoapResume(int $id, array $facility): array
    {
        $encounter = Encounter::with(['patient', 'unit', 'doctor', 'soapNote'])->findOrFail($id);

        return [
            'title' => 'RESUME MEDIS RAWAT JALAN',
            'facility' => $facility,
            'encounter_no' => $encounter->encounter_no,
            'registered_at' => $encounter->registered_at?->toIso8601String(),
            'patient' => $encounter->patient->only(['mrn', 'name', 'gender', 'birth_date']),
            'unit' => $encounter->unit->name,
            'doctor' => $encounter->doctor?->name,
            'doctor_sip' => $encounter->doctor?->sip_number,
            'soap' => $encounter->soapNote?->only(['subjective', 'objective', 'assessment', 'plan', 'vitals', 'finalized_at']),
        ];
    }

    /**
     * @param  array<string, mixed>  $facility
     * @return array<string, mixed>
     */
    private function buildPharmacyLabel(int $id, array $facility): array
    {
        $rx = Prescription::with(['items.item', 'items.ingredients.item', 'encounter.patient', 'encounter.unit'])->findOrFail($id);

        return [
            'title' => 'ETIKET OBAT FARMASI',
            'facility' => $facility,
            'prescription_no' => $rx->prescription_no,
            'patient_name' => $rx->encounter->patient->name,
            'mrn' => $rx->encounter->patient->mrn,
            'unit_name' => $rx->encounter->unit->name,
            'items' => $rx->items->map(function ($line) {
                if ($line->is_compound) {
                    $composition = $line->ingredients
                        ->map(fn ($ing) => "{$ing->item?->name} ({$ing->qty})")
                        ->implode(' + ');

                    return [
                        'id' => $line->id,
                        'is_compound' => true,
                        'name' => $line->compound_name,
                        'composition' => $composition,
                        'drug_class' => 'racikan',
                        'qty' => $line->qty,
                        'unit' => $line->compound_unit ?: 'Bungkus',
                        'instruction' => $line->dosage_instruction,
                    ];
                }

                return [
                    'id' => $line->id,
                    'is_compound' => false,
                    'name' => $line->item?->name,
                    'composition' => null,
                    'drug_class' => $line->item?->drug_class,
                    'qty' => $line->qty,
                    'unit' => $line->item?->unit_label,
                    'instruction' => $line->dosage_instruction,
                ];
            }),
        ];
    }

    /**
     * @param  array<string, mixed>  $facility
     * @return array<string, mixed>
     */
    private function buildBillingReceipt(int $id, array $facility): array
    {
        $invoice = Invoice::with(['items', 'patient', 'insurer', 'encounter.unit', 'encounter.doctor'])->findOrFail($id);

        return [
            'title' => 'RINCIAN TAGIHAN & KWITANSI',
            'facility' => $facility,
            'invoice_no' => $invoice->invoice_no,
            'encounter_no' => $invoice->encounter->encounter_no,
            'status' => $invoice->status,
            'payment_method' => $invoice->payment_method,
            'insurer_name' => $invoice->insurer?->name,
            'insurance_claim_type' => $invoice->insurance_claim_type,
            'insurance_policy_no' => $invoice->insurance_policy_no,
            'insurance_claim_status' => $invoice->insurance_claim_status,
            'patient' => $invoice->patient->only(['mrn', 'name']),
            'unit' => $invoice->encounter->unit->name,
            'doctor' => $invoice->encounter->doctor?->name,
            'items' => $invoice->items->toArray(),
            'subtotal_idr' => $invoice->subtotal_idr,
            'discount_idr' => $invoice->discount_idr,
            'total_idr' => $invoice->total_idr,
            'insurer_covered_idr' => $invoice->insurer_covered_idr,
            'patient_payable_idr' => $invoice->patient_payable_idr,
            'paid_idr' => $invoice->paid_idr,
            'remaining_patient_idr' => max(0, $invoice->patient_payable_idr - $invoice->paid_idr),
            'paid_at' => $invoice->paid_at?->toIso8601String(),
        ];
    }
}
