<?php

namespace Modules\Hris\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Auth\Support\SchoolRbac;
use Modules\Hris\Models\Room;
use Modules\Hris\Models\Shift;
use Modules\Hris\Models\StaffAttendance;
use Modules\Hris\Models\StaffProfile;
use Modules\Hris\Models\TeachingSchedule;
use Modules\Hris\Models\Unit;
use Modules\License\Services\LicenseService;
use Modules\Queue\Models\QueueChannel;
use Modules\Template\Models\Role;
use Modules\Template\Services\RbacSyncService;

class HrisController extends Controller
{
    public function overview(LicenseService $licenseService): JsonResponse
    {
        $todayIso = now()->dayOfWeekIso;
        $setting = $licenseService->currentSetting();

        return response()->json([
            'school' => [
                'school_name' => $setting->school_name,
                'npsn' => $setting->npsn,
                'installation_uid' => $setting->installation_uid,
            ],
            'units' => Unit::withCount('rooms')->orderBy('code')->get(),
            'rooms' => Room::with('unit')->orderBy('floor_label')->orderBy('code')->get(),
            'queue_channels' => class_exists(QueueChannel::class) ? QueueChannel::with('unit')->orderBy('prefix')->get() : [],
            'staff' => StaffProfile::with(['unit', 'user:id,name,email,role'])->orderBy('name')->get(),
            'shifts' => Shift::orderBy('start_time')->get(),
            'schedules' => TeachingSchedule::with(['staff', 'unit', 'room', 'shift'])
                ->orderBy('day_of_week')
                ->orderBy('start_time')
                ->get(),
            'teaching_today' => TeachingSchedule::with(['staff', 'unit', 'room', 'shift'])
                ->where('day_of_week', $todayIso)
                ->where('is_active', true)
                ->orderBy('start_time')
                ->get(),
            'attendances' => StaffAttendance::with(['staff', 'shift'])
                ->whereDate('attendance_date', today())
                ->orderByDesc('id')
                ->get(),
            'roles' => SchoolRbac::roles(),
        ]);
    }

    public function teachingToday(): JsonResponse
    {
        $todayIso = now()->dayOfWeekIso;

        return response()->json([
            'schedules' => TeachingSchedule::with(['staff', 'unit', 'room'])
                ->where('day_of_week', $todayIso)
                ->where('is_active', true)
                ->orderBy('start_time')
                ->get(),
        ]);
    }

    public function updateSchool(Request $request, LicenseService $licenseService): JsonResponse
    {
        $data = $request->validate([
            'school_name' => ['required', 'string', 'max:160'],
            'npsn' => ['nullable', 'string', 'max:20'],
        ]);

        $setting = $licenseService->currentSetting();
        $setting->update($data);

        return response()->json([
            'school' => [
                'school_name' => $setting->school_name,
                'npsn' => $setting->npsn,
                'installation_uid' => $setting->installation_uid,
            ],
        ]);
    }

    public function storeUnit(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:24', 'unique:units,code'],
            'name' => ['required', 'string', 'max:120'],
            'unit_type' => ['required', Rule::in(['jurusan', 'jenjang', 'tata_usaha', 'layanan_khusus'])],
            'queue_prefix' => ['required', 'string', 'max:8'],
            'floor_label' => ['nullable', 'string', 'max:40'],
        ]);

        return response()->json(['unit' => Unit::create($data)], 201);
    }

    public function updateUnit(Request $request, Unit $unit): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'unit_type' => ['sometimes', Rule::in(['jurusan', 'jenjang', 'tata_usaha', 'layanan_khusus'])],
            'queue_prefix' => ['sometimes', 'string', 'max:8'],
            'floor_label' => ['nullable', 'string', 'max:40'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $unit->update($data);

        return response()->json(['unit' => $unit->fresh()]);
    }

    public function storeRoom(Request $request): JsonResponse
    {
        $data = $request->validate([
            'unit_id' => ['nullable', 'exists:units,id'],
            'code' => ['required', 'string', 'max:24', 'unique:rooms,code'],
            'name' => ['required', 'string', 'max:120'],
            'room_type' => ['required', Rule::in(['kelas', 'lab', 'kantor_guru', 'perpustakaan', 'tu'])],
            'floor_label' => ['required', 'string', 'max:40'],
            'capacity' => ['required', 'integer', 'min:1'],
            'map_x' => ['nullable', 'integer', 'min:0', 'max:100'],
            'map_y' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);

        return response()->json(['room' => Room::create($data)->load('unit')], 201);
    }

    public function storeQueueChannel(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:24', 'unique:queue_channels,code'],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::in(['general', 'ppdb', 'akademik', 'keuangan'])],
            'prefix' => ['required', 'string', 'max:8'],
            'unit_id' => ['nullable', 'exists:units,id'],
            'requires_student_verification' => ['boolean'],
        ]);

        return response()->json(['channel' => QueueChannel::create($data)->load('unit')], 201);
    }

    public function storeStaff(Request $request): JsonResponse
    {
        $data = $request->validate([
            'unit_id' => ['nullable', 'exists:units,id'],
            'employee_code' => ['required', 'string', 'max:32', 'unique:staff_profiles,employee_code'],
            'nik' => ['nullable', 'string', 'max:24'],
            'nuptk' => ['nullable', 'string', 'max:24'],
            'name' => ['required', 'string', 'max:160'],
            'profession' => ['required', Rule::in(['guru', 'wali_kelas', 'bk', 'tu', 'pustakawan', 'bendahara', 'kepala_sekolah'])],
            'specialization' => ['nullable', 'string', 'max:120'],
            'employment_type' => ['required', Rule::in(['pns', 'pppk', 'tetap', 'honorer'])],
            'sertifikasi_number' => ['nullable', 'string', 'max:64'],
            'sertifikasi_status' => ['sometimes', Rule::in(['valid', 'expiring_soon', 'expired', 'none'])],
            'sertifikasi_expires_at' => ['nullable', 'date'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:160'],
        ]);

        return response()->json(['staff' => StaffProfile::create($data)->load('unit')], 201);
    }

    public function updateStaff(Request $request, StaffProfile $staff): JsonResponse
    {
        $data = $request->validate([
            'unit_id' => ['nullable', 'exists:units,id'],
            'nik' => ['nullable', 'string', 'max:24'],
            'nuptk' => ['nullable', 'string', 'max:24'],
            'name' => ['sometimes', 'string', 'max:160'],
            'profession' => ['sometimes', Rule::in(['guru', 'wali_kelas', 'bk', 'tu', 'pustakawan', 'bendahara', 'kepala_sekolah'])],
            'specialization' => ['nullable', 'string', 'max:120'],
            'employment_type' => ['sometimes', Rule::in(['pns', 'pppk', 'tetap', 'honorer'])],
            'sertifikasi_number' => ['nullable', 'string', 'max:64'],
            'sertifikasi_status' => ['sometimes', Rule::in(['valid', 'expiring_soon', 'expired', 'none'])],
            'sertifikasi_expires_at' => ['nullable', 'date'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:160'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $staff->update($data);

        return response()->json(['staff' => $staff->fresh()->load('unit')]);
    }

    public function destroyStaff(StaffProfile $staff): JsonResponse
    {
        $staff->delete();

        return response()->json(['ok' => true]);
    }

    public function bulkDestroyStaff(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:staff_profiles,id'],
        ]);

        StaffProfile::whereIn('id', $data['ids'])->delete();

        return response()->json(['ok' => true]);
    }

    public function storeShift(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:24', 'unique:shifts,code'],
            'name' => ['required', 'string', 'max:80'],
            'start_time' => ['required', 'string'],
            'end_time' => ['required', 'string'],
            'grace_minutes' => ['sometimes', 'integer', 'min:0', 'max:120'],
        ]);

        return response()->json(['shift' => Shift::create($data)], 201);
    }

    public function storeSchedule(Request $request): JsonResponse
    {
        $data = $request->validate([
            'staff_profile_id' => ['required', 'exists:staff_profiles,id'],
            'unit_id' => ['required', 'exists:units,id'],
            'room_id' => ['nullable', 'exists:rooms,id'],
            'shift_id' => ['nullable', 'exists:shifts,id'],
            'day_of_week' => ['required', 'integer', 'min:1', 'max:7'],
            'start_time' => ['required', 'string'],
            'end_time' => ['required', 'string'],
            'subject_name' => ['required', 'string', 'max:120'],
            'daily_quota' => ['sometimes', 'integer', 'min:1', 'max:200'],
        ]);

        $schedule = TeachingSchedule::create($data)->load(['staff', 'unit', 'room', 'shift']);

        return response()->json(['schedule' => $schedule], 201);
    }

    public function destroySchedule(TeachingSchedule $schedule): JsonResponse
    {
        $schedule->delete();

        return response()->json(['ok' => true]);
    }

    public function checkIn(Request $request): JsonResponse
    {
        $data = $request->validate([
            'staff_profile_id' => ['required', 'exists:staff_profiles,id'],
            'shift_id' => ['nullable', 'exists:shifts,id'],
            'status' => ['sometimes', Rule::in(['present', 'late', 'leave', 'absent'])],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $attendance = StaffAttendance::updateOrCreate(
            ['staff_profile_id' => $data['staff_profile_id'], 'attendance_date' => today()],
            [
                'shift_id' => $data['shift_id'] ?? null,
                'check_in_at' => now(),
                'status' => $data['status'] ?? 'present',
                'notes' => $data['notes'] ?? null,
            ]
        )->load(['staff', 'shift']);

        return response()->json(['attendance' => $attendance], 201);
    }

    public function checkOut(StaffAttendance $attendance): JsonResponse
    {
        $attendance->update(['check_out_at' => now()]);

        return response()->json(['attendance' => $attendance->fresh()->load(['staff', 'shift'])]);
    }

    public function storeUser(Request $request, RbacSyncService $rbac): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'username' => ['nullable', 'string', 'max:64', 'unique:users,username'],
            'email' => ['required', 'email', 'max:160', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', Rule::in(SchoolRbac::roleNames())],
            'staff_profile_id' => ['nullable', 'exists:staff_profiles,id'],
        ]);

        $username = filled($data['username'] ?? null)
            ? Str::lower(trim((string) $data['username']))
            : Str::before(Str::lower($data['email']), '@');
        if (User::where('username', $username)->exists()) {
            $username .= '_' . Str::lower(Str::random(4));
        }

        $roleModel = Role::where('slug', $data['role'])->first();

        $user = User::create([
            'name' => $data['name'],
            'username' => $username,
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'role' => $data['role'],
            'active_role_id' => $roleModel?->id,
            'is_active' => true,
        ]);

        $rbac->syncUserDefaultRole($user);

        if (! empty($data['staff_profile_id'])) {
            StaffProfile::whereKey($data['staff_profile_id'])->update(['user_id' => $user->id]);
        }

        return response()->json(['user' => $user], 201);
    }
}
