<?php

namespace Modules\License\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Academic\Models\Classroom;
use Modules\Academic\Models\Student;
use Modules\Academic\Models\StudentAssessment;
use Modules\Academic\Models\StudentServiceRequest;
use Modules\Billing\Models\Invoice;
use Modules\License\Services\LicenseService;
use Modules\Queue\Models\Queue;

class PrintController extends Controller
{
    public function eligibility(LicenseService $licenseService): JsonResponse
    {
        return response()->json($licenseService->evaluatePrintEligibility());
    }

    public function printDocument(Request $request, LicenseService $licenseService): JsonResponse
    {
        $data = $request->validate([
            'document_type' => ['required', Rule::in(['queue_ticket', 'student_rapor', 'student_card', 'spp_receipt', 'service_letter'])],
            'reference_id' => ['required', 'integer', 'min:1'],
        ]);

        $eligibility = $licenseService->evaluatePrintEligibility();
        if (! $eligibility['allowed']) {
            return response()->json([
                'message' => $eligibility['reason'] ?: 'Fitur cetak sedang dikunci.',
                'print_eligibility' => $eligibility,
            ], 402);
        }

        $setting = $licenseService->currentSetting();
        $document = match ($data['document_type']) {
            'queue_ticket' => $this->buildQueueTicket((int) $data['reference_id']),
            'student_rapor' => $this->buildStudentRapor((int) $data['reference_id']),
            'student_card' => $this->buildStudentCard((int) $data['reference_id']),
            'spp_receipt' => $this->buildSppReceipt((int) $data['reference_id']),
            'service_letter' => $this->buildServiceLetter((int) $data['reference_id']),
        };

        return response()->json([
            'printed_at' => now()->toIso8601String(),
            'facility' => [
                'name' => $setting->school_name,
                'npsn' => $setting->npsn,
                'installation_uid' => $setting->installation_uid,
            ],
            'document_type' => $data['document_type'],
            'document' => $document,
            'print_eligibility' => $eligibility,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildQueueTicket(int $id): array
    {
        $queue = Queue::with(['channel', 'unit', 'student'])->findOrFail($id);

        return [
            'title' => 'KARTU ANTREAN TATA USAHA / PPDB',
            'queue_number' => $queue->queue_number,
            'unit' => $queue->unit?->name ?: ($queue->channel?->name ?: 'Tata Usaha'),
            'visitor_name' => $queue->student?->name ?: ($queue->visitor_name ?: 'Tamu / Wali Murid'),
            'purpose' => $queue->service_purpose ?: 'Layanan Administrasi Sekolah',
            'date' => $queue->queue_date?->format('Y-m-d'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildStudentRapor(int $studentId): array
    {
        $student = Student::findOrFail($studentId);
        $assessments = StudentAssessment::with(['subject', 'classroom', 'academicYear'])
            ->where('student_id', $student->id)
            ->orderBy('id')
            ->get();

        return [
            'title' => 'LAPORAN HASIL BELAJAR SISWA (RAPOR)',
            'nisn' => $student->nisn,
            'nis' => $student->nis,
            'student_name' => $student->name,
            'grade_level' => $student->grade_level,
            'grades' => $assessments->map(fn (StudentAssessment $a) => [
                'subject' => $a->subject?->name,
                'type' => $a->assessment_type,
                'score' => (float) $a->score,
                'predicate' => $a->predicate,
                'note' => $a->teacher_note,
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildStudentCard(int $studentId): array
    {
        $student = Student::with('enrollments.classroom')->findOrFail($studentId);
        $classroom = $student->enrollments->first()?->classroom;

        return [
            'title' => 'KARTU PELAJAR RESMI',
            'nisn' => $student->nisn,
            'nis' => $student->nis,
            'student_name' => $student->name,
            'classroom' => $classroom instanceof Classroom ? $classroom->name : "Tingkat {$student->grade_level}",
            'status' => $student->status,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSppReceipt(int $invoiceId): array
    {
        $invoice = Invoice::with(['fundingSource', 'items', 'payments'])->findOrFail($invoiceId);
        $student = Student::find($invoice->student_id);

        return [
            'title' => 'KWITANSI PEMBAYARAN SPP & KEUANGAN SEKOLAH',
            'invoice_number' => $invoice->invoice_number,
            'billing_period' => $invoice->billing_period,
            'student_name' => $student?->name ?? 'Siswa',
            'nisn' => $student?->nisn,
            'funding_source' => $invoice->fundingSource?->name ?? 'Mandiri',
            'total_idr' => $invoice->student_due_idr,
            'paid_amount_idr' => $invoice->paid_amount_idr,
            'status' => $invoice->status,
            'items' => $invoice->items->toArray(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildServiceLetter(int $requestId): array
    {
        $req = StudentServiceRequest::with(['student', 'catalog'])->findOrFail($requestId);

        return [
            'title' => 'SURAT KETERANGAN LAYANAN AKADEMIK',
            'request_code' => $req->request_code,
            'service_name' => $req->catalog?->name,
            'student_name' => $req->student?->name,
            'nisn' => $req->student?->nisn,
            'status' => $req->status,
            'result_note' => $req->result_note,
        ];
    }
}
