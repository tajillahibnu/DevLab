<?php

namespace Modules\Billing\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\Student;
use Modules\Billing\Models\FundingSource;
use Modules\Billing\Models\Invoice;
use Modules\Billing\Models\InvoiceItem;
use Modules\Billing\Models\InvoicePayment;
use Modules\License\Services\LicenseService;

class BillingController extends Controller
{
    public function index(LicenseService $licenseService): JsonResponse
    {
        return response()->json([
            'funding_sources' => FundingSource::orderBy('name')->get(),
            'invoices' => Invoice::with(['student', 'fundingSource', 'items', 'payments'])
                ->orderByDesc('id')
                ->limit(150)
                ->get(),
            'print_eligibility' => $licenseService->evaluatePrintEligibility(),
        ]);
    }

    public function storeFundingSource(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:24', 'unique:funding_sources,code'],
            'name' => ['required', 'string', 'max:120'],
            'scheme' => ['required', Rule::in(['mandiri', 'bos', 'beasiswa_pip', 'yayasan'])],
            'discount_percent' => ['required', 'integer', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        return response()->json(['funding_source' => FundingSource::create($data)], 201);
    }

    public function generate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'exists:students,id'],
            'funding_source_id' => ['nullable', 'exists:funding_sources,id'],
            'billing_period' => ['required', 'string', 'max:32'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_type' => ['required', Rule::in(['spp', 'kegiatan', 'seragam', 'denda_perpus', 'layanan_surat'])],
            'items.*.description' => ['required', 'string', 'max:200'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'items.*.unit_price_idr' => ['required', 'integer', 'min:0'],
        ]);

        $invoice = DB::transaction(function () use ($request, $data): Invoice {
            $student = Student::findOrFail($data['student_id']);
            $source = ! empty($data['funding_source_id'])
                ? FundingSource::find($data['funding_source_id'])
                : ($student->funding_source_id ? FundingSource::find($student->funding_source_id) : null);

            $subtotal = 0;
            foreach ($data['items'] as $row) {
                $subtotal += ((int) $row['qty']) * ((int) $row['unit_price_idr']);
            }

            $discountPct = $source ? (int) $source->discount_percent : 0;
            $coveredByFund = (int) round($subtotal * ($discountPct / 100));
            $studentDue = max(0, $subtotal - $coveredByFund);

            $invoice = Invoice::create([
                'invoice_number' => 'SPP-' . now()->format('Ymd') . '-' . Str::upper(Str::random(5)),
                'student_id' => $student->id,
                'funding_source_id' => $source?->id,
                'billing_period' => $data['billing_period'],
                'subtotal_idr' => $subtotal,
                'discount_idr' => 0,
                'covered_by_fund_idr' => $coveredByFund,
                'student_due_idr' => $studentDue,
                'paid_amount_idr' => 0,
                'fund_claim_status' => $coveredByFund > 0 ? 'pending' : 'none',
                'status' => $studentDue === 0 ? 'paid' : 'unpaid',
                'issued_by' => $request->user()?->id,
                'issued_at' => now(),
                'paid_at' => $studentDue === 0 ? now() : null,
            ]);

            foreach ($data['items'] as $row) {
                $qty = (int) $row['qty'];
                $unit = (int) $row['unit_price_idr'];
                InvoiceItem::create([
                    'invoice_id' => $invoice->id,
                    'item_type' => $row['item_type'],
                    'description' => $row['description'],
                    'qty' => $qty,
                    'unit_price_idr' => $unit,
                    'total_idr' => $qty * $unit,
                ]);
            }

            return $invoice;
        });

        return response()->json([
            'invoice' => $invoice->load(['student', 'fundingSource', 'items', 'payments']),
        ], 201);
    }

    public function pay(Request $request, Invoice $invoice, LicenseService $licenseService): JsonResponse
    {
        $data = $request->validate([
            'amount_idr' => ['required', 'integer', 'min:1'],
            'payment_method' => ['required', Rule::in(['tunai', 'qris', 'transfer', 'va_bank'])],
            'paid_by_name' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $setting = $licenseService->currentSetting();
        $remaining = max(0, $invoice->student_due_idr - $invoice->paid_amount_idr);
        if ($remaining <= 0) {
            throw ValidationException::withMessages(['amount_idr' => ['Tagihan SPP ini sudah lunas.']]);
        }

        if (! $setting->allow_partial_payment && (int) $data['amount_idr'] < $remaining) {
            throw ValidationException::withMessages(['amount_idr' => ['Pembayaran cicilan dinonaktifkan; wajib bayar lunas.']]);
        }

        $payAmount = min($remaining, (int) $data['amount_idr']);

        DB::transaction(function () use ($request, $invoice, $data, $payAmount): void {
            $locked = Invoice::lockForUpdate()->findOrFail($invoice->id);
            $newPaid = $locked->paid_amount_idr + $payAmount;
            $isPaid = $newPaid >= $locked->student_due_idr;

            InvoicePayment::create([
                'invoice_id' => $locked->id,
                'receipt_number' => 'KWT-' . now()->format('Ymd') . '-' . Str::upper(Str::random(5)),
                'payment_method' => $data['payment_method'],
                'amount_idr' => $payAmount,
                'paid_by_name' => $data['paid_by_name'] ?? null,
                'received_by' => $request->user()?->id,
                'paid_at' => now(),
                'notes' => $data['notes'] ?? null,
            ]);

            $locked->update([
                'paid_amount_idr' => $newPaid,
                'status' => $isPaid ? 'paid' : 'partial',
                'paid_at' => $isPaid ? now() : null,
            ]);
        });

        return response()->json(['invoice' => $invoice->fresh()->load(['student', 'fundingSource', 'items', 'payments'])]);
    }

    public function settleClaim(Invoice $invoice): JsonResponse
    {
        if ($invoice->covered_by_fund_idr <= 0) {
            throw ValidationException::withMessages(['fund_claim_status' => ['Tagihan ini tidak memiliki porsi klaim BOS/Beasiswa.']]);
        }

        $invoice->update(['fund_claim_status' => 'settled']);

        return response()->json(['invoice' => $invoice->fresh()->load(['student', 'fundingSource', 'items', 'payments'])]);
    }
}
