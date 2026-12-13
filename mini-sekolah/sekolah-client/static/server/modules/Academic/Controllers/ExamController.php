<?php

namespace Modules\Academic\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Modules\Academic\Models\ExamAttempt;
use Modules\Academic\Models\ExamQuestionItem;
use Modules\Academic\Models\OnlineExam;
use Modules\Academic\Models\QuestionBank;
use Modules\Academic\Services\AcademicAuditService;
use Modules\Academic\Services\AcademicWorkflowService;
use Modules\Academic\Services\ExamService;

class ExamController extends Controller
{
    public function questionBank(Request $request): JsonResponse
    {
        $type = trim((string) $request->query('question_type', ''));
        $level = trim((string) $request->query('target_level', ''));
        $subjectId = $request->query('subject_id');
        $q = trim((string) $request->query('q', ''));

        $query = QuestionBank::with('subject')->withCount('examItems')->orderByDesc('id');
        if ($type !== '') {
            $query->where('question_type', $type);
        }
        if ($level !== '') {
            $query->where('target_level', $level);
        }
        if ($subjectId) {
            $query->where('subject_id', (int) $subjectId);
        }
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('question_code', 'like', "%{$q}%")
                    ->orWhere('question_text', 'like', "%{$q}%")
                    ->orWhere('stimulus_title', 'like', "%{$q}%");
            });
        }

        // Admin receives answer_key explicitly so teachers can edit questions
        $questions = $query->get()->map(fn (QuestionBank $qb) => [
            ...$qb->toArray(),
            'answer_key' => $qb->answer_key,
        ]);

        return response()->json(['questions' => $questions]);
    }

    public function storeBankQuestion(Request $request, ExamService $examService): JsonResponse
    {
        $data = $this->validateBankQuestion($request);
        $data['question_code'] = trim((string) ($data['question_code'] ?? '')) ?: 'SOAL-' . Str::upper(Str::random(6));

        $result = $examService->saveBankQuestion(null, $data, $request->user());
        $qb = $result['question'];

        return response()->json([
            'question' => [...$qb->toArray(), 'answer_key' => $qb->answer_key],
            'forked' => false,
        ], 201);
    }

    public function updateBankQuestion(Request $request, QuestionBank $question, ExamService $examService): JsonResponse
    {
        $data = $this->validateBankQuestion($request, $question->id);
        $data['question_code'] ??= $question->question_code;

        $result = $examService->saveBankQuestion($question, $data, $request->user());
        $qb = $result['question'];

        return response()->json([
            'question' => [...$qb->toArray(), 'answer_key' => $qb->answer_key],
            'forked' => $result['forked'],
        ]);
    }

    public function destroyBankQuestion(Request $request, QuestionBank $question, AcademicAuditService $audit): JsonResponse
    {
        if ($question->examItems()->exists()) {
            $question->update(['is_active' => false]);
            return response()->json(['ok' => true, 'archived' => true]);
        }

        $code = $question->question_code;
        $id = $question->id;
        $question->delete();
        $audit->record($request->user(), 'question.deleted', 'QuestionBank', $id, "Menghapus soal bank {$code}");

        return response()->json(['ok' => true, 'archived' => false]);
    }

    public function exams(): JsonResponse
    {
        $exams = OnlineExam::with([
            'subject',
            'classroom',
            'items.question.subject',
            'attempts.student',
            'attempts.itemAnswers.question',
        ])->orderByDesc('id')->get();

        // Admin receives answer_key on attached exam questions for the inline card editor
        $exams->each(function (OnlineExam $exam): void {
            $exam->items->each(fn ($item) => $item->question?->makeVisible('answer_key'));
        });

        return response()->json(['exams' => $exams]);
    }

    public function storeExam(Request $request, AcademicWorkflowService $workflow, AcademicAuditService $audit): JsonResponse
    {
        $data = $this->validateExam($request);
        $data['academic_year_id'] = $workflow->activeYear()->id;
        $data['token_code'] = Str::upper(trim($data['token_code']));

        $exam = OnlineExam::create($data)->load(['subject', 'classroom', 'items.question']);
        $audit->record($request->user(), 'exam.created', 'OnlineExam', $exam->id, "Membuat paket ujian {$exam->title} ({$exam->token_code})");

        return response()->json(['exam' => $exam], 201);
    }

    public function updateExam(Request $request, OnlineExam $exam, AcademicAuditService $audit): JsonResponse
    {
        $data = $this->validateExam($request, $exam->id);
        $data['token_code'] = Str::upper(trim($data['token_code']));

        $exam->update($data);
        $audit->record($request->user(), 'exam.updated', 'OnlineExam', $exam->id, "Memperbarui paket ujian {$exam->title}");

        return response()->json([
            'exam' => $exam->fresh()->load(['subject', 'classroom', 'items.question']),
        ]);
    }

    public function destroyExam(Request $request, OnlineExam $exam, AcademicAuditService $audit): JsonResponse
    {
        $title = $exam->title;
        $id = $exam->id;
        $exam->delete();
        $audit->record($request->user(), 'exam.deleted', 'OnlineExam', $id, "Menghapus paket ujian {$title}");

        return response()->json(['ok' => true]);
    }

    public function attachQuestion(Request $request, OnlineExam $exam, AcademicAuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'question_id' => ['required', 'exists:question_banks,id'],
            'points' => ['nullable', 'integer', 'min:1', 'max:100'],
            'question_seconds_override' => ['nullable', 'integer', 'min:10', 'max:1800'],
        ]);

        $question = QuestionBank::findOrFail($data['question_id']);
        $existing = ExamQuestionItem::where('online_exam_id', $exam->id)
            ->where('question_id', $question->id)
            ->first();

        if ($existing) {
            $existing->update([
                'points' => $data['points'] ?? $existing->points,
                'question_seconds_override' => $data['question_seconds_override'] ?? $existing->question_seconds_override,
            ]);

            return response()->json(['item' => $existing->fresh()->load('question')]);
        }

        $nextOrder = ($exam->items()->max('order_num') ?? 0) + 1;
        $item = ExamQuestionItem::create([
            'online_exam_id' => $exam->id,
            'question_id' => $question->id,
            'order_num' => $nextOrder,
            'points' => $data['points'] ?? $question->default_points ?? 10,
            'question_seconds_override' => $data['question_seconds_override'] ?? null,
        ]);

        $audit->record($request->user(), 'exam.question_attached', 'OnlineExam', $exam->id, "Menautkan soal {$question->question_code} ke ujian {$exam->exam_code}");

        return response()->json(['item' => $item->load('question')], 201);
    }

    public function updateExamItem(Request $request, OnlineExam $exam, ExamQuestionItem $item): JsonResponse
    {
        abort_if((int) $item->online_exam_id !== (int) $exam->id, 404);

        $data = $request->validate([
            'order_num' => ['sometimes', 'integer', 'min:1'],
            'points' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'question_seconds_override' => ['nullable', 'integer', 'min:10', 'max:1800'],
        ]);

        $item->update($data);

        return response()->json(['item' => $item->fresh()->load('question')]);
    }

    public function detachQuestion(OnlineExam $exam, ExamQuestionItem $item): JsonResponse
    {
        abort_if((int) $item->online_exam_id !== (int) $exam->id, 404);
        $item->delete();

        // Resequence remaining items cleanly
        $remaining = $exam->items()->orderBy('order_num')->get();
        foreach ($remaining as $idx => $r) {
            if ((int) $r->order_num !== ($idx + 1)) {
                $r->update(['order_num' => $idx + 1]);
            }
        }

        return response()->json(['ok' => true]);
    }

    public function syncBuilder(Request $request, OnlineExam $exam, ExamService $examService): JsonResponse
    {
        $data = $request->validate([
            'items' => ['present', 'array'],
            'items.*.item_id' => ['nullable', 'integer'],
            'items.*.question_id' => ['nullable', 'integer', 'exists:question_banks,id'],
            'items.*.question_type' => ['required', Rule::in(['pilihan_ganda', 'benar_salah_stimulus', 'benar_salah', 'jawaban_singkat', 'uraian'])],
            'items.*.illustration_key' => ['nullable', 'string', 'max:32'],
            'items.*.stimulus_title' => ['nullable', 'string', 'max:200'],
            'items.*.stimulus_story' => ['nullable', 'string'],
            'items.*.question_text' => ['required', 'string'],
            'items.*.payload' => ['nullable', 'array'],
            'items.*.answer_key' => ['nullable', 'array'],
            'items.*.friendly_tip' => ['nullable', 'string'],
            'items.*.points' => ['required', 'integer', 'min:1', 'max:1000'],
            'items.*.question_seconds_override' => ['nullable', 'integer', 'min:10', 'max:1800'],
        ]);

        $fresh = $examService->syncExamBuilder($exam, $data['items'], $request->user());

        return response()->json(['exam' => $fresh]);
    }

    public function uploadQuestionMedia(Request $request): JsonResponse
    {
        $request->validate([
            'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:3072'],
        ]);

        $path = $request->file('image')->store('question-media', 'public');
        $filename = basename($path);

        return response()->json([
            'url' => "/api/public/question-media/{$filename}",
            'filename' => $filename,
        ], 201);
    }

    public function serveQuestionMedia(string $filename): BinaryFileResponse
    {
        $safeName = basename($filename);
        $path = "question-media/{$safeName}";
        abort_unless(Storage::disk('public')->exists($path), 404);

        return response()->file(Storage::disk('public')->path($path), [
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    public function equalizePoints(OnlineExam $exam): JsonResponse
    {
        $items = $exam->items()->orderBy('order_num')->get();
        $count = $items->count();
        if ($count === 0) {
            return response()->json(['items' => []]);
        }

        $base = intdiv(100, $count);
        $rem = 100 % $count;

        foreach ($items as $idx => $it) {
            $it->update(['points' => $base + ($idx < $rem ? 1 : 0)]);
        }

        return response()->json(['items' => $exam->items()->with('question')->orderBy('order_num')->get()]);
    }

    public function attempts(OnlineExam $exam, ExamService $examService): JsonResponse
    {
        $attempts = $exam->attempts()
            ->with(['student', 'itemAnswers.question'])
            ->get();

        return response()->json([
            'exam' => $exam->load(['subject', 'classroom']),
            'attempts' => $attempts,
            'leaderboard' => $examService->buildLeaderboard($exam),
        ]);
    }

    public function analysis(OnlineExam $exam, ExamService $examService): JsonResponse
    {
        return response()->json($examService->buildQuestionAnalysis($exam));
    }

    public function gradeEssays(Request $request, ExamAttempt $attempt, ExamService $examService): JsonResponse
    {
        $data = $request->validate([
            'grades' => ['required', 'array', 'min:1'],
            'grades.*.attempt_answer_id' => ['required', 'integer'],
            'grades.*.teacher_score' => ['required', 'numeric', 'min:0', 'max:100'],
            'grades.*.teacher_comment' => ['nullable', 'string', 'max:500'],
        ]);

        $updated = $examService->gradeEssays($attempt, $data['grades'], $request->user());

        return response()->json(['attempt' => $updated]);
    }

    public function syncAssessments(Request $request, OnlineExam $exam, ExamService $examService): JsonResponse
    {
        $synced = 0;
        $attempts = $exam->attempts()
            ->with(['exam.subject', 'exam.classroom', 'student'])
            ->where('status', 'submitted')
            ->whereNotNull('student_id')
            ->get();

        foreach ($attempts as $attempt) {
            $examService->syncAttemptToAssessment($attempt, $request->user());
            $synced++;
        }

        return response()->json(['synced_count' => $synced]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateExam(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'exam_code' => ['required', 'string', 'max:32', Rule::unique('online_exams', 'exam_code')->ignore($ignoreId)],
            'title' => ['required', 'string', 'max:160'],
            'target_level' => ['sometimes', Rule::in(['sd', 'smp'])],
            'grade_label' => ['nullable', 'string', 'max:64'],
            'subject_id' => ['required', 'exists:subjects,id'],
            'classroom_id' => ['nullable', 'exists:classrooms,id'],
            'assessment_type' => ['required', Rule::in(['kuis', 'uts', 'uas'])],
            'timing_mode' => ['required', Rule::in(['per_exam', 'per_question'])],
            'duration_minutes' => ['required', 'integer', 'min:3', 'max:300'],
            'default_question_seconds' => ['nullable', 'integer', 'min:10', 'max:1800'],
            'shuffle_questions' => ['boolean'],
            'shuffle_options' => ['boolean'],
            'allow_anonymous_nisn' => ['boolean'],
            'token_code' => ['required', 'string', 'max:24', Rule::unique('online_exams', 'token_code')->ignore($ignoreId)],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateBankQuestion(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'question_code' => ['nullable', 'string', 'max:40', Rule::unique('question_banks', 'question_code')->ignore($ignoreId)],
            'subject_id' => ['nullable', 'exists:subjects,id'],
            'target_level' => ['sometimes', Rule::in(['sd', 'smp', 'umum'])],
            'question_type' => ['required', Rule::in(['pilihan_ganda', 'benar_salah_stimulus', 'benar_salah', 'jawaban_singkat', 'uraian'])],
            'illustration_key' => ['nullable', 'string', 'max:32'],
            'stimulus_title' => ['nullable', 'string', 'max:200'],
            'stimulus_story' => ['nullable', 'string'],
            'question_text' => ['required', 'string'],
            'payload' => ['nullable', 'array'],
            'answer_key' => ['nullable', 'array'],
            'default_points' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'default_seconds' => ['nullable', 'integer', 'min:10', 'max:1800'],
            'friendly_tip' => ['nullable', 'string'],
            'is_active' => ['boolean'],
        ]);
    }
}
