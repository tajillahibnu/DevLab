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
use Modules\Academic\Models\ExamQuestion;
use Modules\Academic\Models\OnlineExam;
use Modules\Academic\Models\SchoolServiceCatalog;
use Modules\Academic\Models\Student;
use Modules\Academic\Models\StudentAssessment;
use Modules\Academic\Models\Subject;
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
            ->withCount('questions')
            ->where('is_active', true)
            ->orderByDesc('id')
            ->get(['id', 'exam_code', 'title', 'subject_id', 'classroom_id', 'duration_minutes', 'notes']);

        return response()->json([
            'school' => [
                'name' => $setting->school_name,
                'npsn' => $setting->npsn,
            ],
            'exams' => $exams,
        ]);
    }

    public function examLogin(Request $request): JsonResponse
    {
        $data = $request->validate([
            'identifier' => ['required', 'string', 'max:32'],
            'birth_date' => ['required', 'date'],
            'token_code' => ['required', 'string', 'max:24'],
        ]);

        $id = trim($data['identifier']);
        $student = Student::with('enrollments.classroom')
            ->where('status', 'active')
            ->where(fn ($q) => $q->where('nisn', $id)->orWhere('nis', $id))
            ->first();

        if (! $student) {
            throw ValidationException::withMessages([
                'identifier' => ['NISN atau NIS siswa tidak ditemukan atau tidak aktif.'],
            ]);
        }

        if ($student->birth_date && $student->birth_date->format('Y-m-d') !== $data['birth_date']) {
            throw ValidationException::withMessages([
                'birth_date' => ['Tanggal lahir tidak cocok dengan data siswa.'],
            ]);
        }

        $token = Str::upper(trim($data['token_code']));
        $exam = OnlineExam::with(['subject', 'classroom', 'questions'])
            ->where('is_active', true)
            ->whereRaw('UPPER(token_code) = ?', [$token])
            ->first();

        if (! $exam) {
            throw ValidationException::withMessages([
                'token_code' => ['Token ujian tidak valid atau sesi ujian belum dibuka.'],
            ]);
        }

        if ($exam->questions->isEmpty()) {
            throw ValidationException::withMessages([
                'token_code' => ['Ujian ini belum memiliki butir soal.'],
            ]);
        }

        $attempt = ExamAttempt::firstOrCreate(
            ['online_exam_id' => $exam->id, 'student_id' => $student->id],
            [
                'attempt_code' => 'EXM-' . now()->format('Ymd') . '-' . Str::upper(Str::random(6)),
                'started_at' => now(),
                'answers' => [],
                'total_questions' => $exam->questions->count(),
                'status' => 'in_progress',
            ]
        );

        $elapsedSeconds = max(0, (int) now()->diffInSeconds($attempt->started_at, true));
        $totalSeconds = ((int) $exam->duration_minutes) * 60;
        $remainingSeconds = max(0, $totalSeconds - $elapsedSeconds);

        return response()->json([
            'attempt' => $attempt,
            'remaining_seconds' => $attempt->status === 'submitted' ? 0 : $remainingSeconds,
            'student' => [
                'id' => $student->id,
                'nisn' => $student->nisn,
                'nis' => $student->nis,
                'name' => $student->name,
                'classroom' => $student->enrollments->first()?->classroom?->name ?? "Tingkat {$student->grade_level}",
            ],
            'exam' => [
                'id' => $exam->id,
                'exam_code' => $exam->exam_code,
                'title' => $exam->title,
                'duration_minutes' => $exam->duration_minutes,
                'subject' => $exam->subject,
                'classroom' => $exam->classroom,
                'notes' => $exam->notes,
                'questions' => $exam->questions->map(fn (ExamQuestion $q) => [
                    'id' => $q->id,
                    'order_num' => $q->order_num,
                    'question_text' => $q->question_text,
                    'option_a' => $q->option_a,
                    'option_b' => $q->option_b,
                    'option_c' => $q->option_c,
                    'option_d' => $q->option_d,
                    'points' => $q->points,
                ])->values(),
            ],
        ]);
    }

    public function saveExamAnswer(Request $request, string $attemptCode): JsonResponse
    {
        $data = $request->validate([
            'question_id' => ['required', 'integer'],
            'selected_option' => ['required', Rule::in(['A', 'B', 'C', 'D'])],
        ]);

        $attempt = ExamAttempt::where('attempt_code', $attemptCode)->firstOrFail();
        if ($attempt->status === 'submitted') {
            throw ValidationException::withMessages(['status' => ['Ujian sudah dikumpulkan dan tidak dapat diubah.']]);
        }

        $answers = $attempt->answers ?? [];
        $answers[(string) $data['question_id']] = $data['selected_option'];
        $attempt->update(['answers' => $answers]);

        return response()->json([
            'attempt_code' => $attempt->attempt_code,
            'answers' => $attempt->fresh()->answers,
        ]);
    }

    public function submitExam(Request $request, string $attemptCode): JsonResponse
    {
        $data = $request->validate([
            'answers' => ['nullable', 'array'],
        ]);

        $attempt = DB::transaction(function () use ($attemptCode, $data): ExamAttempt {
            /** @var ExamAttempt $locked */
            $locked = ExamAttempt::with('exam.questions')->where('attempt_code', $attemptCode)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'submitted') {
                return $locked;
            }

            $mergedAnswers = $locked->answers ?? [];
            if (! empty($data['answers']) && is_array($data['answers'])) {
                foreach ($data['answers'] as $qId => $opt) {
                    if (in_array($opt, ['A', 'B', 'C', 'D'], true)) {
                        $mergedAnswers[(string) $qId] = $opt;
                    }
                }
            }

            $questions = $locked->exam->questions;
            $totalPoints = 0;
            $earnedPoints = 0;
            $correctCount = 0;

            foreach ($questions as $q) {
                $pts = max(1, (int) $q->points);
                $totalPoints += $pts;
                $chosen = $mergedAnswers[(string) $q->id] ?? null;
                if ($chosen !== null && strtoupper((string) $chosen) === strtoupper((string) $q->correct_option)) {
                    $earnedPoints += $pts;
                    $correctCount++;
                }
            }

            $finalScore = $totalPoints > 0 ? round(($earnedPoints / $totalPoints) * 100, 2) : 0;

            $locked->update([
                'answers' => $mergedAnswers,
                'correct_count' => $correctCount,
                'total_questions' => $questions->count(),
                'score' => $finalScore,
                'submitted_at' => now(),
                'status' => 'submitted',
            ]);

            // Sync exam score into Academic StudentAssessment ('uas') if classroom is configured
            $exam = $locked->exam;
            if ($exam->classroom_id) {
                $predicate = $finalScore >= 90 ? 'A' : ($finalScore >= 80 ? 'B' : ($finalScore >= 70 ? 'C' : 'D'));
                StudentAssessment::updateOrCreate(
                    [
                        'student_id' => $locked->student_id,
                        'classroom_id' => $exam->classroom_id,
                        'subject_id' => $exam->subject_id,
                        'academic_year_id' => $exam->academic_year_id,
                        'assessment_type' => 'uas',
                    ],
                    [
                        'assessment_code' => $locked->attempt_code,
                        'score' => $finalScore,
                        'predicate' => $predicate,
                        'teacher_note' => "Nilai otomatis Ujian Online ({$exam->exam_code})",
                        'is_finalized' => false,
                    ]
                );
            }

            return $locked->fresh(['exam.subject', 'student']);
        });

        return response()->json([
            'attempt' => $attempt,
            'kkm_score' => $attempt->exam?->subject?->kkm_score ?? 75,
            'passed' => ((float) $attempt->score) >= ($attempt->exam?->subject?->kkm_score ?? 75),
        ]);
    }
}
