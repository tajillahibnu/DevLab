<?php

namespace Modules\Queue\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\Student;
use Modules\Hris\Models\Room;
use Modules\Hris\Models\TeachingSchedule;
use Modules\Hris\Models\Unit;
use Modules\License\Services\LicenseService;
use Modules\Queue\Models\Queue;
use Modules\Queue\Models\QueueChannel;
use Modules\Queue\Models\Reservation;

class QueueController extends Controller
{
    public function index(LicenseService $licenseService): JsonResponse
    {
        return response()->json([
            'queues' => Queue::with(['channel', 'unit', 'student'])
                ->whereDate('queue_date', today())
                ->orderByDesc('id')
                ->get(),
            'channels' => QueueChannel::with('unit')->where('is_active', true)->orderBy('prefix')->get(),
            'units' => Unit::where('is_active', true)->orderBy('code')->get(),
            'print_eligibility' => $licenseService->evaluatePrintEligibility(),
        ]);
    }

    public function take(Request $request): JsonResponse
    {
        $data = $request->validate([
            'queue_channel_id' => ['nullable', 'exists:queue_channels,id'],
            'unit_id' => ['nullable', 'exists:units,id'],
            'student_id' => ['nullable', 'integer'],
            'visitor_name' => ['nullable', 'string', 'max:160'],
            'visitor_phone' => ['nullable', 'string', 'max:40'],
            'service_purpose' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $queue = $this->createQueueTicket($data, 'desk');

        return response()->json(['queue' => $queue], 201);
    }

    public function updateStatus(Request $request, Queue $queue): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['waiting', 'called', 'in_service', 'done', 'skipped'])],
        ]);

        $payload = ['status' => $data['status']];
        if ($data['status'] === 'called' && ! $queue->called_at) {
            $payload['called_at'] = now();
        }
        if ($data['status'] === 'done') {
            $payload['completed_at'] = now();
        }

        $queue->update($payload);

        return response()->json(['queue' => $queue->fresh()->load(['channel', 'unit', 'student'])]);
    }

    public function reservations(): JsonResponse
    {
        return response()->json([
            'reservations' => Reservation::with(['channel', 'unit', 'student'])
                ->orderByDesc('reserved_date')
                ->orderByDesc('id')
                ->limit(100)
                ->get(),
        ]);
    }

    public function storeReservation(Request $request): JsonResponse
    {
        $data = $request->validate([
            'queue_channel_id' => ['nullable', 'exists:queue_channels,id'],
            'unit_id' => ['nullable', 'exists:units,id'],
            'student_id' => ['nullable', 'integer'],
            'visitor_name' => ['required', 'string', 'max:160'],
            'visitor_phone' => ['nullable', 'string', 'max:40'],
            'nisn' => ['nullable', 'string', 'max:24'],
            'birth_date' => ['nullable', 'date'],
            'reserved_date' => ['required', 'date'],
            'slot_time' => ['required', 'string', 'max:24'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $reservation = Reservation::create([
            'reservation_code' => 'RSV-' . now()->format('Ymd') . '-' . Str::upper(Str::random(5)),
            ...$data,
            'status' => 'booked',
        ])->load(['channel', 'unit', 'student']);

        return response()->json(['reservation' => $reservation], 201);
    }

    public function checkInReservation(Reservation $reservation): JsonResponse
    {
        if ($reservation->status === 'checked_in') {
            throw ValidationException::withMessages(['status' => ['Reservasi sudah check-in.']]);
        }

        $queue = $this->createQueueTicket([
            'queue_channel_id' => $reservation->queue_channel_id,
            'unit_id' => $reservation->unit_id,
            'student_id' => $reservation->student_id,
            'visitor_name' => $reservation->visitor_name,
            'visitor_phone' => $reservation->visitor_phone,
            'service_purpose' => "Check-in Janji Temu ({$reservation->reservation_code})",
        ], 'reservation');

        $reservation->update(['status' => 'checked_in']);

        return response()->json([
            'reservation' => $reservation->fresh()->load(['channel', 'unit', 'student']),
            'queue' => $queue,
        ]);
    }

    public function cancelReservation(Reservation $reservation): JsonResponse
    {
        $reservation->update(['status' => 'cancelled']);

        return response()->json(['reservation' => $reservation->fresh()]);
    }

    public function publicBoard(LicenseService $licenseService): JsonResponse
    {
        $setting = $licenseService->currentSetting();
        $todayIso = now()->dayOfWeekIso;

        return response()->json([
            'school' => [
                'name' => $setting->school_name,
                'npsn' => $setting->npsn,
            ],
            'channels' => QueueChannel::with('unit')->where('is_active', true)->orderBy('prefix')->get(),
            'queues' => Queue::with(['channel', 'unit'])
                ->whereDate('queue_date', today())
                ->orderByDesc('id')
                ->limit(30)
                ->get(),
            'schedules_today' => TeachingSchedule::with(['staff', 'unit', 'room'])
                ->where('day_of_week', $todayIso)
                ->where('is_active', true)
                ->orderBy('start_time')
                ->get(),
            'rooms' => Room::with('unit')->where('is_active', true)->orderBy('floor_label')->orderBy('code')->get(),
        ]);
    }

    public function publicKioskLookup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'identifier' => ['required', 'string', 'max:64'],
        ]);

        $id = trim($data['identifier']);
        $student = Student::where('nisn', $id)->orWhere('nis', $id)->first();
        if (! $student) {
            return response()->json(['message' => 'NISN / NIS siswa tidak ditemukan.'], 404);
        }

        return response()->json([
            'student_id' => $student->id,
            'name' => $student->name,
            'nisn' => $student->nisn,
            'grade_level' => $student->grade_level,
            'requires_dob_verification' => (bool) $student->birth_date,
        ]);
    }

    public function publicKioskVerify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'birth_date' => ['nullable', 'date'],
        ]);

        $student = Student::with('enrollments.classroom')->findOrFail($data['student_id']);
        if ($student->birth_date && (! $data['birth_date'] || $student->birth_date->format('Y-m-d') !== $data['birth_date'])) {
            return response()->json(['message' => 'Tanggal lahir siswa tidak cocok.'], 422);
        }

        return response()->json([
            'verified' => true,
            'student' => [
                'id' => $student->id,
                'nisn' => $student->nisn,
                'name' => $student->name,
                'grade_level' => $student->grade_level,
                'classroom' => $student->enrollments->first()?->classroom?->name,
            ],
        ]);
    }

    public function publicKioskTake(Request $request): JsonResponse
    {
        $data = $request->validate([
            'queue_channel_id' => ['nullable', 'exists:queue_channels,id'],
            'unit_id' => ['nullable', 'exists:units,id'],
            'student_id' => ['nullable', 'integer'],
            'visitor_name' => ['nullable', 'string', 'max:160'],
            'service_purpose' => ['nullable', 'string', 'max:160'],
        ]);

        $queue = $this->createQueueTicket($data, 'kiosk');

        return response()->json(['queue' => $queue], 201);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createQueueTicket(array $data, string $source): Queue
    {
        return DB::transaction(function () use ($data, $source): Queue {
            $channel = ! empty($data['queue_channel_id']) ? QueueChannel::find($data['queue_channel_id']) : null;
            $unitId = $data['unit_id'] ?? $channel?->unit_id;
            $unit = $unitId ? Unit::find($unitId) : null;
            $prefix = $channel?->prefix ?: ($unit?->queue_prefix ?: 'A');

            $countToday = Queue::whereDate('queue_date', today())
                ->where('queue_number', 'like', "{$prefix}-%")
                ->lockForUpdate()
                ->count();

            $nextSeq = str_pad((string) ($countToday + 1), 3, '0', STR_PAD_LEFT);
            $queueNumber = "{$prefix}-{$nextSeq}";

            $student = ! empty($data['student_id']) ? Student::find($data['student_id']) : null;

            return Queue::create([
                'queue_date' => today(),
                'queue_channel_id' => $channel?->id,
                'unit_id' => $unit?->id,
                'student_id' => $student?->id,
                'visitor_name' => $data['visitor_name'] ?? $student?->name ?? 'Tamu / Wali Murid',
                'visitor_phone' => $data['visitor_phone'] ?? $student?->guardian_phone,
                'service_purpose' => $data['service_purpose'] ?? $channel?->name ?? 'Layanan TU',
                'queue_number' => $queueNumber,
                'source' => $source,
                'status' => 'waiting',
                'notes' => $data['notes'] ?? null,
            ])->load(['channel', 'unit', 'student']);
        });
    }
}
