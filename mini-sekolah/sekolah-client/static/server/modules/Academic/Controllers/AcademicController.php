<?php

namespace Modules\Academic\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Classroom;
use Modules\Academic\Models\ClassSession;
use Modules\Academic\Models\CounselingNote;
use Modules\Academic\Models\ExamQuestion;
use Modules\Academic\Models\OnlineExam;
use Modules\Academic\Models\Student;
use Modules\Academic\Models\StudentAssessment;
use Modules\Academic\Models\Subject;
use Modules\Academic\Services\AcademicAuditService;
use Modules\Academic\Services\AcademicWorkflowService;
use Modules\License\Services\LicenseService;

class AcademicController extends Controller
{
    public function students(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $query = Student::with(['fundingSource', 'enrollments.classroom'])->orderBy('name');

        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('nisn', 'like', "%{$q}%")
                    ->orWhere('nis', 'like', "%{$q}%")
                    ->orWhere('name', 'like', "%{$q}%")
                    ->orWhere('guardian_name', 'like', "%{$q}%");
            });
        }

        return response()->json([
            'students' => $query->get(),
            'academic_years' => AcademicYear::orderByDesc('is_active')->orderByDesc('id')->get(),
            'classrooms' => Classroom::with(['academicYear', 'unit', 'room', 'homeroomStaff'])->orderBy('grade_level')->orderBy('name')->get(),
        ]);
    }

    public function storeStudent(Request $request, AcademicAuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'nisn' => ['required', 'string', 'max:24', 'unique:students,nisn'],
            'nis' => ['nullable', 'string', 'max:24', 'unique:students,nis'],
            'nik' => ['nullable', 'string', 'max:24'],
            'name' => ['required', 'string', 'max:160'],
            'birth_date' => ['nullable', 'date'],
            'gender' => ['required', Rule::in(['L', 'P'])],
            'grade_level' => ['required', 'string', 'max:16'],
            'guardian_name' => ['nullable', 'string', 'max:160'],
            'guardian_phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:500'],
            'funding_source_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $student = Student::create($data);
        $audit->record($request->user(), 'student.created', 'Student', $student->id, "Mendaftarkan siswa {$student->name} ({$student->nisn})");

        return response()->json(['student' => $student->load(['fundingSource', 'enrollments.classroom'])], 201);
    }

    public function updateStudent(Request $request, Student $student, AcademicAuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'nis' => ['nullable', 'string', 'max:24', Rule::unique('students', 'nis')->ignore($student->id)],
            'nik' => ['nullable', 'string', 'max:24'],
            'name' => ['sometimes', 'string', 'max:160'],
            'birth_date' => ['nullable', 'date'],
            'gender' => ['sometimes', Rule::in(['L', 'P'])],
            'grade_level' => ['sometimes', 'string', 'max:16'],
            'guardian_name' => ['nullable', 'string', 'max:160'],
            'guardian_phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:500'],
            'funding_source_id' => ['nullable', 'integer'],
            'status' => ['sometimes', Rule::in(['active', 'graduated', 'transferred'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $student->update($data);
        $audit->record($request->user(), 'student.updated', 'Student', $student->id, "Memperbarui data siswa {$student->name}");

        return response()->json(['student' => $student->fresh()->load(['fundingSource', 'enrollments.classroom'])]);
    }

    public function destroyStudent(Request $request, Student $student, AcademicAuditService $audit): JsonResponse
    {
        $name = $student->name;
        $id = $student->id;
        $student->delete();
        $audit->record($request->user(), 'student.deleted', 'Student', $id, "Menghapus data siswa {$name}");

        return response()->json(['ok' => true]);
    }

    public function overview(LicenseService $licenseService): JsonResponse
    {
        return response()->json([
            'academic_years' => AcademicYear::orderByDesc('is_active')->orderByDesc('id')->get(),
            'classrooms' => Classroom::with(['academicYear', 'unit', 'room', 'homeroomStaff'])
                ->withCount('enrollments')
                ->orderBy('grade_level')
                ->orderBy('name')
                ->get(),
            'subjects' => Subject::orderBy('code')->get(),
            'sessions' => ClassSession::with(['classroom', 'subject', 'teacher'])
                ->orderByDesc('id')
                ->limit(100)
                ->get(),
            'assessments' => StudentAssessment::with(['student', 'classroom', 'subject', 'teacher'])
                ->orderByDesc('id')
                ->limit(150)
                ->get(),
            'counseling_notes' => CounselingNote::with(['student', 'counselor'])
                ->orderByDesc('id')
                ->limit(100)
                ->get(),
            'print_eligibility' => $licenseService->evaluatePrintEligibility(),
        ]);
    }

    public function storeClassroom(Request $request, AcademicWorkflowService $workflow): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'unique:classrooms,code'],
            'name' => ['required', 'string', 'max:80'],
            'grade_level' => ['required', 'string', 'max:16'],
            'unit_id' => ['nullable', 'integer'],
            'room_id' => ['nullable', 'integer'],
            'homeroom_staff_id' => ['nullable', 'integer'],
            'academic_year_id' => ['nullable', 'exists:academic_years,id'],
            'capacity' => ['sometimes', 'integer', 'min:1', 'max:80'],
        ]);

        $data['academic_year_id'] ??= $workflow->activeYear()->id;
        $classroom = Classroom::create($data)->load(['academicYear', 'unit', 'room', 'homeroomStaff']);

        return response()->json(['classroom' => $classroom], 201);
    }

    public function enrollStudent(Request $request, AcademicWorkflowService $workflow): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'exists:students,id'],
            'classroom_id' => ['required', 'exists:classrooms,id'],
        ]);

        $enrollment = $workflow->enrollStudent(
            Student::findOrFail($data['student_id']),
            Classroom::findOrFail($data['classroom_id']),
            $request->user()
        );

        return response()->json(['enrollment' => $enrollment], 201);
    }

    public function storeSubject(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:24', 'unique:subjects,code'],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::in(['wajib', 'peminatan', 'muatan_lokal', 'ekstrakurikuler'])],
            'credit_hours' => ['sometimes', 'integer', 'min:1', 'max:12'],
            'kkm_score' => ['sometimes', 'integer', 'min:50', 'max:100'],
        ]);

        return response()->json(['subject' => Subject::create($data)], 201);
    }

    public function storeClassSession(Request $request, AcademicWorkflowService $workflow): JsonResponse
    {
        $data = $request->validate([
            'classroom_id' => ['required', 'exists:classrooms,id'],
            'subject_id' => ['required', 'exists:subjects,id'],
            'teacher_staff_id' => ['nullable', 'integer'],
            'session_date' => ['nullable', 'date'],
            'topic' => ['required', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'status' => ['sometimes', Rule::in(['scheduled', 'ongoing', 'completed'])],
            'attendance_summary' => ['nullable', 'array'],
        ]);

        return response()->json(['session' => $workflow->saveClassSession($data, $request->user())], 201);
    }

    public function storeAssessment(Request $request, AcademicWorkflowService $workflow, LicenseService $licenseService): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'exists:students,id'],
            'classroom_id' => ['required', 'exists:classrooms,id'],
            'subject_id' => ['required', 'exists:subjects,id'],
            'teacher_staff_id' => ['nullable', 'integer'],
            'assessment_type' => ['required', Rule::in(['tugas', 'uts', 'uas', 'praktik', 'rapor'])],
            'score' => ['required', 'numeric', 'min:0', 'max:100'],
            'predicate' => ['nullable', 'string', 'max:8'],
            'teacher_note' => ['nullable', 'string', 'max:1000'],
            'is_finalized' => ['boolean'],
        ]);

        $result = $workflow->recordAssessment($data, $request->user());

        return response()->json([
            'assessment' => $result['assessment'],
            'license_usage' => $result['license_usage'],
            'print_eligibility' => $licenseService->evaluatePrintEligibility(),
        ], 201);
    }

    public function storeCounselingNote(Request $request, AcademicAuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'exists:students,id'],
            'counselor_staff_id' => ['nullable', 'integer'],
            'note_date' => ['nullable', 'date'],
            'category' => ['required', Rule::in(['prestasi', 'konseling', 'pelanggaran'])],
            'points' => ['sometimes', 'integer', 'min:-100', 'max:100'],
            'summary' => ['required', 'string', 'max:255'],
            'follow_up' => ['nullable', 'string', 'max:1000'],
            'parent_notified' => ['boolean'],
        ]);

        $data['note_date'] ??= today()->format('Y-m-d');
        $note = CounselingNote::create($data)->load(['student', 'counselor']);

        $audit->record($request->user(), 'counseling.recorded', 'CounselingNote', $note->id, "Mencatat BK ({$note->category}) untuk {$note->student->name}");

        return response()->json(['counseling_note' => $note], 201);
    }

    public function exams(): JsonResponse
    {
        return response()->json([
            'exams' => OnlineExam::with(['subject', 'classroom', 'questions', 'attempts.student'])
                ->orderByDesc('id')
                ->get(),
        ]);
    }

    public function storeExam(Request $request, AcademicWorkflowService $workflow): JsonResponse
    {
        $data = $request->validate([
            'exam_code' => ['required', 'string', 'max:32', 'unique:online_exams,exam_code'],
            'title' => ['required', 'string', 'max:160'],
            'subject_id' => ['required', 'exists:subjects,id'],
            'classroom_id' => ['nullable', 'exists:classrooms,id'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:300'],
            'token_code' => ['required', 'string', 'max:24'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $data['academic_year_id'] = $workflow->activeYear()->id;
        $data['token_code'] = strtoupper(trim($data['token_code']));

        $exam = OnlineExam::create($data)->load(['subject', 'classroom', 'questions']);

        return response()->json(['exam' => $exam], 201);
    }

    public function storeExamQuestion(Request $request, OnlineExam $exam): JsonResponse
    {
        $data = $request->validate([
            'question_text' => ['required', 'string'],
            'option_a' => ['required', 'string', 'max:500'],
            'option_b' => ['required', 'string', 'max:500'],
            'option_c' => ['required', 'string', 'max:500'],
            'option_d' => ['required', 'string', 'max:500'],
            'correct_option' => ['required', Rule::in(['A', 'B', 'C', 'D'])],
            'points' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $nextOrder = ($exam->questions()->max('order_num') ?? 0) + 1;
        $question = ExamQuestion::create([
            'online_exam_id' => $exam->id,
            'order_num' => $nextOrder,
            ...$data,
        ]);

        return response()->json(['question' => $question], 201);
    }
}
