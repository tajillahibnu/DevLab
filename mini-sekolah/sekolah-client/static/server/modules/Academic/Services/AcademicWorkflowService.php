<?php

namespace Modules\Academic\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Classroom;
use Modules\Academic\Models\ClassSession;
use Modules\Academic\Models\CounselingNote;
use Modules\Academic\Models\Student;
use Modules\Academic\Models\StudentAssessment;
use Modules\Academic\Models\StudentEnrollment;
use Modules\License\Services\LicenseService;

class AcademicWorkflowService
{
    public function __construct(
        private readonly LicenseService $licenseService,
        private readonly AcademicAuditService $audit,
    ) {}

    public function activeYear(): AcademicYear
    {
        return AcademicYear::where('is_active', true)->latest('id')->first()
            ?? AcademicYear::firstOrCreate(
                ['code' => '2026/2027-GANJIL'],
                ['name' => 'Tahun Ajaran 2026/2027 Ganjil', 'semester' => 'ganjil', 'is_active' => true]
            );
    }

    public function enrollStudent(Student $student, Classroom $classroom, ?User $actor = null): StudentEnrollment
    {
        return DB::transaction(function () use ($student, $classroom, $actor): StudentEnrollment {
            $enrollment = StudentEnrollment::updateOrCreate(
                ['student_id' => $student->id, 'academic_year_id' => $classroom->academic_year_id],
                ['classroom_id' => $classroom->id, 'status' => 'active', 'enrolled_at' => now()]
            );

            $this->audit->record(
                $actor,
                'student.enrolled',
                'StudentEnrollment',
                $enrollment->id,
                "Menempatkan {$student->name} ({$student->nisn}) ke kelas {$classroom->name}"
            );

            return $enrollment->load(['student', 'classroom', 'academicYear']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{assessment: StudentAssessment, license_usage: array<string, mixed>|null}
     */
    public function recordAssessment(array $data, ?User $actor = null): array
    {
        $result = DB::transaction(function () use ($data, $actor): array {
            $student = Student::findOrFail($data['student_id']);
            $classroom = Classroom::findOrFail($data['classroom_id']);
            $setting = $this->licenseService->currentSetting();

            $finalize = (bool) ($data['is_finalized'] ?? false);
            if ($finalize && $setting->require_counseling_clearance_for_rapor) {
                $unresolvedViolations = CounselingNote::where('student_id', $student->id)
                    ->where('category', 'pelanggaran')
                    ->where('parent_notified', false)
                    ->exists();
                if ($unresolvedViolations) {
                    throw ValidationException::withMessages([
                        'is_finalized' => ['Siswa memiliki catatan pelanggaran BK yang belum dikonfirmasi ke wali murid.'],
                    ]);
                }
            }

            $score = (float) $data['score'];
            $predicate = $data['predicate'] ?? $this->computePredicate($score);
            $code = 'NIL-' . now()->format('Ymd') . '-' . Str::upper(Str::random(6));

            $assessment = StudentAssessment::updateOrCreate(
                [
                    'student_id' => $student->id,
                    'classroom_id' => $classroom->id,
                    'subject_id' => $data['subject_id'],
                    'academic_year_id' => $classroom->academic_year_id,
                    'assessment_type' => $data['assessment_type'],
                ],
                [
                    'assessment_code' => $code,
                    'teacher_staff_id' => $data['teacher_staff_id'] ?? null,
                    'score' => $score,
                    'predicate' => $predicate,
                    'teacher_note' => $data['teacher_note'] ?? null,
                    'is_finalized' => $finalize,
                    'finalized_at' => $finalize ? now() : null,
                ]
            );

            $this->audit->record(
                $actor,
                $finalize ? 'assessment.finalized' : 'assessment.saved',
                'StudentAssessment',
                $assessment->id,
                "Menyimpan nilai {$assessment->assessment_type} {$student->name} ({$score} / {$predicate})"
            );

            return ['assessment' => $assessment, 'finalize' => $finalize, 'student_nisn' => $student->nisn];
        });

        $licenseUsage = null;
        if ($result['finalize']) {
            // Idempotent usage deduction per academic year + student rapor/assessment cycle
            $refCode = sprintf('RPT-%d-%d', $result['assessment']->academic_year_id, $result['assessment']->student_id);
            $licenseUsage = $this->licenseService->consumeUsageForReference(
                $refCode,
                "Finalisasi nilai {$result['assessment']->assessment_type} siswa NISN {$result['student_nisn']}"
            );
        }

        return [
            'assessment' => $result['assessment']->load(['student', 'classroom', 'subject', 'academicYear', 'teacher']),
            'license_usage' => $licenseUsage,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveClassSession(array $data, ?User $actor = null): ClassSession
    {
        $classroom = Classroom::findOrFail($data['classroom_id']);
        $session = ClassSession::create([
            'session_code' => 'KBM-' . now()->format('Ymd') . '-' . Str::upper(Str::random(5)),
            'classroom_id' => $classroom->id,
            'subject_id' => $data['subject_id'],
            'teacher_staff_id' => $data['teacher_staff_id'] ?? null,
            'academic_year_id' => $classroom->academic_year_id,
            'session_date' => $data['session_date'] ?? today()->format('Y-m-d'),
            'topic' => $data['topic'],
            'notes' => $data['notes'] ?? null,
            'status' => $data['status'] ?? 'completed',
            'attendance_summary' => $data['attendance_summary'] ?? ['hadir' => 30, 'izin' => 0, 'sakit' => 0, 'alpha' => 0],
            'finalized_at' => ($data['status'] ?? 'completed') === 'completed' ? now() : null,
        ]);

        $this->audit->record(
            $actor,
            'class_session.saved',
            'ClassSession',
            $session->id,
            "Mencatat KBM {$session->session_code}: {$session->topic}"
        );

        return $session->load(['classroom', 'subject', 'teacher', 'academicYear']);
    }

    private function computePredicate(float $score): string
    {
        if ($score >= 90) {
            return 'A';
        }
        if ($score >= 80) {
            return 'B';
        }
        if ($score >= 70) {
            return 'C';
        }

        return 'D';
    }
}
