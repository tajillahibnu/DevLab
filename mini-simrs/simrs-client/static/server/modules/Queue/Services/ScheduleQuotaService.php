<?php

namespace Modules\Queue\Services;

use Modules\His\Services\ClinicalWorkflowService;

use Modules\Hris\Models\DoctorSchedule;
use Modules\Queue\Models\Queue;
use Modules\Queue\Models\QueueChannel;
use Modules\Queue\Models\Reservation;
use Modules\Hris\Models\StaffAttendance;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ScheduleQuotaService
{
    public function expireOverdueReservations(int $scheduleId, string $date): int
    {
        return Reservation::where('doctor_schedule_id', $scheduleId)
            ->whereDate('reservation_date', $date)
            ->where('status', 'booked')
            ->where('checkin_deadline_at', '<=', now())
            ->update(['status' => 'expired']);
    }

    /**
     * Compute live reservation & Kiosk/walk-in quotas for a schedule on a given date.
     *
     * @return array<string, mixed>
     */
    public function computeAvailability(DoctorSchedule $schedule, string $date, bool $runLazyExpire = true): array
    {
        if ($runLazyExpire) {
            $this->expireOverdueReservations($schedule->id, $date);
        }

        $attendance = StaffAttendance::where('staff_id', $schedule->staff_id)
            ->whereDate('attendance_date', $date)
            ->first();

        $doctorUnavailable = $attendance && in_array($attendance->status, ['leave', 'sick', 'off'], true);

        $counts = Reservation::where('doctor_schedule_id', $schedule->id)
            ->whereDate('reservation_date', $date)
            ->selectRaw("status, count(*) as total")
            ->groupBy('status')
            ->pluck('total', 'status');

        $bookedCount = (int) ($counts['booked'] ?? 0);
        $checkedInCount = (int) ($counts['checked_in'] ?? 0);
        $expiredCount = (int) ($counts['expired'] ?? 0);

        $walkinUsed = Queue::where('doctor_schedule_id', $schedule->id)
            ->whereDate('queue_date', $date)
            ->where('source', '!=', 'reservation')
            ->where('status', '!=', 'cancelled')
            ->count();

        $resQuota = (int) $schedule->reservation_quota;
        $walkinQuota = (int) $schedule->walkin_quota;
        $totalQuota = $resQuota + $walkinQuota;

        $heldReservations = $bookedCount + $checkedInCount;
        $availableReservationSlots = $doctorUnavailable ? 0 : max(0, $resQuota - $heldReservations);

        // Expired reservations release their slots to Kiosk/walk-in while never exceeding total session capacity
        $maxWalkinWithReleased = min($totalQuota - $heldReservations, $walkinQuota + $expiredCount);
        $availableWalkinSlots = $doctorUnavailable ? 0 : max(0, $maxWalkinWithReleased - $walkinUsed);

        return [
            'date' => $date,
            'doctor_unavailable' => $doctorUnavailable,
            'attendance_status' => $attendance?->status,
            'reservation_quota' => $resQuota,
            'walkin_quota' => $walkinQuota,
            'total_quota' => $totalQuota,
            'booked_reservations' => $bookedCount,
            'checked_in_reservations' => $checkedInCount,
            'expired_released_slots' => $expiredCount,
            'walkin_used' => $walkinUsed,
            'available_reservation_slots' => $availableReservationSlots,
            'available_walkin_slots' => $availableWalkinSlots,
        ];
    }

    public function createReservation(
        int $patientId,
        int $scheduleId,
        string $date,
        string $slotTime,
        ?string $notes = null,
    ): Reservation {
        return DB::transaction(function () use ($patientId, $scheduleId, $date, $slotTime, $notes): Reservation {
            /** @var DoctorSchedule $schedule */
            $schedule = DoctorSchedule::with(['staff', 'unit', 'room'])->lockForUpdate()->findOrFail($scheduleId);

            if (! $schedule->is_active || ! $schedule->staff->is_active) {
                throw ValidationException::withMessages(['doctor_schedule_id' => ['Jadwal praktik dokter sedang tidak aktif.']]);
            }

            if ($schedule->staff->sip_status === 'expired') {
                throw ValidationException::withMessages(['doctor_schedule_id' => ['SIP dokter sudah kedaluwarsa.']]);
            }

            $targetDay = Carbon::parse($date)->isoWeekday();
            if ($targetDay !== (int) $schedule->day_of_week) {
                $dayNames = [
                    1 => 'Senin',
                    2 => 'Selasa',
                    3 => 'Rabu',
                    4 => 'Kamis',
                    5 => 'Jumat',
                    6 => 'Sabtu',
                    7 => 'Minggu',
                ];
                $expectedDay = $dayNames[(int) $schedule->day_of_week] ?? "Hari ke-{$schedule->day_of_week}";
                $chosenDay = $dayNames[$targetDay] ?? "Hari ke-{$targetDay}";
                throw ValidationException::withMessages([
                    'reservation_date' => ["Tanggal reservasi ({$chosenDay}) tidak sesuai hari praktik dokter ({$expectedDay})."],
                ]);
            }

            $startHm = substr((string) $schedule->start_time, 0, 5);
            $endHm = substr((string) $schedule->end_time, 0, 5);
            if ($slotTime < $startHm || $slotTime > $endHm) {
                throw ValidationException::withMessages([
                    'slot_time' => ["Jam slot harus berada di rentang praktik {$startHm} - {$endHm}."],
                ]);
            }

            $availability = $this->computeAvailability($schedule, $date);
            if ($availability['doctor_unavailable']) {
                throw ValidationException::withMessages(['doctor_schedule_id' => ['Dokter sedang izin/sakit/libur pada tanggal ini.']]);
            }
            if ($availability['available_reservation_slots'] <= 0) {
                throw ValidationException::withMessages(['doctor_schedule_id' => ['Kuota reservasi untuk sesi dokter ini sudah penuh.']]);
            }

            $scheduledAt = Carbon::parse("{$date} {$slotTime}:00");
            $deadline = $scheduledAt->copy()->addMinutes((int) $schedule->reservation_grace_minutes);

            if ($deadline->isPast()) {
                throw ValidationException::withMessages([
                    'slot_time' => ['Batas waktu check-in untuk slot jam ini sudah terlewat.'],
                ]);
            }

            return Reservation::create([
                'reservation_code' => 'RSV-' . now()->format('Ymd') . '-' . Str::upper(Str::random(5)),
                'patient_id' => $patientId,
                'doctor_schedule_id' => $schedule->id,
                'unit_id' => $schedule->unit_id,
                'doctor_id' => $schedule->staff_id,
                'room_id' => $schedule->room_id,
                'reservation_date' => $date,
                'slot_time' => $slotTime,
                'scheduled_at' => $scheduledAt,
                'checkin_deadline_at' => $deadline,
                'status' => 'booked',
                'notes' => $notes,
            ])->load(['patient', 'unit', 'doctor', 'room', 'doctorSchedule']);
        });
    }

    public function checkInReservation(
        Reservation $reservation,
        ClinicalWorkflowService $workflow,
        ?QueueChannel $channel = null,
    ): Reservation {
        $this->expireOverdueReservations(
            $reservation->doctor_schedule_id,
            $reservation->reservation_date->toDateString(),
        );

        return DB::transaction(function () use ($reservation, $workflow, $channel): Reservation {
            /** @var Reservation $lockedRes */
            $lockedRes = Reservation::lockForUpdate()->findOrFail($reservation->id);
            $schedule = DoctorSchedule::lockForUpdate()->findOrFail($lockedRes->doctor_schedule_id);
            unset($schedule);

            if ($lockedRes->status === 'expired') {
                throw ValidationException::withMessages([
                    'reservation_id' => ['Masa tenggang check-in reservasi telah habis dan kuota sudah dialihkan ke antrean Kiosk.'],
                ]);
            }

            if ($lockedRes->status !== 'booked') {
                throw ValidationException::withMessages([
                    'reservation_id' => ["Reservasi tidak dapat di-check-in (status: {$lockedRes->status})."],
                ]);
            }

            $resolvedChannel = $channel ?? QueueChannel::where('unit_id', $lockedRes->unit_id)
                ->where('category', 'consultation')
                ->where('is_active', true)
                ->first();

            $queue = $workflow->takeConsultationQueueForReservation($lockedRes, $resolvedChannel);

            $lockedRes->update([
                'status' => 'checked_in',
                'queue_id' => $queue->id,
                'checked_in_at' => now(),
            ]);

            return $lockedRes->fresh(['patient', 'unit', 'doctor', 'room', 'queue']);
        });
    }
}
