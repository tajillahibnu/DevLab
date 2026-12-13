<?php

namespace Modules\Academic\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\Classroom;
use Modules\Academic\Models\ExamAttempt;
use Modules\Academic\Models\ExamAttemptAnswer;
use Modules\Academic\Models\ExamQuestionItem;
use Modules\Academic\Models\OnlineExam;
use Modules\Academic\Models\QuestionBank;
use Modules\Academic\Models\Student;

class ExamService
{
    public function __construct(
        private readonly AcademicWorkflowService $workflow,
        private readonly AcademicAuditService $audit,
    ) {}

    /**
     * Update question in bank, or clone a new revision if already referenced in student attempts.
     *
     * @param  array<string, mixed>  $data
     * @return array{question: QuestionBank, forked: bool}
     */
    public function saveBankQuestion(?QuestionBank $existing, array $data, ?User $actor = null): array
    {
        return DB::transaction(function () use ($existing, $data, $actor): array {
            if (! $existing) {
                $question = QuestionBank::create([
                    ...$data,
                    'created_by_user_id' => $actor?->id,
                ]);
                $this->audit->record($actor, 'question.created', 'QuestionBank', $question->id, "Menambahkan soal bank {$question->question_code}");

                return ['question' => $question->load('subject'), 'forked' => false];
            }

            $hasAttemptHistory = $existing->attemptAnswers()->exists();
            if ($hasAttemptHistory) {
                $existing->update(['is_active' => false]);
                $newCode = Str::limit($existing->question_code, 30, '') . '-R' . Str::upper(Str::random(4));
                $cloned = QuestionBank::create([
                    ...$data,
                    'question_code' => $data['question_code'] !== $existing->question_code ? $data['question_code'] : $newCode,
                    'created_by_user_id' => $actor?->id,
                ]);
                $this->audit->record($actor, 'question.forked', 'QuestionBank', $cloned->id, "Membuat revisi soal {$cloned->question_code} karena soal lama sudah memiliki riwayat ujian");

                return ['question' => $cloned->load('subject'), 'forked' => true];
            }

            $existing->update($data);
            $this->audit->record($actor, 'question.updated', 'QuestionBank', $existing->id, "Memperbarui soal bank {$existing->question_code}");

            return ['question' => $existing->fresh()->load('subject'), 'forked' => false];
        });
    }

    /**
     * Start or resume an exam attempt, freezing shuffled order & options for consistency.
     *
     * @return array<string, mixed>
     */
    public function startOrResumeAttempt(OnlineExam $exam, ?Student $student, string $participantName, ?string $submittedNisn): array
    {
        return DB::transaction(function () use ($exam, $student, $participantName, $submittedNisn): array {
            if ($student) {
                $attempt = ExamAttempt::where('online_exam_id', $exam->id)
                    ->where('student_id', $student->id)
                    ->first();

                if (! $attempt) {
                    $attempt = ExamAttempt::create([
                        'attempt_code' => 'EXM-' . now()->format('Ymd') . '-' . Str::upper(Str::random(6)),
                        'online_exam_id' => $exam->id,
                        'student_id' => $student->id,
                        'participant_name' => $student->name,
                        'submitted_nisn' => $student->nisn,
                        'storage_mode' => 'relasi_nisn',
                        'current_question_order' => 1,
                        'question_started_at' => now(),
                        'started_at' => now(),
                        'answers' => [],
                        'total_questions' => $exam->items()->count(),
                        'status' => 'in_progress',
                    ]);
                }
            } else {
                $attempt = ExamAttempt::create([
                    'attempt_code' => 'EXM-' . now()->format('Ymd') . '-' . Str::upper(Str::random(6)),
                    'online_exam_id' => $exam->id,
                    'student_id' => null,
                    'participant_name' => trim($participantName),
                    'submitted_nisn' => $submittedNisn ?: null,
                    'storage_mode' => 'nilai_umum',
                    'current_question_order' => 1,
                    'question_started_at' => now(),
                    'started_at' => now(),
                    'answers' => [],
                    'total_questions' => $exam->items()->count(),
                    'status' => 'in_progress',
                ]);
            }

            if ($attempt->itemAnswers()->count() === 0) {
                $items = $exam->items()->with('question')->get();
                if ($exam->shuffle_questions) {
                    $items = $items->shuffle()->values();
                }

                $order = 1;
                foreach ($items as $item) {
                    $q = $item->question;
                    $shuffledOptions = null;
                    if ($exam->shuffle_options && $q->question_type === 'pilihan_ganda') {
                        $origKeys = ['A', 'B', 'C', 'D'];
                        shuffle($origKeys);
                        $shuffledOptions = [
                            'A' => $origKeys[0],
                            'B' => $origKeys[1],
                            'C' => $origKeys[2],
                            'D' => $origKeys[3],
                        ];
                    }

                    ExamAttemptAnswer::create([
                        'exam_attempt_id' => $attempt->id,
                        'exam_question_item_id' => $item->id,
                        'question_id' => $q->id,
                        'display_order' => $order++,
                        'shuffled_options' => $shuffledOptions,
                        'answer_payload' => null,
                        'is_locked' => false,
                        'max_points' => $item->points,
                    ]);
                }

                $attempt->update([
                    'total_questions' => $items->count(),
                    'question_started_at' => $attempt->question_started_at ?? now(),
                ]);
            }

            $attempt->load(['exam.subject', 'exam.classroom', 'itemAnswers.question', 'itemAnswers.examItem']);

            return $this->buildSessionPayload($attempt);
        });
    }

    /**
     * Save answer for one question item (does NOT leak score/correctness while active).
     *
     * @param  array<string, mixed>  $answerPayload
     * @return array<string, mixed>
     */
    public function saveAnswer(ExamAttempt $attempt, int $itemId, array $answerPayload): array
    {
        return DB::transaction(function () use ($attempt, $itemId, $answerPayload): array {
            /** @var ExamAttempt $lockedAttempt */
            $lockedAttempt = ExamAttempt::with('exam')->lockForUpdate()->findOrFail($attempt->id);
            if ($lockedAttempt->status !== 'in_progress') {
                throw ValidationException::withMessages(['status' => ['Ujian sudah dikumpulkan dan tidak dapat diubah.']]);
            }

            /** @var ExamAttemptAnswer $row */
            $row = ExamAttemptAnswer::with(['question', 'examItem'])
                ->where('exam_attempt_id', $lockedAttempt->id)
                ->where('exam_question_item_id', $itemId)
                ->firstOrFail();

            if ($lockedAttempt->exam->timing_mode === 'per_question') {
                if ((int) $row->display_order !== (int) $lockedAttempt->current_question_order || $row->is_locked) {
                    throw ValidationException::withMessages([
                        'question_id' => ['Soal ini sudah terkunci dan tidak dapat diubah kembali.'],
                    ]);
                }

                $secLimit = $row->examItem->effectiveSeconds($lockedAttempt->exam->default_question_seconds) ?? 45;
                $elapsed = $lockedAttempt->question_started_at
                    ? (int) $lockedAttempt->question_started_at->diffInSeconds(now(), true)
                    : 0;
                if ($elapsed > ($secLimit + 5)) {
                    throw ValidationException::withMessages([
                        'timer' => ['Waktu pengerjaan untuk soal ini sudah habis.'],
                    ]);
                }
            }

            $row->update([
                'answer_payload' => $answerPayload,
                'answered_at' => now(),
            ]);

            $summary = $lockedAttempt->answers ?? [];
            $summary[(string) $itemId] = $answerPayload;
            $lockedAttempt->update(['answers' => $summary]);

            return [
                'attempt_code' => $lockedAttempt->attempt_code,
                'item_id' => $itemId,
                'saved' => true,
            ];
        });
    }

    /**
     * Advance strictly to the next question on `per_question` mode, locking & grading the left question.
     *
     * @return array<string, mixed>
     */
    public function advanceQuestion(ExamAttempt $attempt, bool $expired = false): array
    {
        return DB::transaction(function () use ($attempt, $expired): array {
            /** @var ExamAttempt $locked */
            $locked = ExamAttempt::with(['exam.subject', 'itemAnswers.question', 'itemAnswers.examItem'])
                ->lockForUpdate()
                ->findOrFail($attempt->id);

            if ($locked->status !== 'in_progress') {
                return $this->buildSessionPayload($locked);
            }

            $currentRow = $locked->itemAnswers->firstWhere('display_order', (int) $locked->current_question_order);
            if ($currentRow && ! $currentRow->is_locked) {
                $this->gradeAndLockRow($currentRow, $expired);
            }

            $this->recalculateScores($locked);

            if ((int) $locked->current_question_order >= (int) $locked->total_questions) {
                return $this->finalizeAttempt($locked);
            }

            $locked->update([
                'current_question_order' => ((int) $locked->current_question_order) + 1,
                'question_started_at' => now(),
            ]);

            $fresh = $locked->fresh(['exam.subject', 'exam.classroom', 'itemAnswers.question', 'itemAnswers.examItem']);

            return $this->buildSessionPayload($fresh);
        });
    }

    /**
     * Finalize and grade an exam attempt, syncing to StudentAssessment if linked to NISN and complete.
     *
     * @param  array<string, mixed>|null  $batchAnswers
     * @return array<string, mixed>
     */
    public function finalizeAttempt(ExamAttempt $attempt, ?array $batchAnswers = null): array
    {
        return DB::transaction(function () use ($attempt, $batchAnswers): array {
            /** @var ExamAttempt $locked */
            $locked = ExamAttempt::with(['exam.subject', 'exam.classroom', 'student', 'itemAnswers.question', 'itemAnswers.examItem'])
                ->lockForUpdate()
                ->findOrFail($attempt->id);

            if ($locked->status !== 'in_progress') {
                return $this->buildResultResponse($locked);
            }

            if (! empty($batchAnswers) && $locked->exam->timing_mode === 'per_exam') {
                foreach ($batchAnswers as $itemId => $payload) {
                    if (! is_array($payload)) {
                        continue;
                    }
                    $row = $locked->itemAnswers->firstWhere('exam_question_item_id', (int) $itemId);
                    if ($row && ! $row->is_locked) {
                        $row->update([
                            'answer_payload' => $payload,
                            'answered_at' => $row->answered_at ?? now(),
                        ]);
                    }
                }
                $locked->load('itemAnswers.question');
            }

            foreach ($locked->itemAnswers as $row) {
                $this->gradeAndLockRow($row, false);
            }

            $duration = max(1, (int) $locked->started_at->diffInSeconds(now(), true));
            $locked->submitted_at = now();
            $locked->duration_seconds = $duration;
            $locked->save();

            $this->recalculateScores($locked);

            $finalStatus = $locked->essay_pending_count > 0 ? 'pending_review' : 'submitted';
            $locked->update(['status' => $finalStatus]);

            if ($finalStatus === 'submitted' && $locked->student_id !== null) {
                $this->syncAttemptToAssessment($locked);
            }

            return $this->buildResultResponse($locked->fresh(['exam.subject', 'exam.classroom', 'student', 'itemAnswers.question', 'itemAnswers.examItem']));
        });
    }

    /**
     * Teacher grades essay (`uraian`) items on an attempt and optionally finalizes + syncs to rapor.
     *
     * @param  array<int, array{attempt_answer_id: int, teacher_score: float|int, teacher_comment?: string|null}>  $grades
     */
    public function gradeEssays(ExamAttempt $attempt, array $grades, ?User $actor = null): ExamAttempt
    {
        return DB::transaction(function () use ($attempt, $grades, $actor): ExamAttempt {
            /** @var ExamAttempt $locked */
            $locked = ExamAttempt::with(['exam.subject', 'student', 'itemAnswers.question'])
                ->lockForUpdate()
                ->findOrFail($attempt->id);

            foreach ($grades as $g) {
                $row = $locked->itemAnswers->firstWhere('id', (int) $g['attempt_answer_id']);
                if (! $row || $row->question->question_type !== 'uraian') {
                    continue;
                }
                $clamped = max(0, min((float) $row->max_points, (float) $g['teacher_score']));
                $row->update([
                    'teacher_score' => $clamped,
                    'earned_points' => $clamped,
                    'is_correct' => $clamped >= ($row->max_points * 0.6),
                    'teacher_comment' => $g['teacher_comment'] ?? null,
                ]);
            }

            $locked->load('itemAnswers.question');
            $this->recalculateScores($locked);

            $newStatus = $locked->essay_pending_count === 0 ? 'submitted' : 'pending_review';
            $locked->update(['status' => $newStatus]);

            if ($newStatus === 'submitted' && $locked->student_id !== null) {
                $this->syncAttemptToAssessment($locked, $actor);
            }

            $this->audit->record(
                $actor,
                'exam.essay_graded',
                'ExamAttempt',
                $locked->id,
                "Mengoreksi jawaban uraian {$locked->participant_name} ({$locked->attempt_code}) -> Skor {$locked->score}"
            );

            return $locked->fresh(['exam.subject', 'student', 'itemAnswers.question']);
        });
    }

    /**
     * Build leaderboard entries (Top 10 + current attempt rank).
     *
     * @return array<string, mixed>
     */
    public function buildLeaderboard(OnlineExam $exam, ?string $highlightAttemptCode = null): array
    {
        $ranked = ExamAttempt::query()
            ->where('online_exam_id', $exam->id)
            ->whereIn('status', ['submitted', 'pending_review'])
            ->orderByDesc('score')
            ->orderBy('duration_seconds')
            ->orderBy('submitted_at')
            ->orderBy('id')
            ->get(['id', 'attempt_code', 'participant_name', 'storage_mode', 'submitted_nisn', 'score', 'duration_seconds', 'status', 'essay_pending_count']);

        $totalParticipants = $ranked->count();
        $top = [];
        $self = null;

        foreach ($ranked as $idx => $row) {
            $entry = [
                'rank' => $idx + 1,
                'attempt_code' => $row->attempt_code,
                'participant_name' => $row->participant_name,
                'storage_mode' => $row->storage_mode,
                'score' => (float) ($row->score ?? 0),
                'duration_seconds' => (int) $row->duration_seconds,
                'status' => $row->status,
                'has_pending_essay' => ((int) $row->essay_pending_count) > 0,
                'is_self' => $highlightAttemptCode !== null && $row->attempt_code === $highlightAttemptCode,
            ];

            if ($idx < 10) {
                $top[] = $entry;
            }
            if ($entry['is_self']) {
                $self = $entry;
            }
        }

        return [
            'total_participants' => $totalParticipants,
            'top' => $top,
            'self' => $self,
        ];
    }

    public function buildSessionPayload(ExamAttempt $attempt): array
    {
        $exam = $attempt->exam;
        $examRemainingSeconds = max(
            0,
            ((int) $exam->duration_minutes * 60) - max(0, (int) $attempt->started_at->diffInSeconds(now(), true))
        );

        $currentRow = $attempt->itemAnswers->firstWhere('display_order', (int) $attempt->current_question_order);
        $questionRemainingSeconds = null;
        if ($exam->timing_mode === 'per_question' && $currentRow) {
            $limit = $currentRow->examItem->effectiveSeconds($exam->default_question_seconds) ?? 45;
            $qElapsed = $attempt->question_started_at
                ? max(0, (int) $attempt->question_started_at->diffInSeconds(now(), true))
                : 0;
            $questionRemainingSeconds = max(0, $limit - $qElapsed);
        }

        // Security + domain rule:
        // - per_exam: score is hidden (null) until submitted
        // - per_question: revealed_score only reflects ALREADY-LOCKED previous questions
        $revealedScore = $exam->timing_mode === 'per_question'
            ? (float) $attempt->objective_score
            : null;

        return [
            'attempt' => $attempt,
            'remaining_seconds' => $attempt->status === 'in_progress' ? $examRemainingSeconds : 0,
            'question_remaining_seconds' => $attempt->status === 'in_progress' ? $questionRemainingSeconds : 0,
            'revealed_score' => $revealedScore,
            'student' => [
                'id' => $attempt->student_id,
                'name' => $attempt->participant_name,
                'nisn' => $attempt->submitted_nisn,
                'storage_mode' => $attempt->storage_mode,
            ],
            'exam' => [
                'id' => $exam->id,
                'exam_code' => $exam->exam_code,
                'title' => $exam->title,
                'target_level' => $exam->target_level,
                'grade_label' => $exam->grade_label,
                'assessment_type' => $exam->assessment_type,
                'timing_mode' => $exam->timing_mode,
                'duration_minutes' => $exam->duration_minutes,
                'default_question_seconds' => $exam->default_question_seconds,
                'shuffle_questions' => (bool) $exam->shuffle_questions,
                'shuffle_options' => (bool) $exam->shuffle_options,
                'subject' => $exam->subject,
                'classroom' => $exam->classroom,
                'notes' => $exam->notes,
                'questions' => $attempt->itemAnswers->map(fn (ExamAttemptAnswer $row) => $this->serializePublicRow($row, $exam))->values(),
            ],
        ];
    }

    public function buildResultResponse(ExamAttempt $attempt): array
    {
        $kkm = (int) ($attempt->exam->subject?->kkm_score ?? 75);
        $reviewItems = $attempt->itemAnswers->map(function (ExamAttemptAnswer $row) {
            $q = $row->question;

            return [
                'attempt_answer_id' => $row->id,
                'display_order' => $row->display_order,
                'question_type' => $q->question_type,
                'question_text' => $q->question_text,
                'stimulus_title' => $q->stimulus_title,
                'stimulus_story' => $q->stimulus_story,
                'stimulus_items' => $q->payload['stimulus_items'] ?? null,
                'options' => $this->mappedOptionsForRow($row),
                'answer_payload' => $row->answer_payload,
                'answer_key' => $q->answer_key,
                'rubric_guide' => $q->payload['rubric_guide'] ?? null,
                'friendly_tip' => $q->friendly_tip,
                'is_correct' => $row->is_correct,
                'earned_points' => (float) $row->earned_points,
                'max_points' => (float) $row->max_points,
                'teacher_score' => $row->teacher_score !== null ? (float) $row->teacher_score : null,
                'teacher_comment' => $row->teacher_comment,
            ];
        })->values();

        return [
            'attempt' => $attempt,
            'passed' => ((float) ($attempt->score ?? 0)) >= $kkm,
            'leaderboard' => $this->buildLeaderboard($attempt->exam, $attempt->attempt_code),
            'review_items' => $reviewItems,
        ];
    }

    /**
     * Canonical per-question item analysis & classroom review payload (shuffled-safe).
     *
     * @return array<string, mixed>
     */
    public function buildQuestionAnalysis(OnlineExam $exam): array
    {
        $items = $exam->items()->with('question')->orderBy('order_num')->get();
        $finishedAttemptIds = $exam->attempts()
            ->whereIn('status', ['submitted', 'pending_review'])
            ->pluck('id');

        $answersByItem = ExamAttemptAnswer::query()
            ->with('attempt:id,participant_name')
            ->whereIn('exam_attempt_id', $finishedAttemptIds)
            ->get()
            ->groupBy('exam_question_item_id');

        $analyzed = [];
        foreach ($items as $item) {
            $q = $item->question;
            $rows = $answersByItem->get($item->id, collect());
            $totalResp = $rows->count();
            $correctCount = 0;
            $wrongCount = 0;
            $pendingCount = 0;

            $optionDist = ['A' => 0, 'B' => 0, 'C' => 0, 'D' => 0];
            $tfDist = ['Benar' => 0, 'Salah' => 0];
            $stimulusStats = [];
            if ($q->question_type === 'benar_salah_stimulus') {
                foreach ($q->payload['stimulus_items'] ?? [] as $st) {
                    $stId = (string) ($st['id'] ?? '');
                    if ($stId !== '') {
                        $stimulusStats[$stId] = [
                            'id' => $stId,
                            'statement' => (string) ($st['statement'] ?? ''),
                            'correct_key' => (string) ($q->answer_key['stimulus_answers'][$stId] ?? $st['correct'] ?? ''),
                            'correct_count' => 0,
                            'wrong_count' => 0,
                        ];
                    }
                }
            }

            $sampleTextResponses = [];

            foreach ($rows as $row) {
                $payload = $row->answer_payload ?? [];

                if ($q->question_type === 'uraian') {
                    if ($row->teacher_score === null) {
                        $pendingCount++;
                    } elseif ($row->is_correct) {
                        $correctCount++;
                    } else {
                        $wrongCount++;
                    }
                    $essayText = trim((string) ($payload['essay'] ?? ''));
                    if ($essayText !== '' && count($sampleTextResponses) < 8) {
                        $sampleTextResponses[] = [
                            'participant_name' => $row->attempt?->participant_name ?? 'Peserta',
                            'text' => $essayText,
                            'teacher_score' => $row->teacher_score !== null ? (float) $row->teacher_score : null,
                        ];
                    }
                    continue;
                }

                if ($row->is_correct) {
                    $correctCount++;
                } else {
                    $wrongCount++;
                }

                if ($q->question_type === 'pilihan_ganda') {
                    $disp = strtoupper((string) ($payload['choice'] ?? ''));
                    $orig = $disp !== '' ? ($row->shuffled_options[$disp] ?? $disp) : '';
                    if (isset($optionDist[$orig])) {
                        $optionDist[$orig]++;
                    }
                } elseif ($q->question_type === 'benar_salah') {
                    $tf = (string) ($payload['tf'] ?? '');
                    if (isset($tfDist[$tf])) {
                        $tfDist[$tf]++;
                    }
                } elseif ($q->question_type === 'benar_salah_stimulus') {
                    $chosenMap = $payload['stimulus'] ?? [];
                    foreach ($stimulusStats as $stId => &$stStat) {
                        $chosen = (string) ($chosenMap[$stId] ?? '');
                        if ($chosen !== '' && strcasecmp($chosen, $stStat['correct_key']) === 0) {
                            $stStat['correct_count']++;
                        } elseif ($chosen !== '') {
                            $stStat['wrong_count']++;
                        }
                    }
                    unset($stStat);
                } elseif ($q->question_type === 'jawaban_singkat') {
                    $txt = trim((string) ($payload['text'] ?? ''));
                    if ($txt !== '' && count($sampleTextResponses) < 10) {
                        $sampleTextResponses[] = [
                            'participant_name' => $row->attempt?->participant_name ?? 'Peserta',
                            'text' => $txt,
                            'is_correct' => (bool) $row->is_correct,
                        ];
                    }
                }
            }

            $gradedCount = $correctCount + $wrongCount;
            $accuracyPct = $gradedCount > 0 ? round(($correctCount / $gradedCount) * 100, 1) : null;
            $wrongPct = $gradedCount > 0 ? round(($wrongCount / $gradedCount) * 100, 1) : null;

            $difficultyLabel = 'Belum Diuji';
            if ($accuracyPct !== null) {
                $difficultyLabel = $accuracyPct >= 75 ? 'Mudah' : ($accuracyPct >= 45 ? 'Sedang' : 'Perlu Dibahas');
            }

            $analyzed[] = [
                'item_id' => $item->id,
                'order_num' => $item->order_num,
                'points' => $item->points,
                'question_id' => $q->id,
                'question_code' => $q->question_code,
                'question_type' => $q->question_type,
                'illustration_key' => $q->illustration_key,
                'stimulus_title' => $q->stimulus_title,
                'stimulus_story' => $q->stimulus_story,
                'question_text' => $q->question_text,
                'payload' => $q->payload,
                'answer_key' => $q->answer_key,
                'friendly_tip' => $q->friendly_tip,
                'total_responses' => $totalResp,
                'graded_count' => $gradedCount,
                'correct_count' => $correctCount,
                'wrong_count' => $wrongCount,
                'pending_count' => $pendingCount,
                'accuracy_pct' => $accuracyPct,
                'wrong_pct' => $wrongPct,
                'difficulty_label' => $difficultyLabel,
                'option_distribution' => $q->question_type === 'pilihan_ganda' ? $optionDist : null,
                'tf_distribution' => $q->question_type === 'benar_salah' ? $tfDist : null,
                'stimulus_stats' => $q->question_type === 'benar_salah_stimulus' ? array_values($stimulusStats) : null,
                'sample_responses' => $sampleTextResponses,
            ];
        }

        $withStats = collect($analyzed)->filter(fn ($it) => $it['graded_count'] > 0);
        $mostWrong = $withStats->sortBy([['wrong_count', 'desc'], ['accuracy_pct', 'asc']])->first();
        $mostCorrect = $withStats->sortBy([['correct_count', 'desc'], ['accuracy_pct', 'desc']])->first();

        return [
            'exam' => $exam->load(['subject', 'classroom']),
            'summary' => [
                'total_finished_attempts' => $finishedAttemptIds->count(),
                'total_questions' => count($analyzed),
                'most_wrong' => $mostWrong ? [
                    'item_id' => $mostWrong['item_id'],
                    'order_num' => $mostWrong['order_num'],
                    'question_code' => $mostWrong['question_code'],
                    'wrong_count' => $mostWrong['wrong_count'],
                    'wrong_pct' => $mostWrong['wrong_pct'],
                ] : null,
                'most_correct' => $mostCorrect ? [
                    'item_id' => $mostCorrect['item_id'],
                    'order_num' => $mostCorrect['order_num'],
                    'question_code' => $mostCorrect['question_code'],
                    'correct_count' => $mostCorrect['correct_count'],
                    'accuracy_pct' => $mostCorrect['accuracy_pct'],
                ] : null,
            ],
            'items' => $analyzed,
        ];
    }

    public function syncAttemptToAssessment(ExamAttempt $attempt, ?User $actor = null): void
    {
        $exam = $attempt->exam;
        $student = $attempt->student;
        if (! $student) {
            return;
        }

        $classroomId = $exam->classroom_id
            ?? $student->enrollments()->value('classroom_id')
            ?? Classroom::where('academic_year_id', $exam->academic_year_id)->value('id');

        if (! $classroomId) {
            return;
        }

        $type = in_array($exam->assessment_type, ['kuis', 'uts', 'uas', 'tugas', 'praktik', 'rapor'], true)
            ? $exam->assessment_type
            : 'kuis';

        $this->workflow->recordAssessment([
            'student_id' => $student->id,
            'classroom_id' => $classroomId,
            'subject_id' => $exam->subject_id,
            'assessment_type' => $type,
            'score' => (float) ($attempt->score ?? 0),
            'teacher_note' => "Otomatis dari ujian online {$exam->title} ({$attempt->attempt_code}).",
            'is_finalized' => false,
        ], $actor);
    }

    private function gradeAndLockRow(ExamAttemptAnswer $row, bool $expired): void
    {
        $q = $row->question;
        $payload = $row->answer_payload ?? [];
        $key = $q->answer_key ?? [];
        $max = (float) $row->max_points;

        if ($q->question_type === 'uraian') {
            $row->update([
                'is_locked' => true,
                'expired_at' => $expired ? ($row->expired_at ?? now()) : $row->expired_at,
            ]);

            return;
        }

        $earned = 0.0;
        $isCorrect = false;

        if ($q->question_type === 'pilihan_ganda') {
            $displayChoice = strtoupper((string) ($payload['choice'] ?? ''));
            $origChoice = $row->shuffled_options[$displayChoice] ?? $displayChoice;
            $expected = strtoupper((string) ($key['correct_option'] ?? ''));
            $isCorrect = $origChoice !== '' && $origChoice === $expected;
            $earned = $isCorrect ? $max : 0.0;
        } elseif ($q->question_type === 'benar_salah') {
            $chosen = (string) ($payload['tf'] ?? '');
            $expected = (string) ($key['correct_tf'] ?? '');
            $isCorrect = $chosen !== '' && strcasecmp($chosen, $expected) === 0;
            $earned = $isCorrect ? $max : 0.0;
        } elseif ($q->question_type === 'benar_salah_stimulus') {
            $items = $q->payload['stimulus_items'] ?? [];
            $expectedMap = $key['stimulus_answers'] ?? [];
            $totalItems = max(1, count($items));
            $matched = 0;
            foreach ($items as $item) {
                $id = (string) ($item['id'] ?? '');
                $expected = (string) ($expectedMap[$id] ?? ($item['correct'] ?? ''));
                $chosen = (string) ($payload['stimulus'][$id] ?? '');
                if ($id !== '' && $chosen !== '' && strcasecmp($chosen, $expected) === 0) {
                    $matched++;
                }
            }
            $isCorrect = $matched === $totalItems;
            $earned = round($max * ($matched / $totalItems), 2);
        } elseif ($q->question_type === 'jawaban_singkat') {
            $norm = $this->normalizeShortText((string) ($payload['text'] ?? ''));
            $accepted = collect($key['accepted_answers'] ?? [])
                ->map(fn ($v) => $this->normalizeShortText((string) $v))
                ->filter()
                ->all();
            $isCorrect = $norm !== '' && in_array($norm, $accepted, true);
            $earned = $isCorrect ? $max : 0.0;
        }

        $row->update([
            'is_locked' => true,
            'is_correct' => $isCorrect,
            'earned_points' => $earned,
            'expired_at' => $expired ? ($row->expired_at ?? now()) : $row->expired_at,
        ]);
    }

    private function recalculateScores(ExamAttempt $attempt): void
    {
        $attempt->load('itemAnswers.question');
        $objEarned = 0.0;
        $objMax = 0.0;
        $manualEarned = 0.0;
        $manualMax = 0.0;
        $correctCount = 0;
        $essayPending = 0;

        foreach ($attempt->itemAnswers as $row) {
            $type = $row->question->question_type;
            $max = (float) $row->max_points;

            if ($type === 'uraian') {
                $manualMax += $max;
                if ($row->teacher_score === null) {
                    $essayPending++;
                } else {
                    $manualEarned += (float) $row->teacher_score;
                    if ($row->is_correct) {
                        $correctCount++;
                    }
                }
            } else {
                $objMax += $max;
                $objEarned += (float) $row->earned_points;
                if ($row->is_correct) {
                    $correctCount++;
                }
            }
        }

        $totalMax = $objMax + $manualMax;
        $totalEarned = $objEarned + $manualEarned;
        $objScore100 = $objMax > 0 ? round(($objEarned / $objMax) * 100, 2) : 0.0;
        $manualScore100 = $manualMax > 0 ? round(($manualEarned / $manualMax) * 100, 2) : 0.0;
        $finalScore = $totalMax > 0 ? round(($totalEarned / $totalMax) * 100, 2) : 0.0;

        $attempt->update([
            'objective_score' => $objScore100,
            'manual_score' => $manualScore100,
            'score' => $finalScore,
            'correct_count' => $correctCount,
            'essay_pending_count' => $essayPending,
        ]);
    }

    private function serializePublicRow(ExamAttemptAnswer $row, OnlineExam $exam): array
    {
        $q = $row->question;
        $item = $row->examItem;

        $stimulusItems = null;
        if ($q->question_type === 'benar_salah_stimulus') {
            $stimulusItems = collect($q->payload['stimulus_items'] ?? [])
                ->map(fn ($it) => [
                    'id' => $it['id'] ?? '',
                    'statement' => $it['statement'] ?? '',
                ])
                ->values()
                ->all();
        }

        return [
            'attempt_answer_id' => $row->id,
            'item_id' => $item->id,
            'question_id' => $q->id,
            'display_order' => $row->display_order,
            'question_type' => $q->question_type,
            'illustration_key' => $q->illustration_key,
            'stimulus_title' => $q->stimulus_title,
            'stimulus_story' => $q->stimulus_story,
            'question_text' => $q->question_text,
            'options' => $this->mappedOptionsForRow($row),
            'stimulus_items' => $stimulusItems,
            'unit_suffix' => $q->payload['unit_suffix'] ?? null,
            'placeholder' => $q->payload['placeholder'] ?? null,
            'points' => (int) $item->points,
            'effective_seconds' => $item->effectiveSeconds($exam->default_question_seconds),
            'is_locked' => (bool) $row->is_locked,
            'answer_payload' => $row->answer_payload,
        ];
    }

    /**
     * @return array<string, string>|null
     */
    private function mappedOptionsForRow(ExamAttemptAnswer $row): ?array
    {
        $q = $row->question;
        if ($q->question_type !== 'pilihan_ganda') {
            return null;
        }

        $orig = $q->payload['options'] ?? [];
        if (! $row->shuffled_options) {
            return [
                'A' => (string) ($orig['A'] ?? ''),
                'B' => (string) ($orig['B'] ?? ''),
                'C' => (string) ($orig['C'] ?? ''),
                'D' => (string) ($orig['D'] ?? ''),
            ];
        }

        $mapped = [];
        foreach (['A', 'B', 'C', 'D'] as $displayKey) {
            $origKey = $row->shuffled_options[$displayKey] ?? $displayKey;
            $mapped[$displayKey] = (string) ($orig[$origKey] ?? '');
        }

        return $mapped;
    }

    /**
     * Atomically sync inline exam builder cards (create/update/fork bank questions,
     * update points/seconds/order, and detach removed items) in one transaction.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    public function syncExamBuilder(OnlineExam $exam, array $items, ?User $actor = null): OnlineExam
    {
        return DB::transaction(function () use ($exam, $items, $actor): OnlineExam {
            $keptItemIds = [];

            foreach (array_values($items) as $index => $entry) {
                $orderNum = $index + 1;
                $points = max(1, min(1000, (int) ($entry['points'] ?? 10)));
                $secondsOverride = isset($entry['question_seconds_override']) && $entry['question_seconds_override'] !== null
                    ? (int) $entry['question_seconds_override']
                    : null;

                $existingQuestion = ! empty($entry['question_id'])
                    ? QuestionBank::find((int) $entry['question_id'])
                    : null;

                $qPayload = is_array($entry['payload'] ?? null) ? $entry['payload'] : [];
                $qAnswerKey = is_array($entry['answer_key'] ?? null) ? $entry['answer_key'] : [];
                $isStimulus = ($entry['question_type'] ?? '') === 'benar_salah_stimulus';
                $stimulusTitle = $isStimulus ? ($entry['stimulus_title'] ?? null) : null;
                $stimulusStory = $isStimulus ? ($entry['stimulus_story'] ?? null) : null;
                $friendlyTip = isset($entry['friendly_tip']) && trim((string) $entry['friendly_tip']) !== ''
                    ? trim((string) $entry['friendly_tip'])
                    : null;

                if (! $existingQuestion) {
                    $qData = [
                        'question_code' => 'SOAL-' . Str::upper(Str::random(6)),
                        'subject_id' => $exam->subject_id,
                        'target_level' => $exam->target_level ?? 'sd',
                        'question_type' => $entry['question_type'],
                        'illustration_key' => $entry['illustration_key'] ?? null,
                        'stimulus_title' => $stimulusTitle,
                        'stimulus_story' => $stimulusStory,
                        'question_text' => trim((string) $entry['question_text']),
                        'payload' => $qPayload,
                        'answer_key' => $qAnswerKey,
                        'default_points' => $points,
                        'default_seconds' => $secondsOverride,
                        'friendly_tip' => $friendlyTip,
                        'is_active' => true,
                    ];
                    $question = $this->saveBankQuestion(null, $qData, $actor)['question'];
                } else {
                    $contentChanged =
                        $existingQuestion->question_type !== $entry['question_type']
                        || (string) ($existingQuestion->stimulus_title ?? '') !== (string) ($stimulusTitle ?? '')
                        || (string) ($existingQuestion->stimulus_story ?? '') !== (string) ($stimulusStory ?? '')
                        || trim((string) $existingQuestion->question_text) !== trim((string) $entry['question_text'])
                        || ($existingQuestion->payload ?? []) != $qPayload
                        || ($existingQuestion->answer_key ?? []) != $qAnswerKey
                        || (string) ($existingQuestion->friendly_tip ?? '') !== (string) ($friendlyTip ?? '');

                    if ($contentChanged) {
                        $qData = [
                            'question_code' => $existingQuestion->question_code,
                            'subject_id' => $existingQuestion->subject_id ?? $exam->subject_id,
                            'target_level' => $existingQuestion->target_level ?? $exam->target_level ?? 'sd',
                            'question_type' => $entry['question_type'],
                            'illustration_key' => $entry['illustration_key'] ?? $existingQuestion->illustration_key,
                            'stimulus_title' => $stimulusTitle,
                            'stimulus_story' => $stimulusStory,
                            'question_text' => trim((string) $entry['question_text']),
                            'payload' => $qPayload,
                            'answer_key' => $qAnswerKey,
                            'default_points' => $points,
                            'default_seconds' => $secondsOverride ?? $existingQuestion->default_seconds,
                            'friendly_tip' => $friendlyTip,
                            'is_active' => true,
                        ];
                        $question = $this->saveBankQuestion($existingQuestion, $qData, $actor)['question'];
                    } else {
                        $question = $existingQuestion;
                    }
                }

                $item = null;
                if (! empty($entry['item_id'])) {
                    $item = ExamQuestionItem::where('online_exam_id', $exam->id)
                        ->where('id', (int) $entry['item_id'])
                        ->first();
                }
                if (! $item) {
                    $item = ExamQuestionItem::where('online_exam_id', $exam->id)
                        ->where('question_id', $question->id)
                        ->whereNotIn('id', $keptItemIds)
                        ->first();
                }

                if ($item) {
                    $item->update([
                        'question_id' => $question->id,
                        'order_num' => $orderNum,
                        'points' => $points,
                        'question_seconds_override' => $secondsOverride,
                    ]);
                } else {
                    $item = ExamQuestionItem::create([
                        'online_exam_id' => $exam->id,
                        'question_id' => $question->id,
                        'order_num' => $orderNum,
                        'points' => $points,
                        'question_seconds_override' => $secondsOverride,
                    ]);
                }

                $keptItemIds[] = $item->id;
            }

            ExamQuestionItem::where('online_exam_id', $exam->id)
                ->when(count($keptItemIds) > 0, fn ($q) => $q->whereNotIn('id', $keptItemIds))
                ->delete();

            $this->audit->record($actor, 'exam.builder_synced', 'OnlineExam', $exam->id, "Menyimpan {$exam->items()->count()} butir soal pada paket {$exam->title}");

            $fresh = $exam->fresh([
                'subject',
                'classroom',
                'items.question.subject',
                'attempts.student',
                'attempts.itemAnswers.question',
            ]);
            $fresh->items->each(fn ($it) => $it->question?->makeVisible('answer_key'));

            return $fresh;
        });
    }

    private function normalizeShortText(string $raw): string
    {
        return trim(mb_strtolower((string) preg_replace('/\s+/', ' ', $raw)));
    }
}
