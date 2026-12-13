<?php

namespace Modules\Academic\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Classroom;
use Modules\Academic\Models\ExamAttempt;
use Modules\Academic\Models\OnlineExam;
use Modules\Academic\Models\SchoolServiceCatalog;
use Modules\Academic\Models\Student;
use Modules\Academic\Models\Subject;
use Modules\Academic\Services\ExamService;
use Modules\Hris\Models\Room;
use Modules\Hris\Models\StaffProfile;
use Modules\Hris\Models\Unit;
use Modules\Inventory\Models\Item;
use Modules\License\Services\LicenseService;
use Modules\Queue\Models\QueueChannel;
use Modules\Queue\Models\Reservation;

class PublicPortalController extends Controller
{
    public function schoolProfile(LicenseService $licenseService): JsonResponse
    {
        $setting = $licenseService->currentSetting();
        $activeYear = AcademicYear::where('is_active', true)->latest('id')->first();

        return response()->json([
            'school' => [
                'name' => $setting->school_name,
                'npsn' => $setting->npsn,
                'academic_year' => $activeYear?->name ?? 'Tahun Ajaran 2026/2027',
                'semester' => $activeYear?->semester ?? 'ganjil',
                'tagline' => 'Sekolah Unggul Berkarakter, Cerdas Digital, dan Siap Masa Depan',
                'vision' => 'Mewujudkan generasi pembelajar yang berakhlak mulia, menguasai literasi sains dan teknologi, serta berdaya saing global.',
                'missions' => [
                    'Menyelenggarakan pembelajaran aktif berbasis kurikulum merdeka dan proyek kolaboratif.',
                    'Mengintegrasikan teknologi informasi dalam layanan akademik, ujian berbasis komputer, dan administrasi sekolah.',
                    'Membina bakat siswa melalui kegiatan ekstrakurikuler, riset, dan pembinaan karakter.',
                ],
            ],
            'stats' => [
                'students_total' => Student::where('status', 'active')->count(),
                'teachers_total' => StaffProfile::where('is_active', true)->count(),
                'classrooms_total' => Classroom::where('is_active', true)->count(),
                'units_total' => Unit::where('is_active', true)->count(),
                'library_items_total' => Item::where('is_active', true)->sum('stock_qty'),
            ],
            'units' => Unit::where('is_active', true)->orderBy('code')->get(['id', 'code', 'name', 'unit_type', 'floor_label']),
            'subjects' => Subject::where('is_active', true)->orderBy('category')->orderBy('name')->get(['id', 'code', 'name', 'category', 'credit_hours', 'kkm_score']),
            'teachers' => StaffProfile::with('unit:id,name')
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'unit_id', 'name', 'profession', 'specialization', 'employment_type']),
            'rooms' => Room::with('unit:id,name')
                ->where('is_active', true)
                ->orderBy('floor_label')
                ->orderBy('code')
                ->get(['id', 'unit_id', 'code', 'name', 'room_type', 'floor_label', 'capacity']),
            'services' => SchoolServiceCatalog::where('is_active', true)->orderBy('category')->get(['id', 'code', 'name', 'category', 'fee_idr']),
            'channels' => class_exists(QueueChannel::class)
                ? QueueChannel::where('is_active', true)->orderBy('prefix')->get(['id', 'code', 'name', 'category', 'prefix'])
                : [],
        ]);
    }

    public function ppdbInquiry(Request $request): JsonResponse
    {
        $data = $request->validate([
            'queue_channel_id' => ['nullable', 'integer'],
            'visitor_name' => ['required', 'string', 'max:160'],
            'visitor_phone' => ['required', 'string', 'max:40'],
            'reserved_date' => ['required', 'date'],
            'slot_time' => ['nullable', 'string', 'max:24'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        if (! class_exists(Reservation::class)) {
            return response()->json(['message' => 'Modul antrean PPDB belum aktif.'], 422);
        }

        $ppdbChannel = ! empty($data['queue_channel_id'])
            ? QueueChannel::find($data['queue_channel_id'])
            : QueueChannel::where('category', 'ppdb')->first();

        $reservation = Reservation::create([
            'reservation_code' => 'PPDB-' . now()->format('Ymd') . '-' . Str::upper(Str::random(5)),
            'queue_channel_id' => $ppdbChannel?->id,
            'unit_id' => $ppdbChannel?->unit_id,
            'visitor_name' => $data['visitor_name'],
            'visitor_phone' => $data['visitor_phone'],
            'reserved_date' => $data['reserved_date'],
            'slot_time' => $data['slot_time'] ?? '09:00',
            'status' => 'booked',
            'notes' => $data['notes'] ?? 'Pendaftaran kunjungan / informasi PPDB dari Website Profil Sekolah',
        ]);

        return response()->json(['reservation' => $reservation], 201);
    }

    public function exams(LicenseService $licenseService): JsonResponse
    {
        $setting = $licenseService->currentSetting();
        $exams = OnlineExam::with(['subject:id,code,name,kkm_score', 'classroom:id,code,name'])
            ->withCount('items')
            ->where('is_active', true)
            ->orderByDesc('id')
            ->get([
                'id',
                'exam_code',
                'title',
                'target_level',
                'grade_label',
                'subject_id',
                'classroom_id',
                'assessment_type',
                'timing_mode',
                'duration_minutes',
                'default_question_seconds',
                'token_code',
                'notes',
            ]);

        return response()->json([
            'school' => [
                'name' => $setting->school_name,
                'npsn' => $setting->npsn,
            ],
            'exams' => $exams,
        ]);
    }

    public function examLookup(Request $request): JsonResponse
    {
        $token = Str::upper(trim((string) $request->query('token', '')));
        if ($token === '') {
            return response()->json(['exam' => null]);
        }

        $exam = OnlineExam::with(['subject:id,code,name,kkm_score', 'classroom:id,code,name'])
            ->withCount('items')
            ->where('is_active', true)
            ->whereRaw('UPPER(token_code) = ?', [$token])
            ->first([
                'id',
                'exam_code',
                'title',
                'target_level',
                'grade_label',
                'subject_id',
                'classroom_id',
                'assessment_type',
                'timing_mode',
                'duration_minutes',
                'default_question_seconds',
                'allow_anonymous_nisn',
                'token_code',
            ]);

        return response()->json(['exam' => $exam]);
    }

    public function examLogin(Request $request, ExamService $examService): JsonResponse
    {
        $data = $request->validate([
            'token_code' => ['required', 'string', 'max:24'],
            'student_name' => ['required_without:identifier', 'nullable', 'string', 'max:160'],
            'nisn' => ['nullable', 'string', 'max:32'],
            // Backward-compatible fields for SMP / identity-based login
            'identifier' => ['nullable', 'string', 'max:32'],
            'birth_date' => ['nullable', 'date'],
        ]);

        $token = Str::upper(trim($data['token_code']));
        $exam = OnlineExam::with(['subject', 'classroom', 'items.question'])
            ->where('is_active', true)
            ->whereRaw('UPPER(token_code) = ?', [$token])
            ->first();

        if (! $exam) {
            throw ValidationException::withMessages([
                'token_code' => ['Token ujian tidak valid atau sesi ujian belum dibuka.'],
            ]);
        }

        if ($exam->items->isEmpty()) {
            throw ValidationException::withMessages([
                'token_code' => ['Ujian ini belum memiliki butir soal.'],
            ]);
        }

        $nisnInput = trim((string) ($data['nisn'] ?? $data['identifier'] ?? ''));
        $student = null;

        if ($nisnInput !== '') {
            $student = Student::with('enrollments.classroom')
                ->where('status', 'active')
                ->where(fn ($q) => $q->where('nisn', $nisnInput)->orWhere('nis', $nisnInput))
                ->first();

            if (! $student) {
                throw ValidationException::withMessages([
                    'nisn' => ['NISN tidak ditemukan di data siswa aktif. Periksa kembali atau kosongkan NISN.'],
                ]);
            }

            if (! empty($data['birth_date']) && $student->birth_date && $student->birth_date->format('Y-m-d') !== $data['birth_date']) {
                throw ValidationException::withMessages([
                    'birth_date' => ['Tanggal lahir tidak cocok dengan data siswa.'],
                ]);
            }
        } elseif (! $exam->allow_anonymous_nisn) {
            throw ValidationException::withMessages([
                'nisn' => ['Ujian ini mewajibkan pengisian NISN atau NIS siswa.'],
            ]);
        }

        $participantName = trim((string) ($data['student_name'] ?? $student?->name ?? ''));
        if ($participantName === '') {
            throw ValidationException::withMessages([
                'student_name' => ['Nama siswa wajib diisi.'],
            ]);
        }

        return response()->json($examService->startOrResumeAttempt($exam, $student, $participantName, $nisnInput ?: null));
    }

    public function saveExamAnswer(Request $request, string $attemptCode, ExamService $examService): JsonResponse
    {
        $data = $request->validate([
            'item_id' => ['required', 'integer'],
            'answer_payload' => ['required', 'array'],
        ]);

        $attempt = ExamAttempt::where('attempt_code', $attemptCode)->firstOrFail();

        return response()->json($examService->saveAnswer($attempt, (int) $data['item_id'], $data['answer_payload']));
    }

    public function advanceExamQuestion(Request $request, string $attemptCode, ExamService $examService): JsonResponse
    {
        $data = $request->validate([
            'expired' => ['sometimes', 'boolean'],
        ]);

        $attempt = ExamAttempt::where('attempt_code', $attemptCode)->firstOrFail();

        return response()->json($examService->advanceQuestion($attempt, (bool) ($data['expired'] ?? false)));
    }

    public function submitExam(Request $request, string $attemptCode, ExamService $examService): JsonResponse
    {
        $data = $request->validate([
            'answers' => ['nullable', 'array'],
        ]);

        $attempt = ExamAttempt::where('attempt_code', $attemptCode)->firstOrFail();

        return response()->json($examService->finalizeAttempt($attempt, $data['answers'] ?? null));
    }

    public function examLeaderboard(string $attemptCode, ExamService $examService): JsonResponse
    {
        $attempt = ExamAttempt::with('exam')->where('attempt_code', $attemptCode)->firstOrFail();

        return response()->json([
            'leaderboard' => $examService->buildLeaderboard($attempt->exam, $attempt->attempt_code),
        ]);
    }
}
