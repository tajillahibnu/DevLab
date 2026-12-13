<?php

namespace Modules\Queue\Controllers;

use App\Http\Controllers\Controller;

use Modules\Hris\Models\DoctorSchedule;
use Modules\His\Models\Patient;
use Modules\Queue\Models\Queue;
use Modules\Queue\Models\QueueChannel;
use Modules\Queue\Models\Reservation;
use Modules\Hris\Models\Unit;
use Modules\His\Services\ClinicalWorkflowService;
use Modules\License\Services\LicenseService;
use Modules\Queue\Services\ScheduleQuotaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class QueueController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $date = $request->query('date', now()->toDateString());
        $queues = Queue::with(['unit', 'channel', 'patient', 'doctor', 'room'])
            ->whereDate('queue_date', $date)
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'queues' => $queues,
            'channels' => QueueChannel::with('unit')->where('is_active', true)->orderBy('category')->orderBy('name')->get(),
        ]);
    }

    public function take(Request $request, ClinicalWorkflowService $workflow): JsonResponse
    {
        $data = $request->validate([
            'unit_id' => ['nullable', 'exists:units,id'],
            'queue_channel_id' => ['nullable', 'exists:queue_channels,id'],
            'patient_id' => ['nullable', 'exists:patients,id'],
            'doctor_schedule_id' => ['nullable', 'exists:doctor_schedules,id'],
        ]);

        $channel = ! empty($data['queue_channel_id'])
            ? QueueChannel::with('unit')->findOrFail($data['queue_channel_id'])
            : null;

        if ($channel?->requires_doctor_schedule && empty($data['doctor_schedule_id'])) {
            throw ValidationException::withMessages([
                'doctor_schedule_id' => ['Saluran antrean konsultasi wajib memilih jadwal praktik dokter.'],
            ]);
        }

        if ($channel?->requires_identity && empty($data['patient_id'])) {
            throw ValidationException::withMessages([
                'patient_id' => ['Saluran antrean ini wajib memilih data pasien.'],
            ]);
        }

        $unitId = $data['unit_id'] ?? $channel?->unit_id;
        if (! $unitId) {
            throw ValidationException::withMessages(['unit_id' => ['Unit layanan wajib dipilih.']]);
        }

        $unit = Unit::findOrFail($unitId);
        $queue = $workflow->takeQueue(
            $unit,
            $data['patient_id'] ?? null,
            $channel,
            $data['doctor_schedule_id'] ?? null,
            'loket',
        );

        return response()->json(['queue' => $queue], 201);
    }

    public function updateStatus(Request $request, Queue $queue): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['waiting', 'called', 'serving', 'done', 'cancelled'])],
        ]);

        $payload = ['status' => $data['status']];
        if ($data['status'] === 'called') {
            $payload['called_at'] = now();
        }

        $queue->update($payload);

        return response()->json(['queue' => $queue->load(['unit', 'channel', 'patient', 'doctor', 'room'])]);
    }

    public function reservations(Request $request, ScheduleQuotaService $quota): JsonResponse
    {
        $date = $request->query('date');
        if ($date) {
            $schedules = DoctorSchedule::where('is_active', true)->get();
            foreach ($schedules as $sched) {
                $quota->expireOverdueReservations($sched->id, $date);
            }
        } else {
            Reservation::where('status', 'booked')
                ->where('checkin_deadline_at', '<=', now())
                ->update(['status' => 'expired']);
        }

        $query = Reservation::with(['patient', 'unit', 'doctor', 'room', 'queue', 'doctorSchedule']);
        if ($date) {
            $query->whereDate('reservation_date', $date);
        } else {
            $query->whereDate('reservation_date', '>=', now()->toDateString())
                ->orderBy('reservation_date');
        }

        $list = $query->orderBy('slot_time')->get();

        return response()->json(['reservations' => $list]);
    }

    public function storeReservation(Request $request, ScheduleQuotaService $quota): JsonResponse
    {
        $data = $request->validate([
            'patient_id' => ['required', 'exists:patients,id'],
            'doctor_schedule_id' => ['required', 'exists:doctor_schedules,id'],
            'reservation_date' => ['required', 'date'],
            'slot_time' => ['required', 'date_format:H:i'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $reservation = $quota->createReservation(
            (int) $data['patient_id'],
            (int) $data['doctor_schedule_id'],
            $data['reservation_date'],
            $data['slot_time'],
            $data['notes'] ?? null,
        );

        return response()->json(['reservation' => $reservation], 201);
    }

    public function checkInReservation(
        Reservation $reservation,
        ScheduleQuotaService $quota,
        ClinicalWorkflowService $workflow,
    ): JsonResponse {
        $checkedIn = $quota->checkInReservation($reservation, $workflow);

        return response()->json(['reservation' => $checkedIn]);
    }

    public function cancelReservation(Reservation $reservation): JsonResponse
    {
        if ($reservation->status !== 'booked') {
            throw ValidationException::withMessages(['status' => ['Hanya reservasi berstatus booked yang dapat dibatalkan.']]);
        }

        $reservation->update(['status' => 'cancelled']);

        return response()->json(['reservation' => $reservation]);
    }

    // Public endpoints for Kiosk, Display & Floorplan plugins on hospital LAN
    public function publicBoard(LicenseService $license, ScheduleQuotaService $quota): JsonResponse
    {
        $today = now()->toDateString();
        $dayIso = now()->isoWeekday();
        $units = Unit::where('is_active', true)->orderBy('id')->get();
        $channels = QueueChannel::with('unit')->where('is_active', true)->orderBy('category')->orderBy('name')->get();

        $schedulesToday = DoctorSchedule::with(['staff', 'unit', 'room'])
            ->where('is_active', true)
            ->where('day_of_week', $dayIso)
            ->whereHas('staff', fn ($q) => $q->where('is_active', true))
            ->orderBy('start_time')
            ->get()
            ->map(function (DoctorSchedule $sched) use ($today, $quota) {
                return [
                    ...$sched->toArray(),
                    ...$quota->computeAvailability($sched, $today),
                ];
            });

        $called = Queue::with(['unit', 'channel', 'room', 'doctor'])
            ->whereDate('queue_date', $today)
            ->whereIn('status', ['called', 'serving'])
            ->orderByDesc('called_at')
            ->limit(6)
            ->get();

        $waitingCount = Queue::whereDate('queue_date', $today)->where('status', 'waiting')->count();

        return response()->json([
            'units' => $units,
            'channels' => $channels,
            'schedules_today' => $schedulesToday,
            'active_calls' => $called,
            'waiting_count' => $waitingCount,
            'print_eligibility' => $license->checkPrintEligibility(),
        ]);
    }

    public function publicKioskLookup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'identifier' => ['required', 'string', 'min:4', 'max:40'],
        ]);

        $id = trim($data['identifier']);
        $patient = Patient::where('mrn', $id)
            ->orWhere('nik', $id)
            ->orWhere('bpjs_number', $id)
            ->first();

        if (! $patient) {
            throw ValidationException::withMessages([
                'identifier' => ['Data pasien tidak ditemukan. Gunakan Antrian Umum / Loket Pendaftaran untuk pasien baru.'],
            ]);
        }

        return response()->json([
            'patient_id' => $patient->id,
            'mrn' => $patient->mrn,
            'masked_name' => $this->maskName($patient->name),
            'requires_dob_verification' => $patient->birth_date !== null,
        ]);
    }

    public function publicKioskVerify(Request $request, ScheduleQuotaService $quota): JsonResponse
    {
        $data = $request->validate([
            'patient_id' => ['required', 'exists:patients,id'],
            'birth_date' => ['nullable', 'date'],
        ]);

        $patient = Patient::findOrFail($data['patient_id']);
        if ($patient->birth_date !== null) {
            if (empty($data['birth_date']) || $patient->birth_date->toDateString() !== $data['birth_date']) {
                throw ValidationException::withMessages([
                    'birth_date' => ['Tanggal lahir tidak sesuai dengan data pasien.'],
                ]);
            }
        }

        $today = now()->toDateString();
        $reservations = Reservation::with(['unit', 'doctor', 'room'])
            ->where('patient_id', $patient->id)
            ->whereDate('reservation_date', $today)
            ->where('status', 'booked')
            ->get()
            ->each(fn (Reservation $r) => $quota->expireOverdueReservations($r->doctor_schedule_id, $today))
            ->filter(fn (Reservation $r) => $r->fresh()->status === 'booked')
            ->values();

        return response()->json([
            'patient' => $patient->only(['id', 'mrn', 'name']),
            'today_reservations' => $reservations,
        ]);
    }

    public function publicKioskTake(
        Request $request,
        ClinicalWorkflowService $workflow,
        ScheduleQuotaService $quota,
        LicenseService $license,
    ): JsonResponse {
        $data = $request->validate([
            'queue_channel_id' => ['nullable', 'exists:queue_channels,id'],
            'unit_id' => ['nullable', 'exists:units,id'],
            'patient_id' => ['nullable', 'exists:patients,id'],
            'doctor_schedule_id' => ['nullable', 'exists:doctor_schedules,id'],
            'reservation_id' => ['nullable', 'exists:reservations,id'],
        ]);

        if (! empty($data['reservation_id'])) {
            $reservation = Reservation::findOrFail($data['reservation_id']);
            if (! empty($data['patient_id']) && $reservation->patient_id !== (int) $data['patient_id']) {
                throw ValidationException::withMessages(['reservation_id' => ['Reservasi bukan milik pasien ini.']]);
            }
            $checkedIn = $quota->checkInReservation($reservation, $workflow);
            $eligibility = $license->checkPrintEligibility();

            return response()->json([
                'queue' => $checkedIn->queue,
                'reservation' => $checkedIn,
                'ticket_printable' => $eligibility['allowed'],
                'print_lock_reason' => $eligibility['reason'],
            ], 201);
        }

        $channel = ! empty($data['queue_channel_id'])
            ? QueueChannel::with('unit')->findOrFail($data['queue_channel_id'])
            : null;

        if ($channel) {
            if ($channel->requires_identity && empty($data['patient_id'])) {
                throw ValidationException::withMessages([
                    'patient_id' => ['Layanan Kiosk ini wajib verifikasi NIK / No. RM / No. BPJS terlebih dahulu.'],
                ]);
            }
            if ($channel->requires_doctor_schedule && empty($data['doctor_schedule_id'])) {
                throw ValidationException::withMessages([
                    'doctor_schedule_id' => ['Wajib memilih dokter dan jam praktik dokter.'],
                ]);
            }
        }

        $unitId = $data['unit_id'] ?? $channel?->unit_id;
        if (! $unitId) {
            throw ValidationException::withMessages(['unit_id' => ['Unit layanan tujuan tidak valid.']]);
        }

        $unit = Unit::where('is_active', true)->findOrFail($unitId);
        $queue = $workflow->takeQueue(
            $unit,
            $data['patient_id'] ?? null,
            $channel,
            $data['doctor_schedule_id'] ?? null,
            'kiosk',
        );
        $eligibility = $license->checkPrintEligibility();

        return response()->json([
            'queue' => $queue,
            'ticket_printable' => $eligibility['allowed'],
            'print_lock_reason' => $eligibility['reason'],
        ], 201);
    }

    private function maskName(string $name): string
    {
        return collect(preg_split('/\s+/', trim($name)) ?: [])
            ->map(function (string $part) {
                $len = mb_strlen($part);
                if ($len <= 2) {
                    return mb_substr($part, 0, 1) . '*';
                }

                return mb_substr($part, 0, 2) . str_repeat('*', $len - 2);
            })
            ->implode(' ');
    }
}
