<?php

namespace Modules\His\Controllers;

use App\Http\Controllers\Controller;

use Modules\Hris\Models\DoctorSchedule;
use Modules\His\Models\Encounter;
use Modules\His\Models\InitialAssessment;
use Modules\His\Models\Patient;
use Modules\Queue\Models\Queue;
use Modules\His\Models\SoapNote;
use Modules\His\Services\ClinicalAuditService;
use Modules\License\Services\LicenseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ClinicalController extends Controller
{
    public function patients(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $patients = Patient::query()
            ->when(
                $q !== '',
                fn ($query) => $query->where('name', 'like', "%{$q}%")
                    ->orWhere('mrn', 'like', "%{$q}%")
                    ->orWhere('nik', 'like', "%{$q}%")
                    ->orWhere('bpjs_number', 'like', "%{$q}%")
            )
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return response()->json(['patients' => $patients]);
    }

    public function storePatient(Request $request, ClinicalAuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'nik' => ['nullable', 'string', 'max:32'],
            'bpjs_number' => ['nullable', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:160'],
            'birth_date' => ['nullable', 'date'],
            'gender' => ['required', Rule::in(['L', 'P'])],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:500'],
        ]);

        $nextId = ((int) Patient::max('id')) + 1;
        $mrn = 'RM-' . str_pad((string) $nextId, 6, '0', STR_PAD_LEFT);

        $patient = Patient::create([...$data, 'mrn' => $mrn]);
        $audit->record($request->user(), 'patient.created', 'Patient', $patient->id, "Mendaftarkan pasien {$patient->name} ({$patient->mrn})", null, $request);

        return response()->json(['patient' => $patient], 201);
    }

    public function encounters(LicenseService $license): JsonResponse
    {
        $encounters = Encounter::with([
            'patient',
            'unit',
            'doctor',
            'doctorSchedule',
            'room',
            'queue',
            'initialAssessment.assessor',
            'soapNote',
            'services.service',
            'services.supportingQueue',
            'prescriptions.items.item',
            'prescriptions.items.ingredients.item',
            'invoice',
        ])
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return response()->json([
            'encounters' => $encounters,
            'require_initial_assessment_before_soap' => $license->currentSetting()->require_initial_assessment_before_soap,
        ]);
    }

    public function storeEncounter(Request $request, ClinicalAuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'patient_id' => ['required', 'exists:patients,id'],
            'unit_id' => ['required', 'exists:units,id'],
            'doctor_id' => ['nullable', 'exists:staff_profiles,id'],
            'doctor_schedule_id' => ['nullable', 'exists:doctor_schedules,id'],
            'room_id' => ['nullable', 'exists:rooms,id'],
            'queue_id' => ['nullable', 'exists:queues,id'],
            'chief_complaint' => ['nullable', 'string', 'max:500'],
        ]);

        $schedule = ! empty($data['doctor_schedule_id']) ? DoctorSchedule::findOrFail($data['doctor_schedule_id']) : null;
        $doctorId = $data['doctor_id'] ?? $schedule?->staff_id;
        $roomId = $data['room_id'] ?? $schedule?->room_id;

        $encounter = DB::transaction(function () use ($data, $doctorId, $roomId): Encounter {
            $enc = Encounter::create([
                'encounter_no' => 'ENC-' . now()->format('Ymd') . '-' . Str::upper(Str::random(5)),
                'patient_id' => $data['patient_id'],
                'unit_id' => $data['unit_id'],
                'doctor_id' => $doctorId,
                'doctor_schedule_id' => $data['doctor_schedule_id'] ?? null,
                'room_id' => $roomId,
                'queue_id' => $data['queue_id'] ?? null,
                'status' => 'waiting_assessment',
                'chief_complaint' => $data['chief_complaint'] ?? null,
                'registered_at' => now(),
            ]);

            if (! empty($data['queue_id'])) {
                Queue::where('id', $data['queue_id'])->update([
                    'patient_id' => $data['patient_id'],
                    'status' => 'serving',
                ]);
            }

            return $enc;
        })->load(['patient', 'unit', 'doctor', 'doctorSchedule', 'room', 'queue', 'initialAssessment', 'soapNote']);

        $audit->record($request->user(), 'encounter.created', 'Encounter', $encounter->id, "Membuka kunjungan {$encounter->encounter_no}", null, $request);

        return response()->json(['encounter' => $encounter], 201);
    }

    public function saveInitialAssessment(
        Request $request,
        Encounter $encounter,
        ClinicalAuditService $audit,
    ): JsonResponse {
        $data = $request->validate([
            'height_cm' => ['nullable', 'numeric', 'min:20', 'max:260'],
            'weight_kg' => ['nullable', 'numeric', 'min:1', 'max:400'],
            'systolic_bp' => ['nullable', 'integer', 'min:40', 'max:300'],
            'diastolic_bp' => ['nullable', 'integer', 'min:20', 'max:200'],
            'heart_rate' => ['nullable', 'integer', 'min:20', 'max:260'],
            'temperature_c' => ['nullable', 'numeric', 'min:30', 'max:45'],
            'respiratory_rate' => ['nullable', 'integer', 'min:5', 'max:80'],
            'spo2' => ['nullable', 'integer', 'min:40', 'max:100'],
            'pain_scale' => ['nullable', 'integer', 'min:0', 'max:10'],
            'allergies' => ['nullable', 'string', 'max:255'],
            'chief_complaint' => ['required', 'string', 'max:1000'],
            'nursing_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $bmi = null;
        if (! empty($data['height_cm']) && ! empty($data['weight_kg'])) {
            $heightM = ((float) $data['height_cm']) / 100.0;
            if ($heightM > 0) {
                $bmi = round(((float) $data['weight_kg']) / ($heightM * $heightM), 1);
            }
        }

        $assessment = DB::transaction(function () use ($encounter, $data, $bmi, $request): InitialAssessment {
            $record = InitialAssessment::updateOrCreate(
                ['encounter_id' => $encounter->id],
                [
                    ...$data,
                    'bmi' => $bmi,
                    'assessed_by' => $request->user()->id,
                    'assessed_at' => now(),
                ]
            );

            if (in_array($encounter->status, ['registered', 'waiting_assessment'], true)) {
                $encounter->update(['status' => 'ready_for_doctor']);
            }

            return $record;
        });

        $audit->record($request->user(), 'assessment.saved', 'Encounter', $encounter->id, "Asesmen awal kunjungan {$encounter->encounter_no}", null, $request);

        return response()->json([
            'assessment' => $assessment->load('assessor'),
            'encounter' => $encounter->fresh(['patient', 'unit', 'doctor', 'room', 'initialAssessment.assessor', 'soapNote']),
        ]);
    }

    public function saveSoap(
        Request $request,
        Encounter $encounter,
        LicenseService $license,
        ClinicalAuditService $audit,
    ): JsonResponse {
        $data = $request->validate([
            'subjective' => ['nullable', 'string', 'max:4000'],
            'objective' => ['nullable', 'string', 'max:4000'],
            'assessment' => ['nullable', 'string', 'max:4000'],
            'plan' => ['nullable', 'string', 'max:4000'],
            'vitals' => ['nullable', 'array'],
            'finalize' => ['sometimes', 'boolean'],
        ]);

        $finalize = (bool) ($data['finalize'] ?? false);
        $setting = $license->currentSetting();

        if ($finalize && $setting->require_initial_assessment_before_soap && ! $encounter->initialAssessment()->exists()) {
            throw ValidationException::withMessages([
                'initial_assessment' => ['Asesmen awal (TB, BB, TD, keluhan) wajib diisi terlebih dahulu sebelum finalisasi SOAP.'],
            ]);
        }

        $soap = DB::transaction(function () use ($encounter, $data, $finalize, $request): SoapNote {
            $existing = SoapNote::where('encounter_id', $encounter->id)->first();
            $alreadyFinalized = (bool) $existing?->is_finalized;
            $nextFinalized = $alreadyFinalized || $finalize;

            $soap = SoapNote::updateOrCreate(
                ['encounter_id' => $encounter->id],
                [
                    'author_id' => $request->user()->id,
                    'subjective' => $data['subjective'] ?? null,
                    'objective' => $data['objective'] ?? null,
                    'assessment' => $data['assessment'] ?? null,
                    'plan' => $data['plan'] ?? null,
                    'vitals' => $data['vitals'] ?? null,
                    'is_finalized' => $nextFinalized,
                    'finalized_at' => $existing?->finalized_at ?? ($nextFinalized ? now() : null),
                ]
            );

            if ($nextFinalized && in_array($encounter->status, ['registered', 'waiting_assessment', 'ready_for_doctor', 'in_progress'], true)) {
                $encounter->update([
                    'status' => 'completed',
                    'completed_at' => $encounter->completed_at ?? now(),
                ]);
            } elseif (in_array($encounter->status, ['registered', 'waiting_assessment', 'ready_for_doctor'], true)) {
                $encounter->update(['status' => 'in_progress']);
            }

            return $soap;
        });

        if ($soap->is_finalized) {
            $license->handleSoapFinalized($encounter->fresh());
        }

        $audit->record(
            $request->user(),
            $soap->is_finalized ? 'soap.finalized' : 'soap.saved',
            'Encounter',
            $encounter->id,
            ($soap->is_finalized ? 'Finalisasi' : 'Simpan draft') . " SOAP {$encounter->encounter_no}",
            null,
            $request,
        );

        return response()->json([
            'encounter' => $encounter->fresh(['patient', 'unit', 'doctor', 'room', 'initialAssessment.assessor', 'soapNote']),
            'print_eligibility' => $license->checkPrintEligibility(),
        ]);
    }
}
