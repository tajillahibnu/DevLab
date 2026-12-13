<?php

namespace Modules\Hris\Controllers;

use App\Http\Controllers\Controller;

use Modules\Hris\Models\DoctorSchedule;
use Modules\Queue\Models\QueueChannel;
use Modules\Hris\Models\Room;
use Modules\Hris\Models\Shift;
use Modules\Hris\Models\StaffAttendance;
use Modules\Hris\Models\StaffProfile;
use Modules\Hris\Models\Unit;
use App\Models\User;
use Modules\His\Services\ClinicalAuditService;
use Modules\License\Services\LicenseService;
use Modules\Queue\Services\ScheduleQuotaService;
use Modules\Auth\Support\HospitalRbac;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class HrisController extends Controller
{
    public function overview(Request $request, LicenseService $license): JsonResponse
    {
        $date = $request->query('date', now()->toDateString());
        $setting = $license->currentSetting();

        return response()->json([
            'facility' => $setting->only([
                'facility_name',
                'facility_address',
                'facility_phone',
                'facility_timezone',
                'receipt_footer',
                'require_initial_assessment_before_soap',
            ]),
            'units' => Unit::orderBy('name')->get(),
            'rooms' => Room::orderBy('name')->get(),
            'queue_channels' => QueueChannel::with('unit')->orderBy('category')->orderBy('name')->get(),
            'staff' => StaffProfile::with(['unit', 'user'])->orderBy('name')->get(),
            'shifts' => Shift::orderBy('start_time')->get(),
            'schedules' => DoctorSchedule::with(['staff', 'unit', 'room', 'shift'])
                ->orderBy('day_of_week')
                ->orderBy('start_time')
                ->get(),
            'attendances' => StaffAttendance::with(['staff.unit', 'shift'])
                ->where('attendance_date', $date)
                ->orderByDesc('id')
                ->get(),
            'users' => User::orderBy('id')->get(),
            'roles' => HospitalRbac::roles(),
        ]);
    }

    public function updateFacility(Request $request, LicenseService $license, ClinicalAuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'facility_name' => ['required', 'string', 'max:160'],
            'facility_address' => ['nullable', 'string', 'max:500'],
            'facility_phone' => ['nullable', 'string', 'max:40'],
            'facility_timezone' => ['required', Rule::in(['WIB', 'WITA', 'WIT'])],
            'receipt_footer' => ['nullable', 'string', 'max:255'],
            'require_initial_assessment_before_soap' => ['sometimes', 'boolean'],
        ]);

        $setting = $license->currentSetting();
        $setting->update($data);

        $audit->record($request->user(), 'hris.facility_updated', 'InstallationSetting', $setting->id, 'Memperbarui identitas faskes & kebijakan asesmen awal', null, $request);

        return response()->json([
            'facility' => $setting->fresh()->only([
                'facility_name',
                'facility_address',
                'facility_phone',
                'facility_timezone',
                'receipt_footer',
                'require_initial_assessment_before_soap',
            ]),
        ]);
    }

    public function storeRoom(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'unique:rooms,code'],
            'name' => ['required', 'string', 'max:120'],
            'floor_label' => ['required', 'string', 'max:40'],
            'room_type' => ['required', Rule::in(['consultation', 'triage', 'action', 'supporting'])],
        ]);

        $room = Room::create([
            ...$data,
            'code' => strtoupper($data['code']),
        ]);

        return response()->json(['room' => $room], 201);
    }

    public function storeQueueChannel(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'unique:queue_channels,code'],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::in(['general', 'consultation', 'supporting'])],
            'prefix' => ['required', 'string', 'max:8'],
            'unit_id' => ['nullable', 'exists:units,id'],
            'requires_identity' => ['sometimes', 'boolean'],
            'requires_doctor_schedule' => ['sometimes', 'boolean'],
        ]);

        $channel = QueueChannel::create([
            ...$data,
            'code' => strtoupper($data['code']),
            'prefix' => strtoupper($data['prefix']),
            'requires_identity' => $data['category'] === 'consultation' ? true : (bool) ($data['requires_identity'] ?? false),
            'requires_doctor_schedule' => $data['category'] === 'consultation' ? true : (bool) ($data['requires_doctor_schedule'] ?? false),
        ])->load('unit');

        return response()->json(['queue_channel' => $channel], 201);
    }

    public function storeUnit(Request $request, ClinicalAuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:24', 'unique:units,code'],
            'name' => ['required', 'string', 'max:120'],
            'unit_type' => ['required', Rule::in(['poli', 'igd', 'farmasi', 'kasir', 'gudang'])],
            'queue_prefix' => ['required', 'string', 'max:8'],
            'floor_label' => ['required', 'string', 'max:40'],
        ]);

        $unit = Unit::create([
            ...$data,
            'code' => strtoupper($data['code']),
            'queue_prefix' => strtoupper($data['queue_prefix']),
        ]);

        $audit->record($request->user(), 'hris.unit_created', 'Unit', $unit->id, "Menambahkan unit {$unit->name}", null, $request);

        return response()->json(['unit' => $unit], 201);
    }

    public function updateUnit(Request $request, Unit $unit): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'queue_prefix' => ['sometimes', 'string', 'max:8'],
            'floor_label' => ['sometimes', 'string', 'max:40'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($data['queue_prefix'])) {
            $data['queue_prefix'] = strtoupper($data['queue_prefix']);
        }

        $unit->update($data);

        return response()->json(['unit' => $unit]);
    }

    public function storeStaff(Request $request, ClinicalAuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'unit_id' => ['nullable', 'exists:units,id'],
            'user_id' => ['nullable', 'exists:users,id', 'unique:staff_profiles,user_id'],
            'employee_code' => ['required', 'string', 'max:32', 'unique:staff_profiles,employee_code'],
            'nik' => ['nullable', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:160'],
            'profession' => ['required', Rule::in(['dokter', 'perawat', 'apoteker', 'kasir', 'gudang', 'admin'])],
            'specialization' => ['nullable', 'string', 'max:80'],
            'str_number' => ['nullable', 'string', 'max:80'],
            'str_expires_at' => ['nullable', 'date'],
            'sip_number' => ['nullable', 'string', 'max:80'],
            'sip_expires_at' => ['nullable', 'date'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:160'],
            'employment_type' => ['sometimes', Rule::in(['tetap', 'kontrak', 'mitra', 'paruh_waktu'])],
            'joined_at' => ['nullable', 'date'],
            'create_login' => ['sometimes', 'boolean'],
            'login_password' => ['required_if:create_login,true', 'nullable', 'string', 'min:8'],
            'login_role' => ['required_if:create_login,true', 'nullable', Rule::in(HospitalRbac::roleNames())],
        ]);

        $staff = DB::transaction(function () use ($data): StaffProfile {
            $userId = $data['user_id'] ?? null;

            if (! empty($data['create_login'])) {
                if (blank($data['email'] ?? null)) {
                    throw ValidationException::withMessages(['email' => ['Email wajib diisi jika membuat akun login sekaligus.']]);
                }
                if (User::where('email', $data['email'])->exists()) {
                    throw ValidationException::withMessages(['email' => ['Email sudah terdaftar pada akun pengguna lain.']]);
                }

                $user = User::create([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'password' => $data['login_password'],
                    'role' => $data['login_role'],
                    'is_active' => true,
                ]);
                $userId = $user->id;
            }

            return StaffProfile::create([
                'user_id' => $userId,
                'unit_id' => $data['unit_id'] ?? null,
                'employee_code' => strtoupper($data['employee_code']),
                'nik' => $data['nik'] ?? null,
                'name' => $data['name'],
                'profession' => $data['profession'],
                'specialization' => $data['specialization'] ?? null,
                'str_number' => $data['str_number'] ?? null,
                'str_expires_at' => $data['str_expires_at'] ?? null,
                'sip_number' => $data['sip_number'] ?? null,
                'sip_expires_at' => $data['sip_expires_at'] ?? null,
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'] ?? null,
                'employment_type' => $data['employment_type'] ?? 'tetap',
                'joined_at' => $data['joined_at'] ?? null,
                'is_active' => true,
            ]);
        })->load(['unit', 'user']);

        $audit->record($request->user(), 'hris.staff_created', 'StaffProfile', $staff->id, "Menambahkan pegawai {$staff->name} ({$staff->profession})", null, $request);

        return response()->json(['staff' => $staff], 201);
    }

    public function updateStaff(Request $request, StaffProfile $staff, ClinicalAuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'unit_id' => ['nullable', 'exists:units,id'],
            'user_id' => ['nullable', 'exists:users,id', Rule::unique('staff_profiles', 'user_id')->ignore($staff->id)],
            'name' => ['sometimes', 'string', 'max:160'],
            'profession' => ['sometimes', Rule::in(['dokter', 'perawat', 'apoteker', 'kasir', 'gudang', 'admin'])],
            'specialization' => ['nullable', 'string', 'max:80'],
            'str_number' => ['nullable', 'string', 'max:80'],
            'str_expires_at' => ['nullable', 'date'],
            'sip_number' => ['nullable', 'string', 'max:80'],
            'sip_expires_at' => ['nullable', 'date'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:160'],
            'employment_type' => ['sometimes', Rule::in(['tetap', 'kontrak', 'mitra', 'paruh_waktu'])],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $staff->update($data);
        $audit->record($request->user(), 'hris.staff_updated', 'StaffProfile', $staff->id, "Memperbarui data pegawai {$staff->name}", null, $request);

        return response()->json(['staff' => $staff->fresh(['unit', 'user'])]);
    }

    public function destroyStaff(Request $request, StaffProfile $staff, ClinicalAuditService $audit): JsonResponse
    {
        $name = $staff->name;
        $staffId = $staff->id;
        $staff->delete();

        $audit->record($request->user(), 'hris.staff_deleted', 'StaffProfile', $staffId, "Menghapus data pegawai {$name}", null, $request);

        return response()->json(['message' => 'Data pegawai berhasil dihapus.']);
    }

    public function bulkDestroyStaff(Request $request, ClinicalAuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:staff_profiles,id'],
        ]);

        $ids = array_values(array_unique($data['ids']));
        $deletedCount = StaffProfile::whereIn('id', $ids)->delete();

        $audit->record(
            $request->user(),
            'hris.staff_bulk_deleted',
            'StaffProfile',
            null,
            "Menghapus massal {$deletedCount} data pegawai",
            ['ids' => $ids],
            $request
        );

        return response()->json([
            'deleted_count' => $deletedCount,
            'message' => "{$deletedCount} data pegawai berhasil dihapus.",
        ]);
    }

    public function storeShift(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:24', 'unique:shifts,code'],
            'name' => ['required', 'string', 'max:80'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
        ]);

        $shift = Shift::create([
            ...$data,
            'code' => strtoupper($data['code']),
        ]);

        return response()->json(['shift' => $shift], 201);
    }

    public function storeSchedule(Request $request, ClinicalAuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'staff_id' => ['required', 'exists:staff_profiles,id'],
            'unit_id' => ['required', 'exists:units,id'],
            'room_id' => ['nullable', 'exists:rooms,id'],
            'shift_id' => ['nullable', 'exists:shifts,id'],
            'day_of_week' => ['required', 'integer', 'between:1,7'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'reservation_quota' => ['sometimes', 'integer', 'min:0', 'max:500'],
            'walkin_quota' => ['sometimes', 'integer', 'min:0', 'max:500'],
            'quota_per_session' => ['sometimes', 'integer', 'min:1', 'max:500'],
            'reservation_grace_minutes' => ['sometimes', 'integer', 'min:5', 'max:240'],
        ]);

        $staff = StaffProfile::findOrFail($data['staff_id']);
        if ($staff->profession !== 'dokter') {
            throw ValidationException::withMessages(['staff_id' => ['Jadwal praktik poli hanya dapat ditetapkan untuk profesi dokter.']]);
        }

        $doctorOverlaps = DoctorSchedule::where('staff_id', $staff->id)
            ->where('day_of_week', $data['day_of_week'])
            ->where('is_active', true)
            ->where(function ($q) use ($data) {
                $q->where('start_time', '<', $data['end_time'])
                    ->where('end_time', '>', $data['start_time']);
            })
            ->exists();

        if ($doctorOverlaps) {
            throw ValidationException::withMessages(['start_time' => ['Jadwal dokter bentrok dengan sesi lain di hari yang sama.']]);
        }

        if (! empty($data['room_id'])) {
            $roomOverlaps = DoctorSchedule::where('room_id', $data['room_id'])
                ->where('day_of_week', $data['day_of_week'])
                ->where('is_active', true)
                ->where(function ($q) use ($data) {
                    $q->where('start_time', '<', $data['end_time'])
                        ->where('end_time', '>', $data['start_time']);
                })
                ->exists();

            if ($roomOverlaps) {
                throw ValidationException::withMessages([
                    'room_id' => ['Ruangan sudah dipakai dokter lain pada jam tersebut. Gunakan jam berbeda atau ruangan lain.'],
                ]);
            }
        }

        $resQuota = (int) ($data['reservation_quota'] ?? 0);
        $walkinQuota = (int) ($data['walkin_quota'] ?? ($data['quota_per_session'] ?? 30));
        if (($resQuota + $walkinQuota) < 1) {
            throw ValidationException::withMessages(['walkin_quota' => ['Total kuota reservasi dan antrian minimal 1.']]);
        }

        $schedule = DoctorSchedule::create([
            'staff_id' => $data['staff_id'],
            'unit_id' => $data['unit_id'],
            'room_id' => $data['room_id'] ?? null,
            'shift_id' => $data['shift_id'] ?? null,
            'day_of_week' => $data['day_of_week'],
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'reservation_quota' => $resQuota,
            'walkin_quota' => $walkinQuota,
            'quota_per_session' => $resQuota + $walkinQuota,
            'reservation_grace_minutes' => (int) ($data['reservation_grace_minutes'] ?? 30),
        ])->load(['staff', 'unit', 'room', 'shift']);

        $audit->record($request->user(), 'hris.schedule_created', 'DoctorSchedule', $schedule->id, "Menambahkan jadwal praktik {$staff->name}", null, $request);

        return response()->json(['schedule' => $schedule], 201);
    }

    public function destroySchedule(DoctorSchedule $schedule): JsonResponse
    {
        $schedule->delete();

        return response()->json(['message' => 'Jadwal praktik dihapus.']);
    }

    public function practicingDoctors(Request $request, ScheduleQuotaService $quotaService): JsonResponse
    {
        $unitId = $request->query('unit_id');
        $date = $request->query('date', now()->toDateString());
        $dayOfWeek = (int) $request->query('day_of_week', \Carbon\Carbon::parse($date)->isoWeekday());

        $schedules = DoctorSchedule::with(['staff', 'unit', 'room', 'shift'])
            ->where('is_active', true)
            ->where('day_of_week', $dayOfWeek)
            ->when($unitId, fn ($q) => $q->where('unit_id', (int) $unitId))
            ->whereHas('staff', fn ($q) => $q->where('is_active', true))
            ->orderBy('start_time')
            ->get()
            ->map(function (DoctorSchedule $sched) use ($date, $quotaService) {
                $avail = $quotaService->computeAvailability($sched, $date);

                return [
                    ...$sched->toArray(),
                    ...$avail,
                    'remaining_quota' => $avail['available_walkin_slots'],
                ];
            });

        $payload = ['practicing_doctors' => $schedules];

        if ($request->boolean('all_days')) {
            $payload['all_schedules'] = DoctorSchedule::with(['staff', 'unit', 'room', 'shift'])
                ->where('is_active', true)
                ->whereHas('staff', fn ($q) => $q->where('is_active', true))
                ->orderBy('day_of_week')
                ->orderBy('start_time')
                ->get();
        }

        return response()->json($payload);
    }

    public function checkIn(Request $request): JsonResponse
    {
        $data = $request->validate([
            'staff_id' => ['required', 'exists:staff_profiles,id'],
            'shift_id' => ['nullable', 'exists:shifts,id'],
            'status' => ['sometimes', Rule::in(['present', 'late', 'leave', 'sick', 'off'])],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $today = now()->toDateString();
        $attendance = StaffAttendance::updateOrCreate(
            ['staff_id' => $data['staff_id'], 'attendance_date' => $today],
            [
                'shift_id' => $data['shift_id'] ?? null,
                'check_in_at' => in_array($data['status'] ?? 'present', ['present', 'late'], true) ? now() : null,
                'status' => $data['status'] ?? 'present',
                'note' => $data['note'] ?? null,
                'recorded_by' => $request->user()->id,
            ]
        )->load(['staff.unit', 'shift']);

        return response()->json(['attendance' => $attendance], 201);
    }

    public function checkOut(Request $request, StaffAttendance $attendance): JsonResponse
    {
        $attendance->update([
            'check_out_at' => now(),
            'recorded_by' => $request->user()->id,
        ]);

        return response()->json(['attendance' => $attendance->fresh(['staff.unit', 'shift'])]);
    }

    public function storeUser(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:160', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', 'string', Rule::in(HospitalRbac::roleNames())],
        ]);

        $user = User::create([
            ...$data,
            'is_active' => true,
        ]);

        return response()->json(['user' => $user], 201);
    }
}
