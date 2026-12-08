<?php

namespace Modules\Billing\Controllers;

use App\Http\Controllers\Controller;

use Modules\His\Models\Encounter;
use Modules\Billing\Models\Insurer;
use Modules\Billing\Models\Invoice;
use Modules\Billing\Models\InvoicePayment;
use Modules\His\Services\ClinicalAuditService;
use Modules\His\Services\ClinicalWorkflowService;
use Modules\License\Services\LicenseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BillingController extends Controller
{
    public function index(LicenseService $license): JsonResponse
    {
        $invoices = Invoice::with(['patient', 'insurer', 'encounter.unit', 'items', 'payments.cashier'])
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return response()->json([
            'invoices' => $invoices,
            'insurers' => Insurer::orderBy('name')->get(),
            'allow_partial_payment' => $license->currentSetting()->allow_partial_payment,
        ]);
    }

    public function storeInsurer(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'unique:insurers,code'],
            'name' => ['required', 'string', 'max:160'],
            'insurer_type' => ['required', Rule::in(['private_insurance', 'corporate', 'bpjs_non_bridging'])],
            'default_claim_type' => ['required', Rule::in(['direct_deduct', 'reimburse'])],
            'coverage_mode' => ['required', Rule::in(['full', 'percentage', 'fixed_cap'])],
            'coverage_value' => ['required', 'integer', 'min:0'],
        ]);

        $insurer = Insurer::create([
            ...$data,
            'code' => strtoupper($data['code']),
        ]);

        return response()->json(['insurer' => $insurer], 201);
    }

    public function generate(Request $request, ClinicalWorkflowService $workflow): JsonResponse
    {
        $data = $request->validate([
            'encounter_id' => ['required', 'exists:encounters,id'],
            'consultation_fee_idr' => ['nullable', 'integer', 'min:0'],
            'discount_idr' => ['nullable', 'integer', 'min:0'],
            'insurer_id' => ['nullable', 'exists:insurers,id'],
            'insurance_claim_type' => ['sometimes', Rule::in(['none', 'direct_deduct', 'reimburse'])],
            'insurance_policy_no' => ['nullable', 'string', 'max:64'],
        ]);

        $claimType = $data['insurance_claim_type'] ?? 'none';
        if ($claimType !== 'none' && empty($data['insurer_id'])) {
            throw ValidationException::withMessages(['insurer_id' => ['Wajib memilih asuransi/penjamin.']]);
        }

        $encounter = Encounter::with('unit')->findOrFail($data['encounter_id']);
        $invoice = $workflow->createOrUpdateInvoiceForEncounter(
            $encounter,
            (int) ($data['consultation_fee_idr'] ?? 0),
            (int) ($data['discount_idr'] ?? 0),
            ! empty($data['insurer_id']) ? (int) $data['insurer_id'] : null,
            $claimType,
            $data['insurance_policy_no'] ?? null,
        );

        return response()->json(['invoice' => $invoice], 201);
    }

    public function pay(Request $request, Invoice $invoice, LicenseService $license, ClinicalAuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'payment_method' => ['required', Rule::in(['cash', 'qris', 'transfer', 'debit'])],
            'paid_idr' => ['required', 'integer', 'min:1'],
            'reference_no' => ['nullable', 'string', 'max:80'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $allowPartial = $license->currentSetting()->allow_partial_payment;

        $updated = DB::transaction(function () use ($invoice, $data, $request, $allowPartial): Invoice {
            /** @var Invoice $locked */
            $locked = Invoice::lockForUpdate()->findOrFail($invoice->id);
            if ($locked->status === 'paid') {
                throw ValidationException::withMessages(['status' => ['Tagihan bagian pasien sudah lunas.']]);
            }

            $remaining = max(0, $locked->patient_payable_idr - $locked->paid_idr);
            $payAmount = (int) $data['paid_idr'];

            if (! $allowPartial && $payAmount < $remaining) {
                throw ValidationException::withMessages([
                    'paid_idr' => ["Kebijakan RS mewajibkan pelunasan penuh ({$remaining})."],
                ]);
            }

            $appliedAmount = min($payAmount, $remaining);
            if ($appliedAmount <= 0 && $remaining > 0) {
                throw ValidationException::withMessages(['paid_idr' => ['Nominal pembayaran harus lebih dari 0.']]);
            }

            InvoicePayment::create([
                'invoice_id' => $locked->id,
                'amount_idr' => $appliedAmount,
                'payment_method' => $data['payment_method'],
                'reference_no' => $data['reference_no'] ?? null,
                'note' => $data['note'] ?? null,
                'cashier_id' => $request->user()->id,
                'paid_at' => now(),
            ]);

            $newPaid = $locked->paid_idr + $appliedAmount;
            $isPaid = $newPaid >= $locked->patient_payable_idr;

            $locked->update([
                'paid_idr' => $newPaid,
                'payment_method' => $data['payment_method'],
                'status' => $isPaid ? 'paid' : 'partial',
                'paid_at' => $isPaid ? now() : null,
                'cashier_id' => $request->user()->id,
            ]);

            if ($isPaid) {
                Encounter::where('id', $locked->encounter_id)->update(['status' => 'billed']);
            }

            return $locked->fresh(['items', 'patient', 'insurer', 'payments.cashier', 'encounter.unit']);
        });

        $audit->record($request->user(), 'billing.payment_recorded', 'Invoice', $updated->id, "Pembayaran {$updated->invoice_no} ({$updated->status})", ['paid_idr' => $updated->paid_idr], $request);

        return response()->json(['invoice' => $updated]);
    }

    public function settleClaim(Request $request, Invoice $invoice, ClinicalAuditService $audit): JsonResponse
    {
        if ($invoice->insurance_claim_type === 'none') {
            throw ValidationException::withMessages(['status' => ['Tagihan ini bukan tagihan asuransi/penjamin.']]);
        }

        $invoice->update([
            'insurance_claim_status' => 'settled',
            'claim_settled_at' => now(),
        ]);

        $audit->record($request->user(), 'billing.claim_settled', 'Invoice', $invoice->id, "Pelunasan klaim asuransi {$invoice->invoice_no}", null, $request);

        return response()->json(['invoice' => $invoice->fresh(['items', 'patient', 'insurer', 'payments.cashier', 'encounter.unit'])]);
    }
}
