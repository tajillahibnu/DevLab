<script setup lang="ts">
import { computed, nextTick, onMounted, reactive, ref } from 'vue';
import { ArrowDown, ArrowLeft, ArrowUp, Award, BarChart3, BookOpen, Check, CheckSquare, ChevronDown, Clock, Eye, EyeOff, FileEdit, Layers, Menu, Pencil, Plus, Power, Save, ScrollText, Trash2, Trophy, X } from 'lucide-vue-next';
import {
  AppButton,
  AppCheckbox,
  AppDataTable,
  AppDrawer,
  AppFilterBar,
  AppFormModal,
  AppFormSection,
  AppPageMenu,
  AppRowMenu,
  AppSelect,
  AppTabs,
  AppTextArea,
  AppTextField,
  type AppRowMenuItem,
  type AppTabItem,
} from '@/components/ui';
import { apiFetch, hasPermission } from '@/lib/api';
import { hasRichContent, richHtmlToPlain, sanitizeRichHtml } from '@/lib/richHtml';
import { useHeaderCreateActions } from '@/lib/headerActions';
import { useHeaderSearch } from '@/lib/headerSearch';
import { useHeaderWidgets } from '@/lib/headerWidgets';
import QuestionRichEditor from '../components/QuestionRichEditor.vue';

type TabKey = 'exams' | 'bank';
type ExamSubView = 'builder' | 'results' | 'analysis' | 'essays' | 'sync';
type QuestionType = 'pilihan_ganda' | 'benar_salah_stimulus' | 'benar_salah' | 'jawaban_singkat' | 'uraian';

const activeTab = ref<TabKey>('exams');
const searchQuery = useHeaderSearch('Cari ujian, token, soal bank, nama peserta, atau NISN...');

const exams = ref<any[]>([]);
const questionBank = ref<any[]>([]);
const subjects = ref<any[]>([]);
const classrooms = ref<any[]>([]);
const selectedResultExamId = ref<string | number>('');
const resultAttempts = ref<any[]>([]);
const resultLeaderboard = ref<any[]>([]);
const analysisData = ref<any | null>(null);
const analysisSort = ref<'most_wrong' | 'most_correct' | 'order'>('most_wrong');
const essayStatusFilter = ref<'all' | 'pending' | 'done'>('all');
const resultRelationFilter = ref<'all' | 'relasi_nisn' | 'nilai_umum'>('all');
const examSubjectFilter = ref<string | number>('');
const examStatusFilter = ref<'' | 'active' | 'inactive'>('');
const bankTypeFilter = ref<string>('');
const bankSubjectFilter = ref<string | number>('');

const loading = ref(false);
const saving = ref(false);
const error = ref('');
const notice = ref('');

// Modals & Drawers
const showExamModal = ref(false);
const showLibraryDrawer = ref(false);
const showBankModal = ref(false);
const attachNewQuestionToExam = ref(false);
const showEssayDrawer = ref(false);
const showReviewDrawer = ref(false);
const showDetailPageMenu = ref(false);
const reviewIndex = ref(0);
const showReviewKey = ref(false);

const librarySearch = ref('');
const librarySubjectId = ref<string | number>('');
const libraryType = ref('');

const editingExamId = ref<number | null>(null);
const activeExam = ref<any | null>(null);
const activeExamView = ref<ExamSubView | null>(null);
const detailAttempt = ref<any | null>(null);
const detailScope = ref<'all' | 'essay_only'>('all');
const detailStatusFilter = ref<'all' | 'correct' | 'wrong' | 'pending'>('all');
const expandedDetailAnswerIds = ref<Set<number>>(new Set());
const editingBankId = ref<number | null>(null);
const activeEssayAttempt = ref<any | null>(null);
const essayDrafts = ref<Record<number, { teacher_score: number; teacher_comment: string }>>({});

const activeBuilderExam = computed(() => (activeExamView.value === 'builder' ? activeExam.value : null));
interface EditorCard {
  uid: string;
  item_id: number | null;
  question_id: number | null;
  question_code: string;
  question_type: QuestionType;
  illustration_key: string;
  stimulus_title: string;
  stimulus_story: string;
  question_text: string;
  options: { A: string; B: string; C: string; D: string };
  correct_option: 'A' | 'B' | 'C' | 'D';
  correct_tf: 'Benar' | 'Salah';
  stimulus_items: { id: string; statement: string; correct: 'Benar' | 'Salah' }[];
  accepted_answers_raw: string;
  unit_suffix: string;
  rubric_guide: string;
  friendly_tip: string;
  show_tip: boolean;
  points: number;
  question_seconds_override: number | null;
}

const editorCards = ref<EditorCard[]>([]);
const editingCardUid = ref<string | null>(null);
const builderDirty = ref(false);
const activeResultsExam = computed(() => (activeExamView.value === 'results' ? activeExam.value : null));
const activeAnalysisExam = computed(() => (activeExamView.value === 'analysis' ? activeExam.value : null));
const activeEssaysExam = computed(() => (activeExamView.value === 'essays' ? activeExam.value : null));
const activeSyncExam = computed(() => (activeExamView.value === 'sync' ? activeExam.value : null));

const examDetailTabs = computed<AppTabItem[]>(() => {
  const ex = activeExam.value;
  if (!ex) return [];
  const items: AppTabItem[] = [];
  if (hasPermission('academic.grade')) {
    items.push({
      value: 'builder',
      label: 'Butir Soal',
      icon: Layers,
      count: activeExamView.value === 'builder' ? editorCards.value.length : (ex.items || []).length,
    });
  }
  items.push(
    {
      value: 'results',
      label: 'Hasil & Peringkat',
      icon: Trophy,
      count: resultLeaderboard.value.length,
    },
    {
      value: 'analysis',
      label: 'Analisa Soal',
      icon: BarChart3,
      count: sortedAnalysisItems.value.length || (ex.items || []).length,
    },
  );
  if (hasPermission('academic.grade')) {
    items.push(
      {
        value: 'essays',
        label: 'Koreksi Esai',
        icon: FileEdit,
        count: countExamPendingEssays(ex),
      },
      {
        value: 'sync',
        label: 'Sinkron Rapor',
        icon: CheckSquare,
        count: nisnAttempts.value.length,
      },
    );
  }
  return items;
});

const activeDetailTab = computed(() =>
  examDetailTabs.value.find((tab) => tab.value === (activeExamView.value || 'builder')) || examDetailTabs.value[0] || null,
);

const detailHeaderActions = computed<AppRowMenuItem[]>(() => {
  if (!activeExam.value || !hasPermission('academic.grade')) return [];
  const items: AppRowMenuItem[] = [
    {
      id: 'detail-edit-info',
      label: 'Edit Info Paket',
      icon: Pencil,
      onClick: () => openEditExam(activeExam.value),
    },
  ];
  if (activeBuilderExam.value && editorCards.value.length > 0) {
    items.push({
      id: 'detail-equalize-pts',
      label: 'Bagi Rata 100 Poin',
      icon: CheckSquare,
      onClick: equalizeEditorPoints,
    });
  }
  return items;
});

const hasDetailTabActions = computed(
  () =>
    Boolean(activeBuilderExam.value) ||
    Boolean(activeAnalysisExam.value && sortedAnalysisItems.value.length > 0) ||
    Boolean(activeSyncExam.value && hasPermission('academic.grade')),
);

const examForm = reactive({
  exam_code: '',
  title: '',
  target_level: 'sd',
  grade_label: 'Kelas 3 - 5',
  subject_id: '' as string | number,
  classroom_id: '' as string | number,
  assessment_type: 'kuis' as 'kuis' | 'uts' | 'uas',
  timing_mode: 'per_exam' as 'per_exam' | 'per_question',
  duration_minutes: 30,
  default_question_seconds: 45,
  shuffle_questions: false,
  shuffle_options: true,
  allow_anonymous_nisn: true,
  token_code: '',
  is_active: true,
  notes: '',
});

const bankForm = reactive({
  question_code: '',
  subject_id: '' as string | number,
  target_level: 'sd',
  question_type: 'pilihan_ganda' as QuestionType,
  illustration_key: '',
  stimulus_title: '',
  stimulus_story: '',
  question_text: '',
  option_a: '',
  option_b: '',
  option_c: '',
  option_d: '',
  correct_option: 'A' as 'A' | 'B' | 'C' | 'D',
  correct_tf: 'Benar' as 'Benar' | 'Salah',
  stimulus_items: [
    { id: 's1', statement: '', correct: 'Benar' as 'Benar' | 'Salah' },
    { id: 's2', statement: '', correct: 'Salah' as 'Benar' | 'Salah' },
  ],
  accepted_answers_raw: '',
  unit_suffix: '',
  rubric_guide: '',
  placeholder: '',
  default_points: 20,
  default_seconds: 45,
  friendly_tip: '',
});

const questionTypeOptions = [
  { value: 'pilihan_ganda', label: 'Pilihan Ganda (A/B/C/D)' },
  { value: 'benar_salah_stimulus', label: 'Benar / Salah dengan Stimulus Cerita' },
  { value: 'benar_salah', label: 'Benar / Salah (Tanpa Stimulus)' },
  { value: 'jawaban_singkat', label: 'Jawaban Singkat' },
  { value: 'uraian', label: 'Uraian / Esai (Koreksi Guru)' },
];

const questionTypeLabels: Record<string, string> = {
  pilihan_ganda: 'Pilihan Ganda',
  benar_salah_stimulus: 'Stimulus B/S',
  benar_salah: 'Benar / Salah',
  jawaban_singkat: 'Jawaban Singkat',
  uraian: 'Uraian Esai',
};

const pendingEssayAttempts = computed(() => {
  const list: any[] = [];
  for (const ex of exams.value) {
    for (const att of ex.attempts || []) {
      if (Number(att.essay_pending_count) > 0 || att.status === 'pending_review') {
        list.push({ ...att, exam: ex });
      }
    }
  }
  return list;
});

const totalAttemptsCount = computed(() =>
  exams.value.reduce((acc, ex) => acc + ((ex.attempts || []).length || 0), 0),
);

const tabs = computed<AppTabItem[]>(() => [
  { value: 'exams', label: 'Paket Ujian', icon: ScrollText, count: filteredExams.value.length },
  { value: 'bank', label: 'Bank Soal Reusable', icon: Layers, count: filteredBank.value.length },
]);

function countExamPendingEssays(ex: any): number {
  return (ex?.attempts || []).filter(
    (att: any) => Number(att.essay_pending_count) > 0 || att.status === 'pending_review',
  ).length;
}

const assessmentTypeLabels: Record<string, string> = {
  kuis: 'Kuis',
  uts: 'UTS / PTS',
  uas: 'UAS / PAS',
};

function examTotalPoints(ex: any): number {
  return (ex?.items || []).reduce((sum: number, item: any) => sum + Number(item.points ?? item.question?.default_points ?? 0), 0);
}

function isAttemptPendingEssay(att: any): boolean {
  return Number(att?.essay_pending_count || 0) > 0 || att?.status === 'pending_review';
}

const examEssayAttempts = computed(() =>
  resultAttempts.value
    .filter(
      (att) =>
        isAttemptPendingEssay(att) ||
        (att.item_answers || []).some((a: any) => a.question?.question_type === 'uraian'),
    )
    .sort((a, b) => Number(b.essay_pending_count || 0) - Number(a.essay_pending_count || 0)),
);

const essaySummaryStats = computed(() => {
  const pending = examEssayAttempts.value.filter(isAttemptPendingEssay).length;
  const total = examEssayAttempts.value.length;
  return {
    pending,
    done: Math.max(0, total - pending),
    total,
  };
});

const filteredEssayAttempts = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  return examEssayAttempts.value.filter((att) => {
    if (essayStatusFilter.value === 'pending' && !isAttemptPendingEssay(att)) return false;
    if (essayStatusFilter.value === 'done' && isAttemptPendingEssay(att)) return false;
    if (!q) return true;
    return [att.participant_name, att.submitted_nisn, att.attempt_code]
      .filter(Boolean)
      .some((v) => String(v).toLowerCase().includes(q));
  });
});

const essayItemsOfAttempt = computed(() =>
  (activeEssayAttempt.value?.item_answers || []).filter((a: any) => a.question?.question_type === 'uraian'),
);

const detailDrawerItems = computed(() => {
  const list = detailAttempt.value?.item_answers || [];
  if (detailScope.value === 'essay_only') {
    return list.filter((a: any) => a.question?.question_type === 'uraian');
  }
  return list;
});

function getAttemptAnswerStatus(ans: any, attempt: any = detailAttempt.value): 'correct' | 'wrong' | 'pending' {
  if (ans?.is_correct === true) return 'correct';
  if (ans?.is_correct === false) return 'wrong';
  if (ans?.teacher_score !== null && ans?.teacher_score !== undefined) {
    return Number(ans.earned_points || 0) > 0 ? 'correct' : 'wrong';
  }
  if (ans?.question?.question_type === 'uraian' && attempt && !isAttemptPendingEssay(attempt)) {
    return Number(ans.earned_points || 0) > 0 ? 'correct' : 'wrong';
  }
  return 'pending';
}

const detailStatusCounts = computed(() => {
  const items = detailDrawerItems.value;
  let correct = 0;
  let wrong = 0;
  let pending = 0;
  for (const ans of items) {
    const st = getAttemptAnswerStatus(ans);
    if (st === 'correct') correct += 1;
    else if (st === 'wrong') wrong += 1;
    else pending += 1;
  }
  return { all: items.length, correct, wrong, pending };
});

const filteredDetailDrawerItems = computed(() => {
  if (detailStatusFilter.value === 'all') return detailDrawerItems.value;
  return detailDrawerItems.value.filter((ans: any) => getAttemptAnswerStatus(ans) === detailStatusFilter.value);
});

function toggleDetailAnswerExpand(id: number) {
  const next = new Set(expandedDetailAnswerIds.value);
  if (next.has(id)) next.delete(id);
  else next.add(id);
  expandedDetailAnswerIds.value = next;
}

function detailQuestionSnippet(ans: any): string {
  const q = ans?.question;
  if (!q) return 'Butir Soal';
  if (q.question_type === 'benar_salah_stimulus' && q.payload?.stimulus_story) {
    return richHtmlToPlain(q.question_text || q.payload.stimulus_story) || 'Stimulus B/S';
  }
  return richHtmlToPlain(q.question_text) || 'Butir Soal';
}

function formatAnswerKeyPreview(ans: any): string {
  const q = ans?.question;
  const key = q?.answer_key || {};
  const qType = q?.question_type;
  if (qType === 'pilihan_ganda' && key.correct_option) {
    const txt = richHtmlToPlain(q.payload?.options?.[key.correct_option]);
    return txt ? `${key.correct_option}. ${txt}` : String(key.correct_option);
  }
  if (qType === 'benar_salah' && key.correct_tf) return String(key.correct_tf);
  if (qType === 'jawaban_singkat' && Array.isArray(key.accepted_answers) && key.accepted_answers.length) {
    return key.accepted_answers.join(' / ');
  }
  if (qType === 'benar_salah_stimulus' && key.stimulus_answers) {
    const items = q.payload?.stimulus_items || [];
    return items.length
      ? items.map((it: any, i: number) => `P${i + 1}: ${key.stimulus_answers[it.id] || '—'}`).join(' · ')
      : '';
  }
  if (qType === 'uraian' && q?.payload?.rubric_guide) {
    return String(q.payload.rubric_guide);
  }
  return '';
}

function formatScoreNum(val: any): string {
  if (val === null || val === undefined || val === '') return '—';
  const num = Number(val);
  if (Number.isNaN(num)) return String(val);
  return Number.isInteger(num) ? String(num) : String(Number(num.toFixed(2)));
}

function getAttemptEssaySummary(att: any) {
  const items = (att?.item_answers || []).filter((a: any) => a.question?.question_type === 'uraian');
  const first = items[0];
  const rawAnswer = String(first?.answer_payload?.essay || '').trim();
  const totalEarned = items.reduce((sum: number, a: any) => sum + Number(a.earned_points || 0), 0);
  const totalMax = items.reduce((sum: number, a: any) => sum + Number(a.max_points || 0), 0);
  return {
    count: items.length,
    hasAnswer: Boolean(rawAnswer),
    preview: rawAnswer || 'Belum dijawab',
    earnedText: formatScoreNum(totalEarned),
    maxText: formatScoreNum(totalMax),
    questionSnippet: first ? richHtmlToPlain(first.question?.question_text) : '',
  };
}

const detailEssayPoints = computed(() => {
  const items = (detailAttempt.value?.item_answers || []).filter((a: any) => a.question?.question_type === 'uraian');
  const earned = items.reduce((sum: number, a: any) => sum + Number(a.earned_points || 0), 0);
  const max = items.reduce((sum: number, a: any) => sum + Number(a.max_points || 0), 0);
  return {
    count: items.length,
    earned: formatScoreNum(earned),
    max: formatScoreNum(max),
  };
});

const filteredLeaderboard = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  return resultLeaderboard.value.filter((row) => {
    if (resultRelationFilter.value !== 'all' && row.storage_mode !== resultRelationFilter.value) return false;
    if (!q) return true;
    return [row.participant_name, row.attempt_code, row.submitted_nisn]
      .filter(Boolean)
      .some((v) => String(v).toLowerCase().includes(q));
  });
});

const nisnAttempts = computed(() =>
  resultAttempts.value.filter((att) => att.storage_mode === 'relasi_nisn' || Boolean(att.student_id)),
);

const nonNisnAttemptsCount = computed(() =>
  Math.max(0, resultAttempts.value.length - nisnAttempts.value.length),
);

const readyToSyncNisnAttempts = computed(() =>
  nisnAttempts.value.filter((att) => att.status === 'submitted'),
);

useHeaderWidgets(() => [
  { id: 'ex-pkg', label: 'PAKET UJIAN', value: exams.value.length, meta: 'Ujian SD aktif & konsep', tone: 'blue', icon: ScrollText },
  { id: 'ex-bnk', label: 'BANK SOAL', value: questionBank.value.length, meta: 'Reusable lintas ujian', tone: 'lavender', icon: Layers },
  { id: 'ex-att', label: 'PESERTA UJIAN', value: totalAttemptsCount.value, meta: 'NISN & Nilai Umum', tone: 'mint', icon: Award },
  { id: 'ex-ess', label: 'ANTREAN ESAI', value: pendingEssayAttempts.value.length, meta: 'Menunggu nilai guru', tone: 'yellow', icon: FileEdit },
]);

useHeaderCreateActions(() => {
  if (!hasPermission('academic.grade')) return [];
  return [
    { id: 'new-exam', label: 'Buat Paket Ujian', subtitle: 'Atur token, waktu, acak & jenis nilai', icon: ScrollText, onClick: openCreateExam },
    { id: 'new-bank', label: 'Tambah Soal ke Bank', subtitle: '5 tipe soal reusable lintas ujian', icon: Layers, onClick: openCreateBankQuestion },
  ];
});

const filteredExams = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  return exams.value.filter((ex) => {
    if (examSubjectFilter.value && String(ex.subject_id || '') !== String(examSubjectFilter.value)) return false;
    if (examStatusFilter.value === 'active' && !ex.is_active) return false;
    if (examStatusFilter.value === 'inactive' && ex.is_active) return false;
    if (!q) return true;
    return [ex.exam_code, ex.title, ex.token_code, ex.subject?.name, ex.assessment_type, ex.timing_mode]
      .filter(Boolean)
      .some((v) => String(v).toLowerCase().includes(q));
  });
});

const filteredBank = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  return questionBank.value.filter((item) => {
    if (bankTypeFilter.value && item.question_type !== bankTypeFilter.value) return false;
    if (bankSubjectFilter.value && String(item.subject_id || '') !== String(bankSubjectFilter.value)) return false;
    if (!q) return true;
    return [item.question_code, item.question_text, item.stimulus_title, item.question_type, item.subject?.name]
      .filter(Boolean)
      .some((v) => String(v).toLowerCase().includes(q));
  });
});

const availableBankToAttach = computed(() => {
  if (!activeBuilderExam.value) return [];
  const attachedIds = new Set(editorCards.value.map((c) => c.question_id).filter(Boolean));
  const qText = librarySearch.value.trim().toLowerCase();
  return questionBank.value.filter((q) => {
    if (q.is_active === false || attachedIds.has(q.id)) return false;
    if (librarySubjectId.value && String(q.subject_id || '') !== String(librarySubjectId.value)) return false;
    if (libraryType.value && q.question_type !== libraryType.value) return false;
    if (qText) {
      const hay = [q.question_code, q.question_text, q.stimulus_title, q.subject?.name]
        .filter(Boolean)
        .some((v) => String(v).toLowerCase().includes(qText));
      if (!hay) return false;
    }
    return true;
  });
});

const editorTotalPoints = computed(() =>
  editorCards.value.reduce((sum, c) => sum + Number(c.points || 0), 0),
);

const sortedAnalysisItems = computed<any[]>(() => {
  const list = [...(analysisData.value?.items || [])];
  if (analysisSort.value === 'most_wrong') {
    return list.sort((a, b) => (b.wrong_count - a.wrong_count) || (a.accuracy_pct ?? 100) - (b.accuracy_pct ?? 100) || (a.order_num - b.order_num));
  }
  if (analysisSort.value === 'most_correct') {
    return list.sort((a, b) => (b.correct_count - a.correct_count) || ((b.accuracy_pct ?? -1) - (a.accuracy_pct ?? -1)) || (a.order_num - b.order_num));
  }
  return list.sort((a, b) => a.order_num - b.order_num);
});

const currentReviewItem = computed(() => sortedAnalysisItems.value[reviewIndex.value] || null);

async function loadAll() {
  loading.value = true;
  error.value = '';
  try {
    const [exRes, bnkRes, ovRes] = await Promise.all([
      apiFetch('/api/academic/exams'),
      apiFetch('/api/academic/question-bank'),
      apiFetch('/api/academic/overview'),
    ]);
    exams.value = exRes.exams || [];
    questionBank.value = bnkRes.questions || [];
    subjects.value = ovRes.subjects || [];
    classrooms.value = ovRes.classrooms || [];

    if (!examForm.subject_id && subjects.value.length) examForm.subject_id = subjects.value[0].id;
    if (!bankForm.subject_id && subjects.value.length) bankForm.subject_id = subjects.value[0].id;

    if (activeExam.value) {
      activeExam.value = exams.value.find((e) => e.id === activeExam.value.id) || null;
      if (!activeExam.value) {
        activeExamView.value = null;
      } else if (activeExamView.value === 'builder' && !builderDirty.value) {
        loadBuilderCards(activeExam.value);
      }
    }

    const examIdToLoad = activeExam.value?.id || selectedResultExamId.value || exams.value[0]?.id || '';
    if (examIdToLoad) {
      selectedResultExamId.value = examIdToLoad;
      const tasks: Promise<any>[] = [loadExamAttempts(examIdToLoad)];
      if (activeExamView.value === 'analysis') {
        tasks.push(loadExamAnalysis(examIdToLoad));
      }
      await Promise.all(tasks);
      if (detailAttempt.value) {
        detailAttempt.value = resultAttempts.value.find((a) => a.attempt_code === detailAttempt.value.attempt_code) || null;
      }
      if (activeEssayAttempt.value) {
        activeEssayAttempt.value = resultAttempts.value.find((a) => a.attempt_code === activeEssayAttempt.value.attempt_code) || null;
      }
    }
  } catch (err: any) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}

async function loadExamAttempts(examId: string | number) {
  if (!examId) return;
  try {
    const res = await apiFetch(`/api/academic/exams/${examId}/attempts`);
    resultAttempts.value = res.attempts || [];
    resultLeaderboard.value = res.leaderboard?.top || [];
  } catch (err: any) {
    error.value = err.message;
  }
}

async function loadExamAnalysis(examId: string | number) {
  if (!examId) return;
  try {
    analysisData.value = await apiFetch(`/api/academic/exams/${examId}/analysis`);
  } catch (err: any) {
    error.value = err.message;
  }
}

function openClassroomReview(idx = 0) {
  if (!sortedAnalysisItems.value.length) return;
  reviewIndex.value = Math.max(0, Math.min(sortedAnalysisItems.value.length - 1, idx));
  showReviewKey.value = false;
  showReviewDrawer.value = true;
}

function stepReview(delta: number) {
  const next = reviewIndex.value + delta;
  if (next < 0 || next >= sortedAnalysisItems.value.length) return;
  reviewIndex.value = next;
  showReviewKey.value = false;
}

function openCreateExam() {
  editingExamId.value = null;
  Object.assign(examForm, {
    exam_code: `UJN-SD-${String(exams.value.length + 1).padStart(2, '0')}`,
    title: '',
    target_level: 'sd',
    grade_label: 'Kelas 3 - 5',
    subject_id: subjects.value[0]?.id || '',
    classroom_id: '',
    assessment_type: 'kuis',
    timing_mode: 'per_exam',
    duration_minutes: 30,
    default_question_seconds: 45,
    shuffle_questions: false,
    shuffle_options: true,
    allow_anonymous_nisn: true,
    token_code: `SD${Math.floor(100 + Math.random() * 900)}`,
    is_active: true,
    notes: '',
  });
  showExamModal.value = true;
}

function openEditExam(ex: any) {
  editingExamId.value = ex.id;
  Object.assign(examForm, {
    exam_code: ex.exam_code,
    title: ex.title,
    target_level: ex.target_level || 'sd',
    grade_label: ex.grade_label || '',
    subject_id: ex.subject_id,
    classroom_id: ex.classroom_id || '',
    assessment_type: ex.assessment_type || 'kuis',
    timing_mode: ex.timing_mode || 'per_exam',
    duration_minutes: ex.duration_minutes ?? 30,
    default_question_seconds: ex.default_question_seconds ?? 45,
    shuffle_questions: Boolean(ex.shuffle_questions),
    shuffle_options: Boolean(ex.shuffle_options),
    allow_anonymous_nisn: ex.allow_anonymous_nisn ?? true,
    token_code: ex.token_code,
    is_active: Boolean(ex.is_active),
    notes: ex.notes || '',
  });
  showExamModal.value = true;
}

async function submitExam() {
  saving.value = true;
  error.value = '';
  try {
    const body = {
      ...examForm,
      subject_id: Number(examForm.subject_id),
      classroom_id: examForm.classroom_id ? Number(examForm.classroom_id) : null,
      default_question_seconds: examForm.timing_mode === 'per_question' ? Number(examForm.default_question_seconds || 45) : null,
    };
    if (editingExamId.value) {
      await apiFetch(`/api/academic/exams/${editingExamId.value}`, { method: 'PATCH', body: JSON.stringify(body) });
      notice.value = 'Paket ujian berhasil diperbarui.';
    } else {
      await apiFetch('/api/academic/exams', { method: 'POST', body: JSON.stringify(body) });
      notice.value = 'Paket ujian baru berhasil dibuat.';
    }
    showExamModal.value = false;
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    saving.value = false;
  }
}

async function toggleExamActive(ex: any) {
  error.value = '';
  try {
    await apiFetch(`/api/academic/exams/${ex.id}`, {
      method: 'PATCH',
      body: JSON.stringify({
        exam_code: ex.exam_code,
        title: ex.title,
        target_level: ex.target_level,
        subject_id: ex.subject_id,
        assessment_type: ex.assessment_type,
        timing_mode: ex.timing_mode,
        duration_minutes: ex.duration_minutes,
        token_code: ex.token_code,
        is_active: !ex.is_active,
      }),
    });
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function deleteExam(ex: any) {
  if (!window.confirm(`Hapus paket ujian "${ex.title}"?`)) return;
  try {
    await apiFetch(`/api/academic/exams/${ex.id}`, { method: 'DELETE' });
    notice.value = 'Paket ujian dihapus.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

function openExamDetail(ex: any) {
  openExamSubView(ex, hasPermission('academic.grade') ? 'builder' : 'results');
}

function switchDetailTab(nextView: string) {
  if (!activeExam.value) return;
  showDetailPageMenu.value = false;
  const target = nextView as ExamSubView;
  if (target === activeExamView.value) return;
  if (activeExamView.value === 'builder' && builderDirty.value) {
    if (!window.confirm('Ada perubahan soal yang belum disimpan. Pindah halaman tanpa menyimpan?')) return;
    builderDirty.value = false;
  }
  openExamSubView(activeExam.value, target);
}

function openExamSubView(ex: any, view: ExamSubView) {
  activeExam.value = ex;
  activeExamView.value = view;
  activeTab.value = 'exams';
  showDetailPageMenu.value = false;
  showLibraryDrawer.value = false;
  detailAttempt.value = null;
  showReviewDrawer.value = false;
  showEssayDrawer.value = false;
  activeEssayAttempt.value = null;
  selectedResultExamId.value = ex.id;
  if (view === 'builder') {
    librarySearch.value = '';
    librarySubjectId.value = ex.subject_id || '';
    libraryType.value = '';
    loadBuilderCards(ex);
    void loadExamAttempts(ex.id);
  } else if (view === 'results' || view === 'essays' || view === 'sync') {
    if (view === 'essays') essayStatusFilter.value = 'all';
    if (view === 'results') resultRelationFilter.value = 'all';
    void loadExamAttempts(ex.id);
  } else if (view === 'analysis') {
    void loadExamAnalysis(ex.id);
    void loadExamAttempts(ex.id);
  }
}

function closeExamSubView() {
  if (activeExamView.value === 'builder' && builderDirty.value) {
    if (!window.confirm('Ada perubahan soal yang belum disimpan. Keluar tanpa menyimpan?')) return;
  }
  showDetailPageMenu.value = false;
  showLibraryDrawer.value = false;
  detailAttempt.value = null;
  showReviewDrawer.value = false;
  showEssayDrawer.value = false;
  activeEssayAttempt.value = null;
  activeExam.value = null;
  activeExamView.value = null;
  builderDirty.value = false;
}

function findAttemptByCode(attemptCode: string) {
  return resultAttempts.value.find((a) => a.attempt_code === attemptCode) || null;
}

function openAttemptDetailView(att: any, scope: 'all' | 'essay_only' = 'all') {
  detailScope.value = scope;
  detailAttempt.value = att;
  detailStatusFilter.value = 'all';
  if (scope === 'essay_only') {
    const essayIds = (att?.item_answers || [])
      .filter((a: any) => a.question?.question_type === 'uraian')
      .map((a: any) => Number(a.id));
    expandedDetailAnswerIds.value = new Set(essayIds);
  } else {
    expandedDetailAnswerIds.value = new Set();
  }
}

function openAttemptDetail(attemptCode: string) {
  const found = findAttemptByCode(attemptCode);
  if (found) openAttemptDetailView(found, 'all');
}

function resultRowActions(row: any): AppRowMenuItem[] {
  const att = findAttemptByCode(row.attempt_code);
  const items: AppRowMenuItem[] = [
    {
      id: `det-${row.attempt_code}`,
      label: 'Lihat Detail Jawaban',
      icon: Eye,
      onClick: () => openAttemptDetail(row.attempt_code),
    },
  ];
  if (hasPermission('academic.grade') && att && (att.item_answers || []).some((a: any) => a.question?.question_type === 'uraian')) {
    items.push({
      id: `grd-${row.attempt_code}`,
      label: row.has_pending_essay ? 'Koreksi Esai' : 'Edit Nilai Esai',
      icon: FileEdit,
      onClick: () => openEssayGrading(att),
    });
  }
  return items;
}

function formatParticipantAnswer(ans: any): string {
  const p = ans?.answer_payload || {};
  const qType = ans?.question?.question_type;
  if (qType === 'pilihan_ganda') {
    if (!p.choice) return 'Belum dijawab';
    const optText = richHtmlToPlain(ans.question?.payload?.options?.[p.choice]);
    return optText ? `${p.choice}. ${optText}` : String(p.choice);
  }
  if (qType === 'benar_salah') return p.tf || 'Belum dijawab';
  if (qType === 'benar_salah_stimulus') {
    const map = p.stimulus || {};
    const items = ans.question?.payload?.stimulus_items || [];
    if (!Object.keys(map).length) return 'Belum dijawab';
    return items.length
      ? items.map((it: any, i: number) => `P${i + 1}: ${map[it.id] || '—'}`).join(' · ')
      : Object.entries(map).map(([k, v]) => `${k}: ${v}`).join(' · ');
  }
  if (qType === 'jawaban_singkat') return p.text || 'Belum dijawab';
  if (qType === 'uraian') return p.essay || 'Belum dijawab';
  return 'Belum dijawab';
}

let cardUidCounter = 0;

function nextCardUid(): string {
  cardUidCounter += 1;
  return `card-${Date.now()}-${cardUidCounter}`;
}

function questionToEditorCard(q: any, item: any = null): EditorCard {
  const bankMatch = q?.id ? questionBank.value.find((b) => b.id === q.id) : null;
  const payload = q?.payload || bankMatch?.payload || {};
  const key = q?.answer_key || bankMatch?.answer_key || {};
  const opts = payload.options || {};
  const qType: QuestionType = (q?.question_type || 'pilihan_ganda') as QuestionType;
  const rawStimulus = Array.isArray(payload.stimulus_items) && payload.stimulus_items.length
    ? payload.stimulus_items.map((st: any, idx: number) => ({
        id: st.id || `s${idx + 1}`,
        statement: st.statement || '',
        correct: (key.stimulus_answers?.[st.id] || st.correct || 'Benar') as 'Benar' | 'Salah',
      }))
    : [{ id: 's1', statement: '', correct: 'Benar' as const }];

  return {
    uid: nextCardUid(),
    item_id: item?.id ?? null,
    question_id: q?.id ?? null,
    question_code: q?.question_code || '',
    question_type: qType,
    illustration_key: q?.illustration_key || '',
    stimulus_title: q?.stimulus_title || '',
    stimulus_story: q?.stimulus_story || '',
    question_text: q?.question_text || '',
    options: {
      A: String(opts.A || ''),
      B: String(opts.B || ''),
      C: String(opts.C || ''),
      D: String(opts.D || ''),
    },
    correct_option: (key.correct_option || 'A') as 'A' | 'B' | 'C' | 'D',
    correct_tf: (key.correct_tf || 'Benar') as 'Benar' | 'Salah',
    stimulus_items: rawStimulus,
    accepted_answers_raw: Array.isArray(key.accepted_answers) ? key.accepted_answers.join(', ') : '',
    unit_suffix: String(payload.unit_suffix || ''),
    rubric_guide: String(payload.rubric_guide || ''),
    friendly_tip: String(q?.friendly_tip || ''),
    show_tip: Boolean(q?.friendly_tip),
    points: Number(item?.points ?? q?.default_points ?? 20),
    question_seconds_override: item?.question_seconds_override ?? q?.default_seconds ?? null,
  };
}

function loadBuilderCards(ex: any) {
  const items = [...(ex?.items || [])].sort((a, b) => (a.order_num || 0) - (b.order_num || 0));
  editorCards.value = items.map((it) => questionToEditorCard(it.question, it));
  editingCardUid.value = null;
  builderDirty.value = false;
}

function addInlineQuestion(type: QuestionType) {
  const defaultPts = editorCards.value.length === 0 ? 20 : Number(editorCards.value[editorCards.value.length - 1]?.points || 20);
  const newCard: EditorCard = {
    uid: nextCardUid(),
    item_id: null,
    question_id: null,
    question_code: '',
    question_type: type,
    illustration_key: '',
    stimulus_title: '',
    stimulus_story: '',
    question_text: '',
    options: { A: '', B: '', C: '', D: '' },
    correct_option: 'A',
    correct_tf: 'Benar',
    stimulus_items: [{ id: 's1', statement: '', correct: 'Benar' }],
    accepted_answers_raw: '',
    unit_suffix: '',
    rubric_guide: '',
    friendly_tip: '',
    show_tip: false,
    points: defaultPts,
    question_seconds_override: null,
  };
  editorCards.value.push(newCard);
  editingCardUid.value = newCard.uid;
  builderDirty.value = true;
  void nextTick(() => {
    const el = document.getElementById(`editor-card-${newCard.uid}`);
    el?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    const richBody = el?.querySelector('.q-rich-body') as HTMLElement | null;
    richBody?.focus();
  });
}

function attachQuestionToDraft(q: any) {
  const card = questionToEditorCard(q, null);
  editorCards.value.push(card);
  editingCardUid.value = null;
  builderDirty.value = true;
  notice.value = `Soal ${q.question_code} ditambahkan ke lembar editor. Klik "Simpan Paket" untuk menyimpan perubahan.`;
}

function openCardForEdit(uid: string) {
  editingCardUid.value = uid;
}

function doneEditingCard() {
  editingCardUid.value = null;
}

function moveCard(idx: number, delta: -1 | 1) {
  const target = idx + delta;
  if (target < 0 || target >= editorCards.value.length) return;
  const list = [...editorCards.value];
  const [moved] = list.splice(idx, 1);
  list.splice(target, 0, moved);
  editorCards.value = list;
  builderDirty.value = true;
}

function removeCard(idx: number) {
  const removed = editorCards.value[idx];
  editorCards.value.splice(idx, 1);
  if (removed && editingCardUid.value === removed.uid) {
    editingCardUid.value = null;
  }
  builderDirty.value = true;
}

function cardRowActions(card: EditorCard, idx: number, isEditing: boolean): AppRowMenuItem[] {
  const items: AppRowMenuItem[] = [];
  items.push(
    isEditing
      ? { id: `c-view-${card.uid}`, label: 'Selesai Edit', icon: Check, onClick: doneEditingCard }
      : { id: `c-edit-${card.uid}`, label: 'Edit Soal', icon: Pencil, onClick: () => openCardForEdit(card.uid) },
  );
  if (idx > 0) {
    items.push({ id: `c-up-${card.uid}`, label: 'Naikkan Urutan', icon: ArrowUp, onClick: () => moveCard(idx, -1) });
  }
  if (idx < editorCards.value.length - 1) {
    items.push({ id: `c-dn-${card.uid}`, label: 'Turunkan Urutan', icon: ArrowDown, onClick: () => moveCard(idx, 1) });
  }
  items.push({ id: `c-del-${card.uid}`, label: 'Hapus Soal', icon: Trash2, danger: true, onClick: () => removeCard(idx) });
  return items;
}

function addCardStimulusRow(card: EditorCard) {
  card.stimulus_items.push({
    id: `s${card.stimulus_items.length + 1}`,
    statement: '',
    correct: 'Benar',
  });
  builderDirty.value = true;
}

function removeCardStimulusRow(card: EditorCard, sIdx: number) {
  if (card.stimulus_items.length <= 1) return;
  card.stimulus_items.splice(sIdx, 1);
  builderDirty.value = true;
}

function equalizeEditorPoints() {
  const count = editorCards.value.length;
  if (!count) return;
  const base = Math.floor(100 / count);
  const rem = 100 % count;
  editorCards.value.forEach((c, idx) => {
    c.points = base + (idx < rem ? 1 : 0);
  });
  builderDirty.value = true;
  notice.value = 'Bobot seluruh soal dibagi rata menjadi total 100 poin. Klik "Simpan Paket" untuk menyimpan.';
}

async function saveExamBuilder() {
  if (!activeBuilderExam.value) return;
  error.value = '';

  for (let i = 0; i < editorCards.value.length; i += 1) {
    const c = editorCards.value[i];
    const num = i + 1;
    if (c.question_type !== 'benar_salah_stimulus' && !hasRichContent(c.question_text)) {
      error.value = `Soal #${num}: Pertanyaan atau gambar soal wajib diisi.`;
      editingCardUid.value = c.uid;
      void nextTick(() => document.getElementById(`editor-card-${c.uid}`)?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
      return;
    }
    if (c.question_type === 'pilihan_ganda') {
      if (!hasRichContent(c.options.A) || !hasRichContent(c.options.B) || !hasRichContent(c.options.C) || !hasRichContent(c.options.D)) {
        error.value = `Soal #${num}: Keempat pilihan A, B, C, D wajib diisi teks atau gambar.`;
        editingCardUid.value = c.uid;
        void nextTick(() => document.getElementById(`editor-card-${c.uid}`)?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
        return;
      }
    } else if (c.question_type === 'benar_salah_stimulus') {
      const cleanSt = c.stimulus_items.filter((st) => hasRichContent(st.statement));
      if (!hasRichContent(c.stimulus_story) || !cleanSt.length) {
        error.value = `Soal #${num}: Deskripsi stimulus dan minimal 1 soal pernyataan wajib diisi.`;
        editingCardUid.value = c.uid;
        void nextTick(() => document.getElementById(`editor-card-${c.uid}`)?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
        return;
      }
    } else if (c.question_type === 'jawaban_singkat') {
      const accepted = c.accepted_answers_raw.split(',').map((s) => s.trim()).filter(Boolean);
      if (!accepted.length) {
        error.value = `Soal #${num}: Kunci jawaban singkat wajib diisi.`;
        editingCardUid.value = c.uid;
        void nextTick(() => document.getElementById(`editor-card-${c.uid}`)?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
        return;
      }
    }
  }

  saving.value = true;
  try {
    const items = editorCards.value.map((c) => {
      let payload: Record<string, any> = {};
      let answer_key: Record<string, any> = {};

      if (c.question_type === 'pilihan_ganda') {
        payload = {
          options: {
            A: sanitizeRichHtml(c.options.A),
            B: sanitizeRichHtml(c.options.B),
            C: sanitizeRichHtml(c.options.C),
            D: sanitizeRichHtml(c.options.D),
          },
        };
        answer_key = { correct_option: c.correct_option };
      } else if (c.question_type === 'benar_salah') {
        answer_key = { correct_tf: c.correct_tf };
      } else if (c.question_type === 'benar_salah_stimulus') {
        const filtered = c.stimulus_items.filter((st) => hasRichContent(st.statement));
        const cleanItems = filtered.map((st, sIdx) => ({
          id: st.id || `s${sIdx + 1}`,
          statement: sanitizeRichHtml(st.statement),
        }));
        payload = { stimulus_items: cleanItems };
        answer_key = {
          stimulus_answers: Object.fromEntries(
            filtered.map((st, sIdx) => [st.id || `s${sIdx + 1}`, st.correct]),
          ),
        };
      } else if (c.question_type === 'jawaban_singkat') {
        payload = { unit_suffix: c.unit_suffix.trim() || null };
        answer_key = {
          accepted_answers: c.accepted_answers_raw.split(',').map((s) => s.trim()).filter(Boolean),
        };
      } else if (c.question_type === 'uraian') {
        payload = { rubric_guide: c.rubric_guide.trim() || null };
      }

      return {
        item_id: c.item_id,
        question_id: c.question_id,
        question_type: c.question_type,
        illustration_key: c.illustration_key || null,
        stimulus_title: null,
        stimulus_story: c.question_type === 'benar_salah_stimulus' ? sanitizeRichHtml(c.stimulus_story) : null,
        question_text:
          c.question_type === 'benar_salah_stimulus'
            ? sanitizeRichHtml(c.question_text) || 'Tentukan Benar atau Salah berdasarkan stimulus di atas:'
            : sanitizeRichHtml(c.question_text),
        payload,
        answer_key,
        friendly_tip: hasRichContent(c.friendly_tip) ? sanitizeRichHtml(c.friendly_tip) : null,
        points: Math.max(1, Number(c.points || 10)),
        question_seconds_override: c.question_seconds_override ? Number(c.question_seconds_override) : null,
      };
    });

    const res = await apiFetch(`/api/academic/exams/${activeBuilderExam.value.id}/builder-sync`, {
      method: 'PUT',
      body: JSON.stringify({ items }),
    });
    builderDirty.value = false;
    notice.value = `Berhasil menyimpan ${items.length} soal pada paket "${activeBuilderExam.value.title}".`;
    await loadAll();
    if (res.exam) {
      activeExam.value = res.exam;
      loadBuilderCards(res.exam);
    }
  } catch (err: any) {
    error.value = err.message;
  } finally {
    saving.value = false;
  }
}

const keepCreatingAnother = ref(false);

function resetQuestionFields(preserveType = false) {
  const prevType = bankForm.question_type;
  Object.assign(bankForm, {
    question_code: '',
    question_type: preserveType ? prevType : 'pilihan_ganda',
    illustration_key: '',
    stimulus_title: '',
    stimulus_story: '',
    question_text: '',
    option_a: '',
    option_b: '',
    option_c: '',
    option_d: '',
    correct_option: 'A',
    correct_tf: 'Benar',
    stimulus_items: [
      { id: 's1', statement: '', correct: 'Benar' },
      { id: 's2', statement: '', correct: 'Salah' },
    ],
    accepted_answers_raw: '',
    unit_suffix: '',
    rubric_guide: '',
    placeholder: '',
    default_points: 10,
    default_seconds: null,
    friendly_tip: '',
  });
}

function openCreateBankQuestion(presetSubjectId: string | number = '', autoAttach = false) {
  editingBankId.value = null;
  attachNewQuestionToExam.value = autoAttach;
  keepCreatingAnother.value = false;
  bankForm.subject_id = presetSubjectId || subjects.value[0]?.id || '';
  bankForm.target_level = activeBuilderExam.value?.target_level || 'sd';
  resetQuestionFields(false);
  showBankModal.value = true;
}

function openEditBankQuestion(q: any) {
  editingBankId.value = q.id;
  const payload = q.payload || {};
  const key = q.answer_key || {};
  const opts = payload.options || {};
  Object.assign(bankForm, {
    question_code: q.question_code || '',
    subject_id: q.subject_id || '',
    target_level: q.target_level || 'sd',
    question_type: q.question_type || 'pilihan_ganda',
    illustration_key: q.illustration_key || '',
    stimulus_title: q.stimulus_title || '',
    stimulus_story: q.stimulus_story || '',
    question_text: q.question_text || '',
    option_a: opts.A || '',
    option_b: opts.B || '',
    option_c: opts.C || '',
    option_d: opts.D || '',
    correct_option: key.correct_option || 'A',
    correct_tf: key.correct_tf || 'Benar',
    stimulus_items: Array.isArray(payload.stimulus_items) && payload.stimulus_items.length
      ? payload.stimulus_items.map((it: any, idx: number) => ({
          id: it.id || `s${idx + 1}`,
          statement: it.statement || '',
          correct: key.stimulus_answers?.[it.id] || it.correct || 'Benar',
        }))
      : [{ id: 's1', statement: '', correct: 'Benar' }],
    accepted_answers_raw: Array.isArray(key.accepted_answers) ? key.accepted_answers.join(', ') : '',
    unit_suffix: payload.unit_suffix || '',
    rubric_guide: payload.rubric_guide || '',
    placeholder: payload.placeholder || '',
    default_points: q.default_points ?? 20,
    default_seconds: q.default_seconds ?? 45,
    friendly_tip: q.friendly_tip || '',
  });
  showBankModal.value = true;
}

function addStimulusRow() {
  bankForm.stimulus_items.push({
    id: `s${bankForm.stimulus_items.length + 1}`,
    statement: '',
    correct: 'Benar',
  });
}

function removeStimulusRow(idx: number) {
  if (bankForm.stimulus_items.length <= 1) return;
  bankForm.stimulus_items.splice(idx, 1);
}

async function submitBankQuestion() {
  saving.value = true;
  error.value = '';
  try {
    let payload: Record<string, any> = {};
    let answer_key: Record<string, any> = {};

    if (bankForm.question_type === 'pilihan_ganda') {
      payload = {
        options: {
          A: sanitizeRichHtml(bankForm.option_a),
          B: sanitizeRichHtml(bankForm.option_b),
          C: sanitizeRichHtml(bankForm.option_c),
          D: sanitizeRichHtml(bankForm.option_d),
        },
      };
      answer_key = { correct_option: bankForm.correct_option };
    } else if (bankForm.question_type === 'benar_salah') {
      answer_key = { correct_tf: bankForm.correct_tf };
    } else if (bankForm.question_type === 'benar_salah_stimulus') {
      const filtered = bankForm.stimulus_items.filter((it) => hasRichContent(it.statement));
      const cleanItems = filtered.map((it, idx) => ({
        id: it.id || `s${idx + 1}`,
        statement: sanitizeRichHtml(it.statement),
        correct: it.correct,
      }));
      payload = { stimulus_items: cleanItems };
      answer_key = {
        stimulus_answers: Object.fromEntries(cleanItems.map((it) => [it.id, it.correct])),
      };
    } else if (bankForm.question_type === 'jawaban_singkat') {
      payload = { unit_suffix: bankForm.unit_suffix || null, placeholder: bankForm.placeholder || null };
      answer_key = {
        accepted_answers: bankForm.accepted_answers_raw.split(',').map((s) => s.trim()).filter(Boolean),
      };
    } else if (bankForm.question_type === 'uraian') {
      payload = { rubric_guide: bankForm.rubric_guide || null, placeholder: bankForm.placeholder || null };
      answer_key = {};
    }

    const resolvedSubjectId = attachNewQuestionToExam.value && activeBuilderExam.value
      ? activeBuilderExam.value.subject_id
      : (bankForm.subject_id ? Number(bankForm.subject_id) : null);

    const body = {
      question_code: editingBankId.value ? (bankForm.question_code || null) : null,
      subject_id: resolvedSubjectId,
      target_level: attachNewQuestionToExam.value && activeBuilderExam.value
        ? (activeBuilderExam.value.target_level || 'sd')
        : bankForm.target_level,
      question_type: bankForm.question_type,
      illustration_key: bankForm.illustration_key || null,
      stimulus_title: null,
      stimulus_story: bankForm.question_type === 'benar_salah_stimulus' ? sanitizeRichHtml(bankForm.stimulus_story) : null,
      question_text:
        bankForm.question_type === 'benar_salah_stimulus'
          ? sanitizeRichHtml(bankForm.question_text) || 'Tentukan Benar atau Salah berdasarkan stimulus di atas:'
          : sanitizeRichHtml(bankForm.question_text),
      payload,
      answer_key,
      default_points: Number(bankForm.default_points || 10),
      default_seconds: bankForm.default_seconds ? Number(bankForm.default_seconds) : null,
      friendly_tip: hasRichContent(bankForm.friendly_tip) ? sanitizeRichHtml(bankForm.friendly_tip) : null,
    };

    if (editingBankId.value) {
      const res = await apiFetch(`/api/academic/question-bank/${editingBankId.value}`, { method: 'PATCH', body: JSON.stringify(body) });
      notice.value = res.forked
        ? 'Soal sudah pernah dipakai ujian; sistem membuat revisi baru di Bank Soal untuk menjaga histori nilai.'
        : 'Soal Bank berhasil diperbarui.';
      showBankModal.value = false;
    } else {
      const created = await apiFetch('/api/academic/question-bank', { method: 'POST', body: JSON.stringify(body) });
      if (attachNewQuestionToExam.value && activeBuilderExam.value && created.question?.id) {
        await apiFetch(`/api/academic/exams/${activeBuilderExam.value.id}/items`, {
          method: 'POST',
          body: JSON.stringify({ question_id: created.question.id, points: 10 }),
        });
        notice.value = `Soal ${created.question.question_code} ditambahkan ke paket ujian.`;
      } else {
        notice.value = 'Soal baru berhasil disimpan ke Bank Soal reusable.';
      }

      if (keepCreatingAnother.value) {
        keepCreatingAnother.value = false;
        resetQuestionFields(true);
      } else {
        attachNewQuestionToExam.value = false;
        showBankModal.value = false;
      }
    }
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    saving.value = false;
  }
}

async function deleteBankQuestion(q: any) {
  if (!window.confirm(`Hapus/arsipkan soal "${q.question_code}"?`)) return;
  try {
    const res = await apiFetch(`/api/academic/question-bank/${q.id}`, { method: 'DELETE' });
    notice.value = res.archived ? 'Soal diarsipkan karena terhubung ke paket ujian.' : 'Soal berhasil dihapus dari bank.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

function openEssayGrading(att: any) {
  detailAttempt.value = null;
  activeEssayAttempt.value = att;
  const drafts: Record<number, { teacher_score: number; teacher_comment: string }> = {};
  for (const ans of att.item_answers || []) {
    if (ans.question?.question_type === 'uraian') {
      drafts[ans.id] = {
        teacher_score: ans.teacher_score !== null ? Number(ans.teacher_score) : Number(ans.max_points || 0),
        teacher_comment: ans.teacher_comment || '',
      };
    }
  }
  essayDrafts.value = drafts;
  showEssayDrawer.value = true;
}

async function submitEssayGrades() {
  if (!activeEssayAttempt.value) return;
  saving.value = true;
  error.value = '';
  try {
    const grades = Object.entries(essayDrafts.value).map(([id, val]) => ({
      attempt_answer_id: Number(id),
      teacher_score: Number(val.teacher_score),
      teacher_comment: val.teacher_comment || null,
    }));
    await apiFetch(`/api/academic/exam-attempts/${activeEssayAttempt.value.id}/grade-essays`, {
      method: 'POST',
      body: JSON.stringify({ grades }),
    });
    showEssayDrawer.value = false;
    activeEssayAttempt.value = null;
    notice.value = 'Nilai uraian berhasil disimpan & skor akhir diperbarui.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    saving.value = false;
  }
}

async function syncAssessmentsForExam(examId: string | number) {
  if (!examId) return;
  saving.value = true;
  error.value = '';
  try {
    const res = await apiFetch(`/api/academic/exams/${examId}/sync-assessments`, { method: 'POST' });
    notice.value = `Berhasil menyinkronkan ${res.synced_count} nilai siswa ber-NISN ke daftar Nilai & Rapor.`;
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    saving.value = false;
  }
}

function examRowActions(ex: any): AppRowMenuItem[] {
  const items: AppRowMenuItem[] = [
    {
      id: `detail-${ex.id}`,
      label: 'Buka Detail Paket',
      icon: Eye,
      onClick: () => openExamDetail(ex),
    },
  ];
  if (hasPermission('academic.grade')) {
    items.push(
      {
        id: `edit-${ex.id}`,
        label: 'Edit Paket Ujian',
        icon: Pencil,
        onClick: () => openEditExam(ex),
      },
      {
        id: `toggle-${ex.id}`,
        label: ex.is_active ? 'Tutup Sesi Ujian' : 'Buka Sesi Ujian',
        icon: Power,
        onClick: () => toggleExamActive(ex),
      },
      {
        id: `del-${ex.id}`,
        label: 'Hapus Paket Ujian',
        icon: Trash2,
        danger: true,
        onClick: () => deleteExam(ex),
      },
    );
  }
  return items;
}

function bankRowActions(q: any): AppRowMenuItem[] {
  if (!hasPermission('academic.grade')) return [];
  return [
    {
      id: `edit-q-${q.id}`,
      label: 'Edit Soal Bank',
      icon: Pencil,
      onClick: () => openEditBankQuestion(q),
    },
    {
      id: `del-q-${q.id}`,
      label: 'Hapus / Arsipkan',
      icon: Trash2,
      danger: true,
      onClick: () => deleteBankQuestion(q),
    },
  ];
}

onMounted(loadAll);
</script>

<template>
  <section class="page-stack">
    <p v-if="error" class="alert-err">{{ error }}</p>
    <p v-if="notice" class="alert-ok">{{ notice }}</p>

    <div v-if="!activeExam" class="toolbar-row">
      <AppTabs v-model="activeTab" :items="tabs" />
    </div>

    <!-- TAB 1: PAKET UJIAN / WORKSPACE SUB-VIEW FULL-WIDTH -->
    <template v-if="activeTab === 'exams'">
      <AppDataTable v-if="!activeExam" class="exam-compact-table" title="Daftar Paket & Sesi Ujian Online" :is-empty="filteredExams.length === 0" empty-text="Belum ada paket ujian online.">
        <template #filters>
          <AppFilterBar
            :loading="loading"
            :has-active="Boolean(examSubjectFilter || examStatusFilter)"
            @reload="loadAll"
            @reset="examSubjectFilter = ''; examStatusFilter = ''"
          >
            <AppSelect
              v-model="examSubjectFilter"
              variant="filter"
              prefix-label="Mapel"
              clearable
              placeholder="Semua"
              :options="[{ value: '', label: 'Semua Mapel' }, ...subjects.map((s) => ({ value: String(s.id), label: s.name }))]"
            />
            <AppSelect
              v-model="examStatusFilter"
              variant="filter"
              prefix-label="Status"
              clearable
              placeholder="Semua"
              :options="[
                { value: '', label: 'Semua' },
                { value: 'active', label: 'Aktif' },
                { value: 'inactive', label: 'Nonaktif' },
              ]"
            />
          </AppFilterBar>
        </template>
        <template #head>
          <tr>
            <th>Token</th>
            <th>Paket Ujian</th>
            <th>Pengaturan</th>
            <th class="analysis-nowrap">Soal &amp; Peserta</th>
            <th class="analysis-nowrap">Status</th>
            <th class="analysis-nowrap">Aksi</th>
          </tr>
        </template>
        <template #body>
          <tr v-for="ex in filteredExams" :key="ex.id">
            <td class="analysis-nowrap">
              <span class="exam-token-tag mono">{{ ex.token_code }}</span>
              <div class="sub mono" style="margin-top:4px">{{ ex.exam_code }}</div>
            </td>
            <td>
              <button type="button" class="exam-title-link" @click="openExamDetail(ex)">
                {{ ex.title }}
              </button>
              <div class="sub">
                {{ ex.subject?.name || '—' }} · {{ ex.grade_label || ex.target_level.toUpperCase() }} ·
                {{ ex.classroom?.name || 'Semua Rombel' }}
              </div>
              <div v-if="ex.notes" class="exam-note-snippet">{{ ex.notes }}</div>
            </td>
            <td>
              <div class="exam-setting-tags">
                <span class="card-meta-tag">{{ String(ex.assessment_type).toUpperCase() }}</span>
                <span class="card-meta-tag mono">
                  {{ ex.timing_mode === 'per_question'
                    ? `Per Soal · ${ex.default_question_seconds || 45} dtk`
                    : `Per Ujian · ${ex.duration_minutes} mnt` }}
                </span>
              </div>
              <div class="sub exam-settings-sub">
                {{ ex.shuffle_questions ? 'Acak Soal' : 'Soal Urut' }} ·
                {{ ex.shuffle_options ? 'Acak Opsi' : 'Opsi Tetap' }} ·
                {{ ex.allow_anonymous_nisn === false ? 'Wajib NISN' : 'NISN Opsional' }}
              </div>
            </td>
            <td class="mono analysis-nowrap">
              <strong>{{ (ex.items || []).length }} soal</strong>
              <span v-if="(ex.items || []).length > 0" class="sub"> · {{ formatScoreNum(examTotalPoints(ex)) }} poin</span>
              <div class="sub">
                {{ (ex.attempts || []).length }} peserta
                <template v-if="countExamPendingEssays(ex) > 0">
                  · <span style="color:#b45309;font-weight:700">{{ countExamPendingEssays(ex) }} esai pending</span>
                </template>
              </div>
            </td>
            <td class="analysis-nowrap">
              <span class="card-meta-tag" :class="ex.is_active ? 'is-active-tag' : 'is-inactive-tag'">
                {{ ex.is_active ? 'Aktif' : 'Nonaktif' }}
              </span>
            </td>
            <td class="analysis-nowrap">
              <AppRowMenu :items="examRowActions(ex)" title="Aksi Lanjutan" aria-label="Menu aksi paket ujian" />
            </td>
          </tr>
        </template>
        <template #mobile>
          <article v-for="ex in filteredExams" :key="`m-ex-${ex.id}`" class="m-card">
            <div class="m-card-head">
              <div>
                <strong>{{ ex.title }}</strong>
                <span class="m-card-sub mono">Token {{ ex.token_code }} · {{ ex.exam_code }}</span>
              </div>
              <span class="card-meta-tag" :class="ex.is_active ? 'is-active-tag' : 'is-inactive-tag'">
                {{ ex.is_active ? 'Aktif' : 'Nonaktif' }}
              </span>
            </div>
            <div class="m-card-rows">
              <div class="m-card-row">
                <span>Mapel &amp; Target</span>
                <strong>{{ ex.subject?.name || '—' }} · {{ ex.grade_label || ex.target_level.toUpperCase() }}</strong>
              </div>
              <div class="m-card-row">
                <span>Rombel &amp; Akses</span>
                <span>{{ ex.classroom?.name || 'Semua Rombel' }} · {{ ex.allow_anonymous_nisn === false ? 'Wajib NISN' : 'NISN Opsional' }}</span>
              </div>
              <div class="m-card-row">
                <span>Waktu &amp; Nilai</span>
                <span class="mono">
                  {{ ex.timing_mode === 'per_question'
                    ? `Per Soal (${ex.default_question_seconds || 45} dtk)`
                    : `Per Ujian (${ex.duration_minutes} mnt)` }}
                  · {{ assessmentTypeLabels[ex.assessment_type] || String(ex.assessment_type).toUpperCase() }}
                </span>
              </div>
              <div class="m-card-row">
                <span>Pengacakan</span>
                <span>{{ ex.shuffle_questions ? 'Acak Soal' : 'Soal Urut' }} · {{ ex.shuffle_options ? 'Acak Opsi' : 'Opsi Tetap' }}</span>
              </div>
              <div class="m-card-row">
                <span>Butir &amp; Peserta</span>
                <span class="mono">
                  <strong>{{ (ex.items || []).length }} soal</strong>
                  <template v-if="(ex.items || []).length > 0"> ({{ formatScoreNum(examTotalPoints(ex)) }} poin)</template>
                  · {{ (ex.attempts || []).length }} peserta
                  <template v-if="countExamPendingEssays(ex) > 0">
                    · <strong style="color:#b45309">{{ countExamPendingEssays(ex) }} esai pending</strong>
                  </template>
                </span>
              </div>
            </div>
            <div class="m-card-actions">
              <button
                type="button"
                class="topbar-btn is-compact is-primary"
                @click="openExamDetail(ex)"
              >
                <Eye :size="13" /> Detail Paket
              </button>
              <AppRowMenu :items="examRowActions(ex)" title="Aksi Lanjutan" aria-label="Menu aksi paket ujian" />
            </div>
          </article>
        </template>
      </AppDataTable>

      <!-- HALAMAN DETAIL PAKET UJIAN + MENU HALAMAN -->
      <div v-else class="quiz-editor-shell">
        <div class="editor-topbar">
          <div class="editor-topbar-left">
            <div class="detail-topbar-nav">
              <button type="button" class="topbar-btn" @click="closeExamSubView">
                <ArrowLeft :size="14" /> Kembali
              </button>
              <div class="detail-nav-right">
                <button
                  type="button"
                  class="detail-menu-toggle"
                  title="Menu Halaman"
                  :aria-label="activeDetailTab ? `Menu Halaman (${activeDetailTab.label})` : 'Menu Halaman'"
                  :aria-expanded="showDetailPageMenu"
                  @click="showDetailPageMenu = !showDetailPageMenu"
                >
                  <Menu :size="17" />
                </button>
                <div v-if="detailHeaderActions.length" class="detail-mobile-more">
                  <AppRowMenu :items="detailHeaderActions" title="Opsi Paket" aria-label="Menu opsi paket ujian" />
                </div>
              </div>
            </div>
            <span class="topbar-divider" />
            <div class="editor-topbar-info">
              <div class="editor-topbar-title">
                <span>{{ activeExam.title }}</span>
                <span class="card-meta-tag mono">{{ activeExam.token_code }}</span>
                <span class="card-meta-tag" :class="activeExam.is_active ? 'is-active-tag' : 'is-inactive-tag'">
                  {{ activeExam.is_active ? 'Aktif' : 'Nonaktif' }}
                </span>
              </div>
              <div class="sub">
                {{ activeExam.subject?.name || 'Umum' }} ·
                {{ activeExam.timing_mode === 'per_question'
                  ? `Per Soal (${activeExam.default_question_seconds || 45} dtk)`
                  : `Per Ujian (${activeExam.duration_minutes} mnt)` }} ·
                {{ String(activeExam.assessment_type).toUpperCase() }}
              </div>
            </div>
          </div>

          <div
            v-if="hasDetailTabActions || detailHeaderActions.length"
            class="editor-topbar-right"
            :class="{ 'is-mobile-empty': !hasDetailTabActions }"
          >
            <template v-if="activeBuilderExam">
              <span class="topbar-points-tag mono" :class="{ 'is-complete': editorTotalPoints === 100 }">
                {{ editorTotalPoints }} Poin
              </span>
              <button type="button" class="topbar-btn" @click="showLibraryDrawer = true">
                <Layers :size="14" /> Pustaka
              </button>
              <button
                v-if="hasPermission('academic.grade')"
                type="button"
                class="editor-save-btn detail-save-push"
                :disabled="saving"
                @click="saveExamBuilder"
              >
                <Save :size="14" />
                <span>{{ saving ? 'Menyimpan...' : 'Simpan Paket' }}</span>
                <span v-if="builderDirty && !saving" class="unsaved-dot" title="Ada perubahan belum disimpan" />
              </button>
            </template>

            <button
              v-else-if="activeAnalysisExam && sortedAnalysisItems.length > 0"
              type="button"
              class="topbar-btn is-primary"
              @click="openClassroomReview(0)"
            >
              <BookOpen :size="14" /> Bahas di Kelas
            </button>

            <button
              v-else-if="activeSyncExam && hasPermission('academic.grade')"
              type="button"
              class="editor-save-btn"
              :disabled="saving || readyToSyncNisnAttempts.length === 0"
              @click="syncAssessmentsForExam(activeSyncExam.id)"
            >
              <CheckSquare :size="14" />
              <span>{{ saving ? 'Menyinkronkan...' : 'Sinkron ke Rapor' }}</span>
            </button>

            <div v-if="detailHeaderActions.length" class="detail-desktop-more">
              <AppRowMenu :items="detailHeaderActions" title="Opsi Paket" aria-label="Menu opsi paket ujian" />
            </div>
          </div>
        </div>

        <div class="detail-page-layout">
          <AppPageMenu
            v-model:open="showDetailPageMenu"
            :model-value="activeExamView || 'builder'"
            :items="examDetailTabs"
            :title="activeExam.title"
            :subtitle="`Token ${activeExam.token_code} · ${activeExam.subject?.name || 'Umum'}`"
            :avatar-text="activeExam.token_code"
            category-label="Menu Halaman Paket"
            search-placeholder="Cari menu paket..."
            back-label="Kembali ke Daftar Paket"
            aria-label="Menu Halaman Detail Paket"
            @update:model-value="switchDetailTab"
            @back="closeExamSubView"
          />

          <div class="detail-page-body">
            <!-- MENU HALAMAN 1: ATUR BUTIR SOAL -->
            <template v-if="activeBuilderExam">

        <div v-if="editorCards.length === 0" class="editor-empty-state">
          Belum ada soal pada paket ini. Pilih salah satu jenis soal pada panel <strong>+ Tambah Soal</strong> di bawah untuk menulis soal langsung di halaman ini, atau klik <strong>Pustaka Soal</strong>.
        </div>

        <div v-else class="quiz-editor-list">
          <template v-for="(card, idx) in editorCards" :key="card.uid">
            <!-- MODE VIEW RINGKAS (KLIK KARTU UNTUK EDIT) -->
            <article
              v-if="editingCardUid !== card.uid"
              :id="`editor-card-${card.uid}`"
              class="quiz-view-card"
              role="button"
              tabindex="0"
              @click="openCardForEdit(card.uid)"
              @keydown.enter.prevent="openCardForEdit(card.uid)"
            >
              <div class="quiz-card-header">
                <div class="quiz-card-title-group">
                  <span class="q-num-badge">{{ idx + 1 }}</span>
                  <span class="q-type-label">{{ (questionTypeLabels[card.question_type] || card.question_type).toUpperCase() }}</span>
                </div>

                <div class="quiz-card-controls" @click.stop>
                  <span v-if="activeBuilderExam.timing_mode === 'per_question'" class="card-meta-tag mono">
                    {{ card.question_seconds_override || activeBuilderExam.default_question_seconds || 45 }} dtk
                  </span>
                  <span class="card-meta-tag mono">{{ card.points }} Poin</span>
                  <AppRowMenu :items="cardRowActions(card, idx, false)" title="Aksi Soal" aria-label="Menu aksi butir soal" />
                </div>
              </div>

              <div
                v-if="card.question_type === 'benar_salah_stimulus' && hasRichContent(card.stimulus_story)"
                class="view-stimulus-box q-rich-content"
                v-html="sanitizeRichHtml(card.stimulus_story)"
              />

              <template v-if="card.question_type !== 'benar_salah_stimulus'">
                <div
                  v-if="hasRichContent(card.question_text)"
                  class="view-question-text q-rich-content"
                  v-html="sanitizeRichHtml(card.question_text)"
                />
                <div v-else class="sub" style="font-style:italic">
                  (Pertanyaan belum diisi — klik untuk menulis soal)
                </div>
              </template>

              <div v-if="card.question_type === 'pilihan_ganda'" class="view-pg-grid">
                <div
                  v-for="opt in (['A', 'B', 'C', 'D'] as const)"
                  :key="opt"
                  class="view-pg-chip"
                  :class="{ 'is-correct': card.correct_option === opt }"
                >
                  <span class="view-opt-key">{{ opt }}</span>
                  <div class="q-rich-content" v-html="hasRichContent(card.options[opt]) ? sanitizeRichHtml(card.options[opt]) : '—'" />
                </div>
              </div>

              <div v-else-if="card.question_type === 'benar_salah'" class="view-meta-row">
                <span class="pill-badge" data-tone="mint">Kunci: {{ card.correct_tf }}</span>
              </div>

              <div v-else-if="card.question_type === 'benar_salah_stimulus'" class="view-stmt-list">
                <div v-for="(st, sIdx) in card.stimulus_items" :key="st.id" class="view-stmt-row">
                  <div style="display:flex;gap:8px;align-items:flex-start;flex:1">
                    <strong>#{{ sIdx + 1 }}</strong>
                    <div class="q-rich-content" v-html="hasRichContent(st.statement) ? sanitizeRichHtml(st.statement) : '<span style=color:#94a3b8>(Soal pernyataan kosong)</span>'" />
                  </div>
                  <span class="pill-badge" :data-tone="st.correct === 'Benar' ? 'mint' : 'pink'">{{ st.correct }}</span>
                </div>
              </div>

              <div v-else-if="card.question_type === 'jawaban_singkat'" class="view-meta-row">
                <span class="pill-badge mono" data-tone="mint">
                  Kunci: {{ card.accepted_answers_raw || '—' }}
                  <template v-if="card.unit_suffix"> ({{ card.unit_suffix }})</template>
                </span>
              </div>

              <div v-else-if="card.question_type === 'uraian' && card.rubric_guide" class="view-meta-row">
                <span class="sub"><strong>Rubrik:</strong> {{ card.rubric_guide }}</span>
              </div>

              <div class="view-click-hint">Klik kartu ini untuk mengedit soal</div>
            </article>

            <!-- MODE EDIT INLINE DENGAN RICH EDITOR & UPLOAD GAMBAR -->
            <article
              v-else
              :id="`editor-card-${card.uid}`"
              class="quiz-editor-card is-editing"
            >
              <div class="quiz-card-header">
                <div class="quiz-card-title-group">
                  <span class="q-num-badge">{{ idx + 1 }}</span>
                  <span class="q-type-label">{{ (questionTypeLabels[card.question_type] || card.question_type).toUpperCase() }}</span>
                </div>

                <div class="quiz-card-controls">
                  <select
                    v-if="activeBuilderExam.timing_mode === 'per_question'"
                    v-model.number="card.question_seconds_override"
                    class="timer-pill-select"
                    aria-label="Durasi soal per detik"
                    @change="builderDirty = true"
                  >
                    <option :value="null">Default ({{ activeBuilderExam.default_question_seconds || 45 }} dtk)</option>
                    <option :value="15">15 Detik</option>
                    <option :value="30">30 Detik</option>
                    <option :value="45">45 Detik</option>
                    <option :value="60">60 Detik</option>
                    <option :value="90">90 Detik</option>
                    <option :value="120">120 Detik</option>
                  </select>

                  <label class="points-pill">
                    <input
                      v-model.number="card.points"
                      type="number"
                      min="1"
                      max="1000"
                      class="mono"
                      @input="builderDirty = true"
                    />
                    <span>Poin</span>
                  </label>

                  <button type="button" class="topbar-btn is-compact" @click="doneEditingCard">
                    <Check :size="13" /> Selesai
                  </button>

                  <AppRowMenu :items="cardRowActions(card, idx, true)" title="Aksi Soal" aria-label="Menu aksi butir soal" />
                </div>
              </div>

              <!-- DESKRIPSI STIMULUS (KHUSUS STIMULUS B/S, DENGAN RICH EDITOR & UPLOAD GAMBAR) -->
              <div v-if="card.question_type === 'benar_salah_stimulus'" class="stimulus-editor-box">
                <div class="editor-micro-label">DESKRIPSI STIMULUS / CERITA (TEKS ATAU GAMBAR)</div>
                <QuestionRichEditor
                  v-model="card.stimulus_story"
                  placeholder="Tulis deskripsi bacaan, cerita, atau unggah gambar stimulus di sini..."
                  :min-height="64"
                  @update:model-value="builderDirty = true"
                />
              </div>

              <!-- PERTANYAAN UTAMA (TIPE NON-STIMULUS; UNTUK STIMULUS PERTANYAANNYA ADA DI DAFTAR PERNYATAAN) -->
              <div v-else class="editor-answer-block">
                <div class="editor-micro-label">PERTANYAAN SOAL</div>
                <QuestionRichEditor
                  v-model="card.question_text"
                  placeholder="Ketik pertanyaan soal, sisipkan rumus, atau unggah gambar..."
                  :min-height="56"
                  @update:model-value="builderDirty = true"
                />
              </div>

              <!-- PILIHAN GANDA A/B/C/D INLINE DENGAN TOOLBAR SELALU TERLIHAT + BAR KUNCI JAWABAN TERPISAH -->
              <div v-if="card.question_type === 'pilihan_ganda'" class="editor-answer-block">
                <div class="editor-micro-label">PILIHAN JAWABAN</div>
                <div class="pg-grid">
                  <div
                    v-for="opt in (['A', 'B', 'C', 'D'] as const)"
                    :key="opt"
                    class="pg-opt-card"
                    :class="{ 'is-correct': card.correct_option === opt }"
                  >
                    <QuestionRichEditor
                      v-model="card.options[opt]"
                      compact
                      borderless
                      :label="`Pilihan ${opt}`"
                      :min-height="32"
                      :placeholder="`Tulis isi pilihan ${opt}, rumus, atau gambar...`"
                      @update:model-value="builderDirty = true"
                    >
                      <template v-if="card.correct_option === opt" #toolbar-badge>
                        <span class="pg-key-mini-badge"><Check :size="11" /> Kunci</span>
                      </template>
                    </QuestionRichEditor>
                  </div>
                </div>

                <div class="pg-key-selector-bar">
                  <span class="pg-key-selector-label">Tentukan Kunci Jawaban Benar:</span>
                  <div class="pg-key-btn-group">
                    <button
                      v-for="opt in (['A', 'B', 'C', 'D'] as const)"
                      :key="opt"
                      type="button"
                      class="pg-key-choice-btn"
                      :class="{ 'is-active': card.correct_option === opt }"
                      @click="card.correct_option = opt; builderDirty = true"
                    >
                      <Check v-if="card.correct_option === opt" :size="13" />
                      <span>Jawaban {{ opt }}</span>
                    </button>
                  </div>
                </div>
              </div>

              <!-- BENAR / SALAH TANPA STIMULUS INLINE -->
              <div v-else-if="card.question_type === 'benar_salah'" class="editor-answer-block">
                <div class="editor-micro-label">TENTUKAN KUNCI JAWABAN BENAR</div>
                <div class="tf-grid">
                  <button
                    v-for="tfVal in (['Benar', 'Salah'] as const)"
                    :key="tfVal"
                    type="button"
                    class="tf-choice-card"
                    :class="{ 'is-correct': card.correct_tf === tfVal }"
                    @click="card.correct_tf = tfVal; builderDirty = true"
                  >
                    <span class="tf-check-circle" :class="{ 'is-correct': card.correct_tf === tfVal }">
                      <Check :size="14" />
                    </span>
                    <span>{{ tfVal }}</span>
                  </button>
                </div>
              </div>

              <!-- DAFTAR SOAL / PERNYATAAN STIMULUS B/S INLINE (DENGAN RICH EDITOR & UPLOAD GAMBAR) -->
              <div v-else-if="card.question_type === 'benar_salah_stimulus'" class="editor-answer-block">
                <div class="editor-micro-label">DAFTAR SOAL PERNYATAAN BERDASARKAN STIMULUS</div>
                <div class="stimulus-rows">
                  <div v-for="(st, sIdx) in card.stimulus_items" :key="st.id" class="stimulus-stmt-card">
                    <div class="stimulus-stmt-head">
                      <span class="mono sub" style="font-weight:700;color:#334155">Soal Pernyataan #{{ sIdx + 1 }}</span>
                      <div style="display:flex;align-items:center;gap:6px">
                        <span class="sub" style="font-weight:600">Kunci:</span>
                        <div class="stimulus-tf-toggle">
                          <button
                            v-for="tfVal in (['Benar', 'Salah'] as const)"
                            :key="tfVal"
                            type="button"
                            class="mini-tf-btn"
                            :class="{ 'is-correct': st.correct === tfVal }"
                            @click="st.correct = tfVal; builderDirty = true"
                          >
                            {{ tfVal }}
                          </button>
                        </div>
                        <button
                          v-if="card.stimulus_items.length > 1"
                          type="button"
                          class="card-icon-btn is-danger"
                          title="Hapus pernyataan"
                          @click="removeCardStimulusRow(card, sIdx)"
                        >
                          <Trash2 :size="14" />
                        </button>
                      </div>
                    </div>
                    <QuestionRichEditor
                      v-model="st.statement"
                      compact
                      borderless
                      :placeholder="`Tulis soal pernyataan #${sIdx + 1}...`"
                      :min-height="26"
                      @update:model-value="builderDirty = true"
                    />
                  </div>
                  <div>
                    <AppButton size="sm" variant="secondary" @click="addCardStimulusRow(card)">
                      <Plus :size="14" /> Tambah Soal Pernyataan
                    </AppButton>
                  </div>
                </div>
              </div>

              <!-- ISIAN SINGKAT INLINE -->
              <div v-else-if="card.question_type === 'jawaban_singkat'" class="editor-answer-block">
                <div class="editor-micro-label is-green">
                  KUNCI JAWABAN SINGKAT (PISAH KOMA UNTUK BEBERAPA VARIASI, TIDAK SENSITIF HURUF BESAR/KECIL)
                </div>
                <div class="short-key-grid">
                  <input
                    v-model="card.accepted_answers_raw"
                    type="text"
                    class="short-key-input"
                    placeholder="Contoh: 9, sembilan"
                    @input="builderDirty = true"
                  />
                  <input
                    v-model="card.unit_suffix"
                    type="text"
                    class="short-unit-input"
                    placeholder="Satuan opsional (cm / buah)"
                    @input="builderDirty = true"
                  />
                </div>
              </div>

              <!-- URAIAN / ESAI INLINE -->
              <div v-else-if="card.question_type === 'uraian'" class="editor-answer-block">
                <div class="editor-micro-label">PANDUAN / RUBRIK KOREKSI GURU (OPSIONAL)</div>
                <textarea
                  v-model="card.rubric_guide"
                  rows="2"
                  class="q-textarea"
                  placeholder="Catatan kriteria nilai penuh untuk guru saat koreksi esai..."
                  @input="builderDirty = true"
                />
              </div>

              <!-- PEMBAHASAN OPSIONAL DENGAN RICH EDITOR & UPLOAD GAMBAR -->
              <div class="card-tip-row">
                <button type="button" class="tip-toggle-btn" @click="card.show_tip = !card.show_tip">
                  {{ card.show_tip ? '− Sembunyikan Pembahasan' : '+ Tambah Pembahasan Ramah Anak (Opsional)' }}
                </button>
                <QuestionRichEditor
                  v-if="card.show_tip"
                  v-model="card.friendly_tip"
                  compact
                  placeholder="Tulis pembahasan ramah anak, rumus, atau unggah gambar..."
                  :min-height="46"
                  @update:model-value="builderDirty = true"
                />
              </div>
            </article>
          </template>
        </div>

        <!-- BOTTOM DASHED DOCK: TAMBAH SOAL LANGSUNG TANPA MODAL -->
        <div v-if="hasPermission('academic.grade')" class="quiz-add-dock">
          <span class="add-dock-label">+ TAMBAH SOAL:</span>
          <button type="button" class="dock-btn is-pg" @click="addInlineQuestion('pilihan_ganda')">
            Pilihan Ganda
          </button>
          <button type="button" class="dock-btn is-tf" @click="addInlineQuestion('benar_salah')">
            Benar / Salah
          </button>
          <button type="button" class="dock-btn is-short" @click="addInlineQuestion('jawaban_singkat')">
            Isian Singkat
          </button>
          <button type="button" class="dock-btn is-stim" @click="addInlineQuestion('benar_salah_stimulus')">
            Stimulus B/S
          </button>
          <button type="button" class="dock-btn is-essay" @click="addInlineQuestion('uraian')">
            Uraian Esai
          </button>
          <button type="button" class="dock-btn is-library" @click="showLibraryDrawer = true">
            <Layers :size="14" /> Dari Pustaka Soal
          </button>
        </div>
        </template>

        <!-- TAB DETAIL 2: HASIL & PERINGKAT PESERTA -->
        <AppDataTable
          v-else-if="activeResultsExam"
          title="Hasil & Peringkat Peserta"
          :badge="filteredLeaderboard.length"
          :is-empty="filteredLeaderboard.length === 0"
          :empty-text="resultLeaderboard.length === 0 ? 'Belum ada peserta selesai pada paket ujian ini.' : 'Tidak ada peserta yang sesuai dengan filter.'"
        >
          <template #filters>
            <AppFilterBar
              :loading="loading"
              :has-active="resultRelationFilter !== 'all'"
              @reload="loadExamAttempts(activeResultsExam.id)"
              @reset="resultRelationFilter = 'all'"
            >
              <AppSelect
                v-model="resultRelationFilter"
                variant="filter"
                prefix-label="Relasi"
                :clearable="false"
                :options="[
                  { value: 'all', label: 'Semua Peserta' },
                  { value: 'relasi_nisn', label: 'Terrelasi NISN' },
                  { value: 'nilai_umum', label: 'Nilai Umum' },
                ]"
                @clear="resultRelationFilter = 'all'"
              />
            </AppFilterBar>
          </template>
          <template #head>
            <tr>
              <th>Peringkat</th>
              <th>Nama Peserta</th>
              <th>Relasi Data</th>
              <th>Durasi</th>
              <th>Skor Akhir</th>
              <th>Status</th>
              <th>Aksi</th>
            </tr>
          </template>
          <template #body>
            <tr v-for="row in filteredLeaderboard" :key="row.attempt_code">
              <td class="mono"><strong>#{{ row.rank }}</strong></td>
              <td>
                <strong>{{ row.participant_name }}</strong>
                <div class="sub mono">{{ row.attempt_code }}</div>
              </td>
              <td>
                <span class="pill-badge" :data-tone="row.storage_mode === 'relasi_nisn' ? 'mint' : 'peach'">
                  {{ row.storage_mode === 'relasi_nisn' ? 'Terrelasi NISN' : 'Nilai Umum' }}
                </span>
              </td>
              <td class="mono">{{ Math.floor(row.duration_seconds / 60) }}m {{ row.duration_seconds % 60 }}s</td>
              <td class="mono"><strong>{{ formatScoreNum(row.score) }}</strong></td>
              <td>
                <span class="pill-badge" :data-tone="row.status === 'submitted' ? 'mint' : 'yellow'">
                  {{ row.status === 'pending_review' ? 'Menunggu Uraian' : 'Selesai' }}
                </span>
              </td>
              <td>
                <AppRowMenu :items="resultRowActions(row)" title="Aksi Peserta" aria-label="Menu aksi peserta ujian" />
              </td>
            </tr>
          </template>
          <template #mobile>
            <article v-for="row in filteredLeaderboard" :key="`m-res-${row.attempt_code}`" class="m-card">
              <div class="m-card-head">
                <div>
                  <strong>#{{ row.rank }} {{ row.participant_name }}</strong>
                  <span class="m-card-sub mono">{{ row.attempt_code }}</span>
                </div>
                <span class="pill-badge" :data-tone="row.status === 'submitted' ? 'mint' : 'yellow'">
                  {{ row.status === 'pending_review' ? 'Menunggu Uraian' : 'Selesai' }}
                </span>
              </div>
              <div class="m-card-rows">
                <div class="m-card-row">
                  <span>Relasi Data</span>
                  <span>{{ row.storage_mode === 'relasi_nisn' ? 'Terrelasi NISN' : 'Nilai Umum' }}</span>
                </div>
                <div class="m-card-row">
                  <span>Durasi</span>
                  <span class="mono">{{ Math.floor(row.duration_seconds / 60) }}m {{ row.duration_seconds % 60 }}s</span>
                </div>
                <div class="m-card-row">
                  <span>Skor Akhir</span>
                  <strong class="mono">{{ formatScoreNum(row.score) }}</strong>
                </div>
              </div>
              <div class="m-card-actions">
                <button
                  type="button"
                  class="topbar-btn is-compact"
                  @click="openAttemptDetail(row.attempt_code)"
                >
                  <Eye :size="13" /> Lihat Detail
                </button>
                <AppRowMenu :items="resultRowActions(row)" title="Aksi Peserta" aria-label="Menu aksi peserta ujian" />
              </div>
            </article>
          </template>
        </AppDataTable>

        <!-- TAB DETAIL 3: ANALISA & BAHAS SOAL -->
        <template v-else-if="activeAnalysisExam">
          <div v-if="analysisData?.summary" class="analysis-highlights">
          <div class="analysis-stat-card is-wrong">
            <div class="analysis-stat-head">
              <span class="analysis-stat-kicker">Soal Paling Banyak Salah</span>
              <span v-if="analysisData.summary.most_wrong" class="analysis-stat-metric is-wrong mono">
                {{ analysisData.summary.most_wrong.wrong_pct }}% salah
              </span>
            </div>
            <template v-if="analysisData.summary.most_wrong">
              <div class="analysis-stat-value">
                Soal #{{ analysisData.summary.most_wrong.order_num }} ·
                <span class="mono">{{ analysisData.summary.most_wrong.question_code }}</span>
              </div>
              <div class="analysis-stat-meta">
                {{ analysisData.summary.most_wrong.wrong_count }} peserta menjawab salah
              </div>
            </template>
            <span v-else class="analysis-stat-meta">Belum ada data jawaban peserta.</span>
          </div>

          <div class="analysis-stat-card is-right">
            <div class="analysis-stat-head">
              <span class="analysis-stat-kicker">Soal Paling Banyak Benar</span>
              <span v-if="analysisData.summary.most_correct" class="analysis-stat-metric is-right mono">
                {{ analysisData.summary.most_correct.accuracy_pct }}% benar
              </span>
            </div>
            <template v-if="analysisData.summary.most_correct">
              <div class="analysis-stat-value">
                Soal #{{ analysisData.summary.most_correct.order_num }} ·
                <span class="mono">{{ analysisData.summary.most_correct.question_code }}</span>
              </div>
              <div class="analysis-stat-meta">
                {{ analysisData.summary.most_correct.correct_count }} peserta menjawab benar
              </div>
            </template>
            <span v-else class="analysis-stat-meta">Belum ada data jawaban peserta.</span>
          </div>
        </div>

        <AppDataTable
          title="Analisa Per Butir Soal"
          :badge="sortedAnalysisItems.length"
          :is-empty="sortedAnalysisItems.length === 0"
          empty-text="Paket ujian ini belum memiliki butir soal atau data jawaban."
        >
          <template #filters>
            <AppFilterBar
              :loading="loading"
              :has-active="analysisSort !== 'most_wrong'"
              @reload="loadExamAnalysis(activeAnalysisExam.id)"
              @reset="analysisSort = 'most_wrong'"
            >
              <AppSelect
                v-model="analysisSort"
                variant="filter"
                prefix-label="Urutkan"
                :clearable="false"
                :options="[
                  { value: 'most_wrong', label: 'Paling Banyak Salah' },
                  { value: 'most_correct', label: 'Paling Banyak Benar' },
                  { value: 'order', label: 'Nomor Soal (#1..N)' },
                ]"
                @clear="analysisSort = 'most_wrong'"
              />
            </AppFilterBar>
          </template>
          <template #head>
            <tr>
              <th>No. Asli</th>
              <th>Butir Soal &amp; Tipe</th>
              <th>Benar / Salah</th>
              <th>Akurasi</th>
              <th>Kategori</th>
              <th>Pembahasan</th>
            </tr>
          </template>
          <template #body>
            <tr v-for="(it, idx) in sortedAnalysisItems" :key="it.item_id">
              <td class="mono"><strong>#{{ it.order_num }}</strong></td>
              <td>
                <div class="analysis-item-meta">
                  <strong class="mono">{{ it.question_code }}</strong>
                  <span class="card-meta-tag">{{ questionTypeLabels[it.question_type] || it.question_type }}</span>
                </div>
                <div class="analysis-question-snippet">
                  {{ it.question_type === 'benar_salah_stimulus' && it.stimulus_story ? richHtmlToPlain(it.stimulus_story) : richHtmlToPlain(it.question_text) }}
                </div>
              </td>
              <td class="mono analysis-nowrap">
                <strong style="color:#0f766e">{{ it.correct_count }} benar</strong> ·
                <strong style="color:#be123c">{{ it.wrong_count }} salah</strong>
                <div v-if="it.pending_count > 0" class="sub">{{ it.pending_count }} belum dikoreksi</div>
              </td>
              <td class="mono analysis-nowrap">
                <strong>{{ it.accuracy_pct !== null ? `${it.accuracy_pct}%` : '—' }}</strong>
              </td>
              <td class="analysis-nowrap">
                <span
                  class="pill-badge"
                  :data-tone="it.difficulty_label === 'Mudah' ? 'mint' : it.difficulty_label === 'Sedang' ? 'yellow' : it.difficulty_label === 'Perlu Dibahas' ? 'pink' : 'blue'"
                >
                  {{ it.difficulty_label }}
                </span>
              </td>
              <td class="analysis-nowrap">
                <button type="button" class="topbar-btn is-compact" @click="openClassroomReview(idx)">
                  <BookOpen :size="13" /> Bahas
                </button>
              </td>
            </tr>
          </template>
          <template #mobile>
            <article v-for="(it, idx) in sortedAnalysisItems" :key="`m-an-${it.item_id}`" class="m-card">
              <div class="m-card-head">
                <div>
                  <strong class="mono">#{{ it.order_num }} · {{ it.question_code }}</strong>
                  <span class="m-card-sub">{{ questionTypeLabels[it.question_type] || it.question_type }}</span>
                </div>
                <span
                  class="pill-badge"
                  :data-tone="it.difficulty_label === 'Mudah' ? 'mint' : it.difficulty_label === 'Sedang' ? 'yellow' : it.difficulty_label === 'Perlu Dibahas' ? 'pink' : 'blue'"
                >
                  {{ it.difficulty_label }}
                </span>
              </div>
              <div class="analysis-question-snippet">
                {{ it.question_type === 'benar_salah_stimulus' && it.stimulus_story ? richHtmlToPlain(it.stimulus_story) : richHtmlToPlain(it.question_text) }}
              </div>
              <div class="m-card-rows">
                <div class="m-card-row">
                  <span>Benar / Salah</span>
                  <span class="mono">
                    <strong style="color:#0f766e">{{ it.correct_count }} benar</strong> ·
                    <strong style="color:#be123c">{{ it.wrong_count }} salah</strong>
                  </span>
                </div>
                <div class="m-card-row">
                  <span>Akurasi</span>
                  <strong class="mono">{{ it.accuracy_pct !== null ? `${it.accuracy_pct}%` : '—' }}</strong>
                </div>
              </div>
              <div class="m-card-actions">
                <button type="button" class="topbar-btn is-compact" @click="openClassroomReview(idx)">
                  <BookOpen :size="13" /> Bahas di Kelas
                </button>
              </div>
            </article>
          </template>
        </AppDataTable>
        </template>

        <!-- TAB DETAIL 4: KOREKSI JAWABAN URAIAN / ESAI -->
        <template v-else-if="activeEssaysExam">
          <div class="analysis-highlights">
          <div class="analysis-stat-card" :class="essaySummaryStats.pending > 0 ? 'is-amber' : 'is-right'">
            <div class="analysis-stat-head">
              <span class="analysis-stat-kicker">Menunggu Koreksi Guru</span>
              <span
                class="analysis-stat-metric mono"
                :class="essaySummaryStats.pending > 0 ? 'is-amber' : 'is-right'"
              >
                {{ essaySummaryStats.pending }} antrean
              </span>
            </div>
            <div class="analysis-stat-value">
              {{ essaySummaryStats.pending > 0 ? `${essaySummaryStats.pending} peserta perlu dinilai` : 'Semua jawaban sudah dikoreksi' }}
            </div>
            <div class="analysis-stat-meta">
              {{ essaySummaryStats.pending > 0 ? 'Pilih peserta di bawah untuk memberi skor esai.' : 'Tidak ada antrean nilai uraian tertunda.' }}
            </div>
          </div>

          <div class="analysis-stat-card is-right">
            <div class="analysis-stat-head">
              <span class="analysis-stat-kicker">Selesai Dikoreksi</span>
              <span class="analysis-stat-metric is-right mono">
                {{ essaySummaryStats.done }} / {{ essaySummaryStats.total }}
              </span>
            </div>
            <div class="analysis-stat-value">
              {{ essaySummaryStats.done }} peserta selesai dinilai
            </div>
            <div class="analysis-stat-meta">
              Skor akhir menggabungkan skor objektif dan nilai uraian.
            </div>
          </div>
        </div>

        <AppDataTable
          title="Daftar Peserta Jawaban Uraian / Esai"
          :badge="filteredEssayAttempts.length"
          :is-empty="filteredEssayAttempts.length === 0"
          :empty-text="essaySummaryStats.total === 0 ? 'Belum ada peserta dengan jawaban uraian / esai pada paket ujian ini.' : 'Tidak ada peserta esai yang sesuai dengan filter saat ini.'"
        >
          <template #filters>
            <AppFilterBar
              :loading="loading"
              :has-active="essayStatusFilter !== 'all'"
              @reload="loadExamAttempts(activeEssaysExam.id)"
              @reset="essayStatusFilter = 'all'"
            >
              <AppSelect
                v-model="essayStatusFilter"
                variant="filter"
                prefix-label="Status"
                :clearable="false"
                :options="[
                  { value: 'all', label: 'Semua Peserta' },
                  { value: 'pending', label: 'Menunggu Koreksi' },
                  { value: 'done', label: 'Sudah Dikoreksi' },
                ]"
                @clear="essayStatusFilter = 'all'"
              />
            </AppFilterBar>
          </template>
          <template #head>
            <tr>
              <th>Peserta</th>
              <th>Jawaban Uraian</th>
              <th>Nilai Esai</th>
              <th>Status</th>
              <th style="text-align:right">Aksi</th>
            </tr>
          </template>
          <template #body>
            <tr v-for="att in filteredEssayAttempts" :key="att.id">
              <td class="analysis-nowrap">
                <strong>{{ att.participant_name }}</strong>
                <div class="sub" :class="{ mono: Boolean(att.submitted_nisn) }">
                  {{ att.submitted_nisn ? `NISN ${att.submitted_nisn}` : 'Peserta Umum' }}
                </div>
              </td>
              <td>
                <div
                  class="analysis-question-snippet is-essay-preview"
                  :class="{ 'is-empty': !getAttemptEssaySummary(att).hasAnswer }"
                >
                  {{ getAttemptEssaySummary(att).preview }}
                </div>
                <div v-if="getAttemptEssaySummary(att).count > 1" class="sub">
                  {{ getAttemptEssaySummary(att).count }} butir uraian
                </div>
              </td>
              <td class="mono analysis-nowrap">
                <template v-if="isAttemptPendingEssay(att)">
                  <span class="sub">Belum dinilai</span>
                </template>
                <template v-else>
                  <div>
                    <strong>{{ getAttemptEssaySummary(att).earnedText }}</strong>
                    <span class="sub"> / {{ getAttemptEssaySummary(att).maxText }}</span>
                  </div>
                  <div class="sub">Skor akhir {{ formatScoreNum(att.final_score ?? att.objective_score) }}</div>
                </template>
              </td>
              <td class="analysis-nowrap">
                <span
                  class="essay-status-text"
                  :class="isAttemptPendingEssay(att) ? 'is-pending' : 'is-done'"
                >
                  {{ isAttemptPendingEssay(att) ? `${att.essay_pending_count || 1} Perlu Koreksi` : 'Selesai' }}
                </span>
              </td>
              <td class="analysis-nowrap" style="text-align:right">
                <div style="display:inline-flex;align-items:center;gap:4px">
                  <template v-if="isAttemptPendingEssay(att)">
                    <button
                      v-if="hasPermission('academic.grade')"
                      type="button"
                      class="topbar-btn is-compact is-primary"
                      @click="openEssayGrading(att)"
                    >
                      <FileEdit :size="13" />
                      <span>Koreksi</span>
                    </button>
                    <button
                      v-else
                      type="button"
                      class="topbar-btn is-compact"
                      @click="openAttemptDetailView(att, 'essay_only')"
                    >
                      <Eye :size="13" />
                      <span>Detail</span>
                    </button>
                  </template>
                  <template v-else>
                    <button
                      v-if="hasPermission('academic.grade')"
                      type="button"
                      class="topbar-btn is-compact"
                      @click="openEssayGrading(att)"
                    >
                      <FileEdit :size="13" />
                      <span>Edit Nilai</span>
                    </button>
                    <button
                      type="button"
                      class="essay-detail-icon-btn"
                      title="Lihat Detail Jawaban"
                      aria-label="Lihat Detail Jawaban"
                      @click="openAttemptDetailView(att, 'essay_only')"
                    >
                      <Eye :size="14" />
                    </button>
                  </template>
                </div>
              </td>
            </tr>
          </template>
          <template #mobile>
            <article v-for="att in filteredEssayAttempts" :key="`m-ess-${att.id}`" class="m-card">
              <div class="m-card-head">
                <div>
                  <strong>{{ att.participant_name }}</strong>
                  <span class="m-card-sub" :class="{ mono: Boolean(att.submitted_nisn) }">
                    {{ att.submitted_nisn ? `NISN ${att.submitted_nisn}` : 'Peserta Umum' }}
                  </span>
                </div>
                <span
                  class="essay-status-text"
                  :class="isAttemptPendingEssay(att) ? 'is-pending' : 'is-done'"
                >
                  {{ isAttemptPendingEssay(att) ? `${att.essay_pending_count || 1} Perlu Koreksi` : 'Selesai' }}
                </span>
              </div>
              <div
                class="analysis-question-snippet is-essay-preview"
                :class="{ 'is-empty': !getAttemptEssaySummary(att).hasAnswer }"
              >
                {{ getAttemptEssaySummary(att).preview }}
              </div>
              <div class="m-card-rows">
                <div class="m-card-row">
                  <span>Nilai Esai / Skor Akhir</span>
                  <span class="mono">
                    <template v-if="isAttemptPendingEssay(att)">Belum dinilai</template>
                    <template v-else>
                      {{ getAttemptEssaySummary(att).earnedText }}/{{ getAttemptEssaySummary(att).maxText }} ·
                      <strong>{{ formatScoreNum(att.final_score ?? att.objective_score) }}</strong>
                    </template>
                  </span>
                </div>
              </div>
              <div class="m-card-actions">
                <template v-if="isAttemptPendingEssay(att)">
                  <button
                    v-if="hasPermission('academic.grade')"
                    type="button"
                    class="topbar-btn is-compact is-primary"
                    @click="openEssayGrading(att)"
                  >
                    <FileEdit :size="13" /> Koreksi
                  </button>
                  <button
                    v-else
                    type="button"
                    class="topbar-btn is-compact"
                    @click="openAttemptDetailView(att, 'essay_only')"
                  >
                    <Eye :size="13" /> Detail
                  </button>
                </template>
                <template v-else>
                  <button
                    v-if="hasPermission('academic.grade')"
                    type="button"
                    class="topbar-btn is-compact"
                    @click="openEssayGrading(att)"
                  >
                    <FileEdit :size="13" /> Edit Nilai
                  </button>
                  <button
                    type="button"
                    class="topbar-btn is-compact"
                    @click="openAttemptDetailView(att, 'essay_only')"
                  >
                    <Eye :size="13" /> Detail
                  </button>
                </template>
              </div>
            </article>
          </template>
        </AppDataTable>
        </template>

        <!-- TAB DETAIL 5: SINKRON NISN KE RAPOR -->
        <template v-else-if="activeSyncExam">
          <div class="analysis-highlights">
            <div class="analysis-stat-card is-right">
              <div class="analysis-stat-head">
                <span class="analysis-stat-kicker">Siap Sinkron NISN ke Rapor</span>
                <span class="analysis-stat-metric is-right mono">
                  {{ readyToSyncNisnAttempts.length }} / {{ nisnAttempts.length }} siap
                </span>
              </div>
              <div class="analysis-stat-value">
                Masuk sebagai Nilai {{ assessmentTypeLabels[activeSyncExam.assessment_type] || String(activeSyncExam.assessment_type).toUpperCase() }}
              </div>
              <div class="analysis-stat-meta">
                Mapel {{ activeSyncExam.subject?.name || 'Umum' }} · Peserta dengan uraian pending menunggu dikoreksi sebelum disinkron.
              </div>
            </div>

            <div class="analysis-stat-card" :class="nonNisnAttemptsCount > 0 ? 'is-amber' : ''">
              <div class="analysis-stat-head">
                <span class="analysis-stat-kicker">Peserta Nilai Umum (Non-NISN)</span>
                <span class="analysis-stat-metric mono" :class="nonNisnAttemptsCount > 0 ? 'is-amber' : ''">
                  {{ nonNisnAttemptsCount }} peserta
                </span>
              </div>
              <div class="analysis-stat-value">
                {{ nonNisnAttemptsCount }} peserta tanpa relasi NISN
              </div>
              <div class="analysis-stat-meta">
                Tetap tersimpan di daftar Hasil &amp; Peringkat ujian dan tidak masuk rapor akademik NISN.
              </div>
            </div>
          </div>

          <AppDataTable
            title="Daftar Peserta Terrelasi NISN"
            :badge="nisnAttempts.length"
            :is-empty="nisnAttempts.length === 0"
            empty-text="Belum ada peserta yang mengisi NISN pada paket ujian ini."
          >
            <template #filters>
              <AppFilterBar :loading="loading" @reload="loadExamAttempts(activeSyncExam.id)" />
            </template>
            <template #head>
              <tr>
                <th>Peserta &amp; NISN</th>
                <th>Jenis Nilai &amp; Mapel</th>
                <th>Skor Akhir</th>
                <th>Status Sinkron</th>
                <th>Aksi</th>
              </tr>
            </template>
            <template #body>
              <tr v-for="att in nisnAttempts" :key="`sync-${att.id}`">
                <td>
                  <strong>{{ att.student?.name || att.participant_name }}</strong>
                  <div class="sub mono">NISN {{ att.submitted_nisn || att.student?.nisn || '—' }} · {{ att.attempt_code }}</div>
                </td>
                <td>
                  <span class="card-meta-tag">{{ assessmentTypeLabels[activeSyncExam.assessment_type] || String(activeSyncExam.assessment_type).toUpperCase() }}</span>
                  <div class="sub" style="margin-top:3px">{{ activeSyncExam.subject?.name || '—' }}</div>
                </td>
                <td class="mono analysis-nowrap">
                  <strong>{{ formatScoreNum(att.final_score ?? att.objective_score) }}</strong>
                </td>
                <td class="analysis-nowrap">
                  <span class="pill-badge" :data-tone="att.status === 'submitted' ? 'mint' : 'yellow'">
                    {{ att.status === 'submitted' ? 'Siap Masuk Rapor' : 'Menunggu Koreksi Esai' }}
                  </span>
                </td>
                <td class="analysis-nowrap">
                  <button
                    type="button"
                    class="topbar-btn is-compact"
                    @click="openAttemptDetailView(att, 'all')"
                  >
                    <Eye :size="13" /> Detail
                  </button>
                </td>
              </tr>
            </template>
            <template #mobile>
              <article v-for="att in nisnAttempts" :key="`m-sync-${att.id}`" class="m-card">
                <div class="m-card-head">
                  <div>
                    <strong>{{ att.student?.name || att.participant_name }}</strong>
                    <span class="m-card-sub mono">NISN {{ att.submitted_nisn || att.student?.nisn || '—' }}</span>
                  </div>
                  <span class="pill-badge" :data-tone="att.status === 'submitted' ? 'mint' : 'yellow'">
                    {{ att.status === 'submitted' ? 'Siap Rapor' : 'Pending Esai' }}
                  </span>
                </div>
                <div class="m-card-rows">
                  <div class="m-card-row">
                    <span>Nilai &amp; Mapel</span>
                    <span>{{ assessmentTypeLabels[activeSyncExam.assessment_type] || String(activeSyncExam.assessment_type).toUpperCase() }} · {{ activeSyncExam.subject?.name || '—' }}</span>
                  </div>
                  <div class="m-card-row">
                    <span>Skor Akhir</span>
                    <strong class="mono">{{ formatScoreNum(att.final_score ?? att.objective_score) }}</strong>
                  </div>
                </div>
                <div class="m-card-actions">
                  <button
                    type="button"
                    class="topbar-btn is-compact"
                    @click="openAttemptDetailView(att, 'all')"
                  >
                    <Eye :size="13" /> Detail
                  </button>
                </div>
              </article>
            </template>
          </AppDataTable>
        </template>
          </div>
        </div>
      </div>
    </template>

    <!-- TAB 2: BANK SOAL REUSABLE -->
    <AppDataTable v-else title="Bank Soal Reusable (5 Tipe Soal)" :is-empty="filteredBank.length === 0" empty-text="Belum ada soal di bank soal.">
      <template #filters>
        <AppFilterBar
          :loading="loading"
          :has-active="Boolean(bankTypeFilter || bankSubjectFilter)"
          @reload="loadAll"
          @reset="bankTypeFilter = ''; bankSubjectFilter = ''"
        >
          <AppSelect
            v-model="bankTypeFilter"
            variant="filter"
            prefix-label="Tipe"
            clearable
            placeholder="Semua"
            :options="[{ value: '', label: 'Semua Tipe' }, ...questionTypeOptions]"
          />
          <AppSelect
            v-model="bankSubjectFilter"
            variant="filter"
            prefix-label="Mapel"
            clearable
            placeholder="Semua"
            :options="[{ value: '', label: 'Semua Mapel' }, ...subjects.map((s) => ({ value: String(s.id), label: s.name }))]"
          />
        </AppFilterBar>
      </template>
      <template #head>
        <tr>
          <th>Kode &amp; Tipe</th>
          <th>Pertanyaan / Stimulus</th>
          <th>Mapel</th>
          <th>Poin &amp; Waktu</th>
          <th>Pemakaian</th>
          <th>Aksi</th>
        </tr>
      </template>
      <template #body>
        <tr v-for="q in filteredBank" :key="q.id">
          <td>
            <strong class="mono">{{ q.question_code }}</strong>
            <div>
              <span class="pill-badge" data-tone="blue">{{ questionTypeLabels[q.question_type] || q.question_type }}</span>
            </div>
          </td>
          <td>
            <div v-if="q.question_type === 'benar_salah_stimulus'">
              <div><strong>Stimulus:</strong> {{ richHtmlToPlain(q.stimulus_story) }}</div>
              <div class="sub">{{ (q.payload?.stimulus_items || []).length }} soal pernyataan Benar/Salah</div>
            </div>
            <div v-else>{{ richHtmlToPlain(q.question_text) }}</div>
          </td>
          <td>{{ q.subject?.name || 'Umum' }}</td>
          <td class="mono">
            {{ q.default_points }} poin
            <div class="sub">{{ q.default_seconds ? `${q.default_seconds} dtk` : 'Default paket' }}</div>
          </td>
          <td class="mono">
            {{ q.exam_items_count ?? 0 }} ujian
            <div v-if="q.is_active === false" class="sub">Diarsipkan</div>
          </td>
          <td>
            <AppRowMenu v-if="hasPermission('academic.grade')" :items="bankRowActions(q)" title="Aksi Soal" aria-label="Menu aksi bank soal" />
            <span v-else class="sub">—</span>
          </td>
        </tr>
      </template>
      <template #mobile>
        <article v-for="q in filteredBank" :key="`m-bnk-${q.id}`" class="m-card">
          <div class="m-card-head">
            <div>
              <strong class="mono">{{ q.question_code }}</strong>
              <span class="m-card-sub">{{ q.subject?.name || 'Umum' }}</span>
            </div>
            <span class="pill-badge" data-tone="blue">{{ questionTypeLabels[q.question_type] || q.question_type }}</span>
          </div>
          <div class="analysis-question-snippet">
            {{ q.question_type === 'benar_salah_stimulus' ? richHtmlToPlain(q.stimulus_story) : richHtmlToPlain(q.question_text) }}
          </div>
          <div class="m-card-rows">
            <div class="m-card-row">
              <span>Poin &amp; Waktu</span>
              <span class="mono">{{ q.default_points }} poin · {{ q.default_seconds ? `${q.default_seconds} dtk` : 'Default paket' }}</span>
            </div>
            <div class="m-card-row">
              <span>Pemakaian</span>
              <span class="mono">{{ q.exam_items_count ?? 0 }} ujian</span>
            </div>
          </div>
          <div v-if="hasPermission('academic.grade')" class="m-card-actions">
            <button type="button" class="topbar-btn is-compact" @click="openEditBankQuestion(q)">
              <Pencil :size="13" /> Edit Soal
            </button>
            <AppRowMenu :items="bankRowActions(q)" title="Aksi Soal" aria-label="Menu aksi bank soal" />
          </div>
        </article>
      </template>
    </AppDataTable>
    <AppFormModal :open="showExamModal" :title="editingExamId ? 'Edit Paket Ujian' : 'Buat Paket Ujian SD'" submit-label="Simpan Paket" wide :loading="saving" @close="showExamModal = false" @submit="submitExam">
      <AppFormSection title="Identitas & Token Ujian">
        <AppTextField v-model.trim="examForm.exam_code" label="Kode Ujian *" placeholder="UJN-MTK-SD" required />
        <AppTextField v-model.trim="examForm.token_code" label="Token Login Siswa *" placeholder="MTKSD" required />
        <AppTextField v-model.trim="examForm.title" label="Judul Ujian *" placeholder="Kuis Matematika Kelas 4" required />
        <AppTextField v-model.trim="examForm.grade_label" label="Label Kelas" placeholder="Kelas 3 - 5" />
        <AppSelect v-model="examForm.subject_id" label="Mata Pelajaran *" :options="subjects.map((s) => ({ value: s.id, label: s.name }))" />
        <AppSelect v-model="examForm.classroom_id" label="Rombel Default (Opsional)" :options="[{ value: '', label: 'Semua Rombel / Dinamis' }, ...classrooms.map((c) => ({ value: c.id, label: c.name }))]" />
        <AppSelect v-model="examForm.assessment_type" label="Masuk Sebagai Nilai (jika pakai NISN)" :options="[{ value: 'kuis', label: 'Kuis' }, { value: 'uts', label: 'UTS / PTS' }, { value: 'uas', label: 'UAS / PAS' }]" />
      </AppFormSection>

      <AppFormSection title="Aturan Waktu & Pengacakan">
        <AppSelect v-model="examForm.timing_mode" label="Mode Waktu *" :options="[{ value: 'per_exam', label: 'Waktu Per Ujian (bebas bolak-balik, skor tampil di akhir)' }, { value: 'per_question', label: 'Waktu Per Soal (ketat maju terus, skor tampil tiap ganti soal)' }]" />
        <AppTextField v-model.number="examForm.duration_minutes" type="number" min="3" max="300" label="Durasi Total Ujian (Menit) *" required />
        <AppTextField v-if="examForm.timing_mode === 'per_question'" v-model.number="examForm.default_question_seconds" type="number" min="10" max="1800" label="Waktu Default Per Soal (Detik)" />
        <AppCheckbox v-model="examForm.shuffle_questions" label="Acak urutan soal per siswa" />
        <AppCheckbox v-model="examForm.shuffle_options" label="Acak urutan pilihan A/B/C/D" />
        <AppCheckbox v-model="examForm.allow_anonymous_nisn" label="Izinkan siswa tanpa NISN (masuk Nilai Umum)" />
        <AppCheckbox v-model="examForm.is_active" label="Aktifkan token ujian sekarang" />
        <AppTextArea v-model.trim="examForm.notes" label="Catatan / Instruksi" :rows="2" />
      </AppFormSection>
    </AppFormModal>

    <!-- STANDARD RIGHT DRAWER: PUSTAKA SOAL REUSABLE -->
    <AppDrawer
      :open="Boolean(activeBuilderExam && showLibraryDrawer)"
      title="Pustaka Soal Reusable"
      :subtitle="activeBuilderExam?.title || ''"
      :icon="Layers"
      wide
      @close="showLibraryDrawer = false"
    >
      <div class="widget-w3-band is-first">Filter Pustaka Soal</div>
      <div style="padding:12px 18px;display:grid;gap:8px;border-bottom:1px solid #e2e8f0">
        <AppTextField v-model.trim="librarySearch" placeholder="Cari kode, cerita, atau teks soal..." />
        <div class="library-filter-row">
          <AppSelect
            v-model="librarySubjectId"
            :options="[{ value: '', label: 'Semua Mata Pelajaran' }, ...subjects.map((s) => ({ value: s.id, label: s.name }))]"
          />
          <AppSelect
            v-model="libraryType"
            :options="[{ value: '', label: 'Semua Tipe Soal' }, ...questionTypeOptions]"
          />
        </div>
      </div>

      <div class="widget-w3-band">Daftar Soal Tersedia ({{ availableBankToAttach.length }})</div>
      <div v-if="availableBankToAttach.length === 0" class="widget-drawer-empty">
        Tidak ada soal yang cocok dengan filter, atau semua soal pada filter ini sudah terpasang.
      </div>
      <div v-else class="widget-w3-list">
        <div v-for="q in availableBankToAttach" :key="q.id" class="widget-w3-row" style="align-items:flex-start">
          <div class="widget-w3-text" style="flex:1">
            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:3px">
              <strong class="mono">{{ q.question_code }}</strong>
              <span class="pill-badge" data-tone="blue">{{ questionTypeLabels[q.question_type] }}</span>
            </div>
            <div style="font-size:12.5px;color:#0f172a;line-height:1.45;margin-bottom:3px">{{ richHtmlToPlain(q.question_text) }}</div>
            <small>
              {{ q.subject?.name || 'Umum' }} · {{ q.default_points }} poin
              <template v-if="q.default_seconds"> · {{ q.default_seconds }} dtk</template>
            </small>
          </div>
          <AppButton size="sm" @click="attachQuestionToDraft(q)"><Plus :size="14" /> Tambah</AppButton>
        </div>
      </div>

      <template #footer>
        <span>Terpasang di editor: {{ editorCards.length }} soal</span>
        <AppButton size="sm" variant="secondary" @click="showLibraryDrawer = false">Tutup</AppButton>
      </template>
    </AppDrawer>

    <!-- STANDARD RIGHT DRAWER: DETAIL JAWABAN PESERTA / DETAIL KOREKSI URAIAN -->
    <AppDrawer
      :open="Boolean(detailAttempt)"
      :title="detailScope === 'essay_only' ? 'Detail Koreksi Jawaban Uraian' : 'Detail Jawaban Peserta'"
      :subtitle="detailAttempt ? `${detailAttempt.participant_name}${activeExam?.title ? ` · ${activeExam.title}` : ''}` : ''"
      :icon="detailScope === 'essay_only' ? FileEdit : Trophy"
      wide
      @close="detailAttempt = null"
    >
      <div class="widget-w3-band is-first">Ringkasan Peserta</div>
      <div v-if="detailAttempt" class="drawer-summary-list">
        <div class="drawer-summary-row">
          <span class="drawer-summary-label">Nama Peserta</span>
          <strong class="drawer-summary-val">{{ detailAttempt.participant_name }}</strong>
        </div>
        <div class="drawer-summary-row">
          <span class="drawer-summary-label">Identitas &amp; Relasi</span>
          <span class="drawer-summary-val mono">
            {{ detailAttempt.submitted_nisn ? `NISN ${detailAttempt.submitted_nisn}` : detailAttempt.attempt_code }}
            · {{ detailAttempt.storage_mode === 'relasi_nisn' ? 'Relasi NISN' : 'Nilai Umum' }}
          </span>
        </div>
        <div class="drawer-summary-row">
          <span class="drawer-summary-label">Durasi</span>
          <span class="drawer-summary-val mono">
            {{ Math.floor((detailAttempt.duration_seconds || 0) / 60) }}m {{ (detailAttempt.duration_seconds || 0) % 60 }}s
          </span>
        </div>
        <div class="drawer-summary-row">
          <span class="drawer-summary-label">{{ detailScope === 'essay_only' ? 'Skor Esai' : 'Skor Objektif' }}</span>
          <strong class="drawer-summary-val mono">
            {{ detailScope === 'essay_only' ? `${detailEssayPoints.earned} / ${detailEssayPoints.max}` : formatScoreNum(detailAttempt.objective_score) }}
          </strong>
        </div>
        <div class="drawer-summary-row">
          <span class="drawer-summary-label">Skor Akhir</span>
          <strong class="drawer-summary-val is-accent mono">
            {{ formatScoreNum(detailAttempt.final_score ?? detailAttempt.score ?? detailAttempt.objective_score) }}
          </strong>
        </div>
      </div>

      <div class="widget-w3-band">
        {{ detailScope === 'essay_only'
          ? `Jawaban Uraian Dikoreksi (${detailDrawerItems.length} Soal)`
          : `Rincian Jawaban (${detailDrawerItems.length} Soal)` }}
      </div>
      <div
        v-if="detailScope !== 'essay_only' && detailDrawerItems.length > 0"
        class="detail-acc-filters"
      >
        <button
          type="button"
          class="detail-acc-chip"
          :class="{ 'is-active': detailStatusFilter === 'all' }"
          @click="detailStatusFilter = 'all'"
        >
          Semua ({{ detailStatusCounts.all }})
        </button>
        <button
          v-if="detailStatusCounts.correct > 0"
          type="button"
          class="detail-acc-chip"
          :class="{ 'is-active': detailStatusFilter === 'correct' }"
          @click="detailStatusFilter = 'correct'"
        >
          Benar ({{ detailStatusCounts.correct }})
        </button>
        <button
          v-if="detailStatusCounts.wrong > 0"
          type="button"
          class="detail-acc-chip"
          :class="{ 'is-active': detailStatusFilter === 'wrong' }"
          @click="detailStatusFilter = 'wrong'"
        >
          Salah ({{ detailStatusCounts.wrong }})
        </button>
        <button
          v-if="detailStatusCounts.pending > 0"
          type="button"
          class="detail-acc-chip"
          :class="{ 'is-active': detailStatusFilter === 'pending' }"
          @click="detailStatusFilter = 'pending'"
        >
          Menunggu ({{ detailStatusCounts.pending }})
        </button>
      </div>

      <div v-if="!filteredDetailDrawerItems.length" class="widget-drawer-empty">
        {{ detailScope === 'essay_only'
          ? 'Tidak ada butir soal uraian pada sesi peserta ini.'
          : (detailDrawerItems.length ? 'Tidak ada soal dengan status filter ini.' : 'Belum ada rincian jawaban tersimpan untuk peserta ini.') }}
      </div>
      <div v-else class="detail-answer-list">
        <div v-for="(ans, idx) in filteredDetailDrawerItems" :key="ans.id" class="detail-acc-item">
          <button
            type="button"
            class="detail-acc-trigger"
            :aria-expanded="expandedDetailAnswerIds.has(ans.id)"
            @click="toggleDetailAnswerExpand(ans.id)"
          >
            <span
              class="detail-acc-status"
              :class="`is-${getAttemptAnswerStatus(ans)}`"
              :title="getAttemptAnswerStatus(ans) === 'correct' ? 'Benar' : getAttemptAnswerStatus(ans) === 'wrong' ? 'Salah' : 'Menunggu'"
            >
              <Check v-if="getAttemptAnswerStatus(ans) === 'correct'" :size="13" :stroke-width="2.6" />
              <X v-else-if="getAttemptAnswerStatus(ans) === 'wrong'" :size="13" :stroke-width="2.6" />
              <Clock v-else :size="12" />
            </span>

            <div class="detail-acc-summary">
              <div class="detail-acc-q">
                <strong class="mono">#{{ ans.display_order || idx + 1 }}</strong>
                <span>· {{ detailQuestionSnippet(ans) }}</span>
              </div>
              <div class="detail-acc-a">Jawab: {{ formatParticipantAnswer(ans) }}</div>
            </div>

            <div class="detail-acc-right">
              <span class="detail-answer-score mono" :class="`is-${getAttemptAnswerStatus(ans)}`">
                {{ formatScoreNum(ans.earned_points ?? 0) }}/{{ formatScoreNum(ans.max_points ?? 0) }}
              </span>
              <ChevronDown
                :size="14"
                class="detail-acc-chevron"
                :class="{ 'is-open': expandedDetailAnswerIds.has(ans.id) }"
              />
            </div>
          </button>

          <div v-if="expandedDetailAnswerIds.has(ans.id)" class="detail-acc-body">
            <div
              v-if="ans.question?.question_type === 'benar_salah_stimulus' && ans.question?.payload?.stimulus_story"
              class="detail-answer-note"
            >
              <span class="essay-sub-label">Bacaan Stimulus</span>
              <div class="q-rich-content" v-html="sanitizeRichHtml(ans.question.payload.stimulus_story)" />
            </div>

            <div
              v-if="ans.question?.question_text"
              class="q-rich-content detail-answer-question"
              v-html="sanitizeRichHtml(ans.question.question_text)"
            />

            <div class="detail-acc-kv" :class="`is-${getAttemptAnswerStatus(ans)}`">
              <div>
                <span class="detail-answer-key">Jawaban Siswa:</span>
                <span class="detail-answer-val">{{ formatParticipantAnswer(ans) }}</span>
              </div>
              <div v-if="formatAnswerKeyPreview(ans)">
                <span class="detail-answer-key">{{ ans.question?.question_type === 'uraian' ? 'Rubrik:' : 'Kunci:' }}</span>
                <span class="detail-answer-val">{{ formatAnswerKeyPreview(ans) }}</span>
              </div>
            </div>

            <div v-if="ans.teacher_comment" class="detail-answer-note is-comment">
              <span class="essay-sub-label">Catatan Guru</span>
              <div>{{ ans.teacher_comment }}</div>
            </div>
          </div>
        </div>
      </div>

      <template #footer>
        <span>
          {{ detailScope === 'essay_only'
            ? `Skor Uraian: ${detailEssayPoints.earned}/${detailEssayPoints.max} poin · ${detailAttempt?.status === 'pending_review' ? 'Menunggu Koreksi' : 'Sudah Dikoreksi'}`
            : `Status: ${detailAttempt?.status === 'pending_review' ? 'Menunggu Koreksi Uraian' : 'Selesai'}` }}
        </span>
        <div style="display:flex;gap:8px;align-items:center">
          <AppButton
            v-if="hasPermission('academic.grade') && (detailAttempt?.item_answers || []).some((a: any) => a.question?.question_type === 'uraian')"
            size="sm"
            @click="openEssayGrading(detailAttempt)"
          >
            <FileEdit :size="14" /> {{ isAttemptPendingEssay(detailAttempt) ? 'Koreksi Esai' : 'Edit Nilai Esai' }}
          </AppButton>
          <AppButton size="sm" variant="secondary" @click="detailAttempt = null">Tutup</AppButton>
        </div>
      </template>
    </AppDrawer>

    <!-- MODAL FORM SOAL CEPAT (TANPA INPUT POIN / KODE / FIELD BERULANG) -->
    <AppFormModal
      :open="showBankModal"
      :title="editingBankId ? 'Edit Soal Bank' : attachNewQuestionToExam ? `Buat Soal Baru — ${activeBuilderExam?.title || ''}` : 'Tambah Soal ke Bank Soal'"
      :subtitle="attachNewQuestionToExam ? `${activeBuilderExam?.subject?.name || ''} · Otomatis masuk paket ujian (poin diatur di lembar paket ujian)` : ''"
      submit-label="Simpan Soal"
      wide
      :loading="saving"
      @close="showBankModal = false"
      @submit="submitBankQuestion"
    >
      <AppFormSection title="Tipe Soal">
        <AppSelect v-model="bankForm.question_type" label="Tipe Soal *" :options="questionTypeOptions" />
        <AppSelect
          v-if="!attachNewQuestionToExam"
          v-model="bankForm.subject_id"
          label="Mata Pelajaran"
          :options="[{ value: '', label: 'Lintas Mapel / Umum' }, ...subjects.map((s) => ({ value: s.id, label: s.name }))]"
        />
        <AppTextField
          v-if="attachNewQuestionToExam && activeBuilderExam?.timing_mode === 'per_question'"
          v-model.number="bankForm.default_seconds"
          type="number"
          min="10"
          max="1800"
          :label="`Durasi Khusus Soal Ini (kosong = ${activeBuilderExam.default_question_seconds || 45} detik)`"
        />
      </AppFormSection>

      <AppFormSection v-if="bankForm.question_type === 'benar_salah_stimulus'" title="Deskripsi Stimulus &amp; Daftar Soal Pernyataan">
        <div class="form-stack">
          <QuestionRichEditor
            v-model="bankForm.stimulus_story"
            placeholder="Tulis deskripsi bacaan, cerita, atau unggah gambar stimulus..."
            :min-height="64"
          />
          <div v-for="(it, idx) in bankForm.stimulus_items" :key="it.id" class="stimulus-stmt-card">
            <div class="stimulus-stmt-head">
              <span class="mono sub" style="font-weight:700;color:#334155">Soal Pernyataan #{{ idx + 1 }}</span>
              <div style="display:flex;gap:6px;align-items:center">
                <span class="sub" style="font-weight:600">Kunci:</span>
                <div class="stimulus-tf-toggle">
                  <button
                    v-for="tfVal in (['Benar', 'Salah'] as const)"
                    :key="tfVal"
                    type="button"
                    class="mini-tf-btn"
                    :class="{ 'is-correct': it.correct === tfVal }"
                    @click="it.correct = tfVal"
                  >
                    {{ tfVal }}
                  </button>
                </div>
                <button
                  v-if="bankForm.stimulus_items.length > 1"
                  type="button"
                  class="card-icon-btn is-danger"
                  title="Hapus pernyataan"
                  @click="removeStimulusRow(idx)"
                >
                  <Trash2 :size="14" />
                </button>
              </div>
            </div>
            <QuestionRichEditor
              v-model="it.statement"
              compact
              borderless
              :placeholder="`Tulis soal pernyataan #${idx + 1}...`"
              :min-height="34"
            />
          </div>
          <div>
            <AppButton size="sm" variant="secondary" @click="addStimulusRow"><Plus :size="14" /> Tambah Pernyataan</AppButton>
          </div>
        </div>
      </AppFormSection>

      <AppFormSection :title="bankForm.question_type === 'benar_salah_stimulus' ? 'Pembahasan (Opsional)' : 'Isi Pertanyaan &amp; Kunci Jawaban'">
        <div class="modal-editor-stack">
          <QuestionRichEditor
            v-if="bankForm.question_type !== 'benar_salah_stimulus'"
            v-model="bankForm.question_text"
            placeholder="Tulis pertanyaan, rumus, atau unggah gambar soal..."
            :min-height="64"
          />

          <template v-if="bankForm.question_type === 'pilihan_ganda'">
            <div class="editor-answer-block">
              <div class="editor-micro-label">PILIHAN JAWABAN</div>
              <div class="pg-grid is-single-col">
                <div
                  v-for="opt in ([
                    { key: 'A', field: 'option_a' },
                    { key: 'B', field: 'option_b' },
                    { key: 'C', field: 'option_c' },
                    { key: 'D', field: 'option_d' },
                  ] as const)"
                  :key="opt.key"
                  class="pg-opt-card"
                  :class="{ 'is-correct': bankForm.correct_option === opt.key }"
                >
                  <QuestionRichEditor
                    v-model="bankForm[opt.field]"
                    compact
                    borderless
                    :label="`Pilihan ${opt.key}`"
                    :min-height="30"
                    :placeholder="`Isi pilihan ${opt.key}...`"
                  >
                    <template v-if="bankForm.correct_option === opt.key" #toolbar-badge>
                      <span class="pg-key-mini-badge"><Check :size="11" /> Kunci</span>
                    </template>
                  </QuestionRichEditor>
                </div>
              </div>
              <div class="pg-key-selector-bar">
                <span class="pg-key-selector-label">Tentukan Kunci Jawaban Benar:</span>
                <div class="pg-key-btn-group">
                  <button
                    v-for="opt in (['A', 'B', 'C', 'D'] as const)"
                    :key="opt"
                    type="button"
                    class="pg-key-choice-btn"
                    :class="{ 'is-active': bankForm.correct_option === opt }"
                    @click="bankForm.correct_option = opt"
                  >
                    <Check v-if="bankForm.correct_option === opt" :size="13" />
                    <span>Jawaban {{ opt }}</span>
                  </button>
                </div>
              </div>
            </div>
          </template>

          <template v-else-if="bankForm.question_type === 'benar_salah'">
            <div class="editor-answer-block">
              <div class="editor-micro-label">TENTUKAN KUNCI JAWABAN BENAR</div>
              <div class="tf-grid">
                <button
                  v-for="tfVal in (['Benar', 'Salah'] as const)"
                  :key="tfVal"
                  type="button"
                  class="tf-choice-card"
                  :class="{ 'is-correct': bankForm.correct_tf === tfVal }"
                  @click="bankForm.correct_tf = tfVal"
                >
                  <span class="tf-check-circle" :class="{ 'is-correct': bankForm.correct_tf === tfVal }">
                    <Check :size="14" />
                  </span>
                  <span>{{ tfVal }}</span>
                </button>
              </div>
            </div>
          </template>

          <template v-else-if="bankForm.question_type === 'jawaban_singkat'">
            <AppTextField v-model.trim="bankForm.accepted_answers_raw" label="Daftar Jawaban Diterima (pisah koma) *" placeholder="2000, 2.000, rp2000" required />
            <AppTextField v-model.trim="bankForm.unit_suffix" label="Satuan di Samping Input (opsional)" placeholder="rupiah / cm / buah" />
          </template>

          <template v-else-if="bankForm.question_type === 'uraian'">
            <AppTextArea v-model.trim="bankForm.rubric_guide" label="Panduan / Rubrik Koreksi Guru" :rows="2" />
          </template>

          <div class="editor-answer-block">
            <div class="editor-micro-label">PEMBAHASAN RAMAH ANAK (OPSIONAL)</div>
            <QuestionRichEditor
              v-model="bankForm.friendly_tip"
              compact
              placeholder="Tulis pembahasan ramah anak atau unggah gambar pembahasan..."
              :min-height="48"
            />
          </div>
        </div>
      </AppFormSection>

      <template #footer="{ formId }">
        <button type="button" class="btn-secondary" :disabled="saving" @click="showBankModal = false">Batal</button>
        <button
          v-if="attachNewQuestionToExam && !editingBankId"
          type="submit"
          :form="formId"
          class="btn-secondary"
          :disabled="saving"
          @click="keepCreatingAnother = true"
        >
          Simpan &amp; Tambah Lagi
        </button>
        <button
          type="submit"
          :form="formId"
          class="btn-save"
          :disabled="saving"
          @click="keepCreatingAnother = false"
        >
          {{ saving ? 'Menyimpan...' : 'Simpan Soal' }}
        </button>
      </template>
    </AppFormModal>

    <!-- STANDARD RIGHT DRAWER: KOREKSI JAWABAN URAIAN / ESAI -->
    <AppDrawer
      :open="Boolean(activeEssayAttempt && showEssayDrawer)"
      title="Koreksi Jawaban Uraian"
      :subtitle="activeEssayAttempt ? `${activeEssayAttempt.participant_name} · ${activeExam?.title || ''}` : ''"
      :icon="FileEdit"
      wide
      @close="showEssayDrawer = false"
    >
      <div class="widget-w3-band is-first">Info Peserta</div>
      <div v-if="activeEssayAttempt" class="drawer-summary-list">
        <div class="drawer-summary-row">
          <span class="drawer-summary-label">Nama Peserta</span>
          <strong class="drawer-summary-val">{{ activeEssayAttempt.participant_name }}</strong>
        </div>
        <div class="drawer-summary-row">
          <span class="drawer-summary-label">Identitas &amp; Relasi</span>
          <span class="drawer-summary-val mono">
            {{ activeEssayAttempt.submitted_nisn ? `NISN ${activeEssayAttempt.submitted_nisn}` : activeEssayAttempt.attempt_code }}
            · {{ activeEssayAttempt.storage_mode === 'relasi_nisn' ? 'Relasi NISN' : 'Nilai Umum' }}
          </span>
        </div>
        <div class="drawer-summary-row">
          <span class="drawer-summary-label">Skor Objektif</span>
          <strong class="drawer-summary-val mono">{{ formatScoreNum(activeEssayAttempt.objective_score ?? 0) }}</strong>
        </div>
        <div class="drawer-summary-row">
          <span class="drawer-summary-label">Skor Akhir</span>
          <strong class="drawer-summary-val is-accent mono">{{ formatScoreNum(activeEssayAttempt.final_score ?? activeEssayAttempt.objective_score ?? 0) }}</strong>
        </div>
      </div>

      <div class="widget-w3-band">Daftar Jawaban Uraian ({{ essayItemsOfAttempt.length }})</div>
      <div v-if="!essayItemsOfAttempt.length" class="widget-drawer-empty">
        Tidak ada soal uraian pada sesi ujian ini.
      </div>
      <div v-else class="essay-grade-list">
        <div v-for="(ans, idx) in essayItemsOfAttempt" :key="ans.id" class="essay-grade-item">
          <div class="essay-grade-head">
            <span class="essay-sub-label">Pertanyaan #{{ idx + 1 }}</span>
            <span class="detail-answer-score mono">Maks {{ Number(ans.max_points || 0) }} Poin</span>
          </div>

          <div class="q-rich-content essay-grade-question" v-html="sanitizeRichHtml(ans.question?.question_text)" />

          <div class="detail-acc-kv is-correct">
            <div>
              <span class="essay-sub-label">Jawaban Siswa</span>
              <div class="essay-answer-text">{{ ans.answer_payload?.essay || '(Tidak dijawab)' }}</div>
            </div>
            <div v-if="ans.question?.payload?.rubric_guide" style="margin-top:4px">
              <span class="essay-sub-label">Rubrik Penilaian</span>
              <div class="essay-rubric-text">{{ ans.question.payload.rubric_guide }}</div>
            </div>
          </div>

          <div v-if="essayDrafts[ans.id]" class="essay-grade-inputs">
            <AppTextField
              v-model.number="essayDrafts[ans.id].teacher_score"
              type="number"
              min="0"
              :max="Number(ans.max_points || 0)"
              :label="`Skor (0–${Number(ans.max_points || 0)})`"
              :quick-values="[
                { value: 0, label: '0' },
                { value: Math.round((Number(ans.max_points || 0) / 2) * 10) / 10, label: '50%' },
                { value: Number(ans.max_points || 0), label: `Penuh (${Number(ans.max_points || 0)})` },
              ]"
            />
            <AppTextArea
              v-model.trim="essayDrafts[ans.id].teacher_comment"
              :rows="2"
              label="Catatan Guru (Opsional)"
              placeholder="Contoh: Bagus, cara berhitung sudah tepat dan jelas!"
            />
          </div>
        </div>
      </div>

      <template #footer>
        <span>Total {{ essayItemsOfAttempt.length }} soal uraian</span>
        <div style="display:flex;gap:8px;align-items:center">
          <AppButton size="sm" variant="secondary" :disabled="saving" @click="showEssayDrawer = false">Batal</AppButton>
          <AppButton size="sm" :disabled="saving || !essayItemsOfAttempt.length" @click="submitEssayGrades">
            {{ saving ? 'Menyimpan...' : 'Simpan Nilai Esai' }}
          </AppButton>
        </div>
      </template>
    </AppDrawer>

    <!-- STANDARD RIGHT DRAWER: BAHAS SOAL DI KELAS -->
    <AppDrawer
      :open="showReviewDrawer"
      :title="`Bahas Soal di Kelas (${reviewIndex + 1} / ${sortedAnalysisItems.length})`"
      :subtitle="activeExam?.title || analysisData?.exam?.title || ''"
      :icon="BookOpen"
      wide
      @close="showReviewDrawer = false"
    >
      <template v-if="currentReviewItem">
        <div class="widget-w3-band is-first">Statistik &amp; Kontrol Pembahasan</div>
        <div class="drawer-summary-list">
          <div class="drawer-summary-row">
            <span class="drawer-summary-label">Nomor &amp; Tipe Soal</span>
            <strong class="drawer-summary-val">
              Soal Asli #{{ currentReviewItem.order_num }} · {{ questionTypeLabels[currentReviewItem.question_type] }}
            </strong>
          </div>
          <div class="drawer-summary-row">
            <span class="drawer-summary-label">Hasil Peserta</span>
            <strong class="drawer-summary-val mono">
              <span style="color:#0f766e">{{ currentReviewItem.correct_count }} benar</span> ·
              <span style="color:#be123c">{{ currentReviewItem.wrong_count }} salah</span>
            </strong>
          </div>
          <div class="drawer-summary-row">
            <span class="drawer-summary-label">Kunci &amp; Pembahasan</span>
            <button type="button" class="topbar-btn is-compact" @click="showReviewKey = !showReviewKey">
              <component :is="showReviewKey ? EyeOff : Eye" :size="13" />
              <span>{{ showReviewKey ? 'Sembunyikan' : 'Tampilkan' }}</span>
            </button>
          </div>
        </div>

        <div class="widget-w3-band">Butir Soal &amp; Distribusi Jawaban Siswa</div>
        <div class="review-stage" style="padding:14px 18px">
          <div v-if="currentReviewItem.stimulus_story" class="review-stimulus">
            <div class="q-rich-content" v-html="sanitizeRichHtml(currentReviewItem.stimulus_story)" />
          </div>

          <div
            v-if="currentReviewItem.question_type !== 'benar_salah_stimulus'"
            class="review-question-text q-rich-content"
            v-html="sanitizeRichHtml(currentReviewItem.question_text)"
          />

          <div v-if="currentReviewItem.question_type === 'pilihan_ganda'" class="review-dist-list">
            <div
              v-for="opt in ['A', 'B', 'C', 'D']"
              :key="opt"
              class="review-dist-row"
              :class="{ 'is-key': showReviewKey && currentReviewItem.answer_key?.correct_option === opt }"
            >
              <div style="display:flex;align-items:flex-start;gap:10px;flex:1">
                <strong class="mono">{{ opt }}.</strong>
                <div class="q-rich-content" v-html="sanitizeRichHtml(currentReviewItem.payload?.options?.[opt] || '—')" />
              </div>
              <span class="pill-badge mono" data-tone="blue">
                {{ currentReviewItem.option_distribution?.[opt] ?? 0 }} siswa
              </span>
            </div>
          </div>

          <div v-else-if="currentReviewItem.question_type === 'benar_salah'" class="review-dist-list">
            <div
              v-for="tf in ['Benar', 'Salah']"
              :key="tf"
              class="review-dist-row"
              :class="{ 'is-key': showReviewKey && currentReviewItem.answer_key?.correct_tf === tf }"
            >
              <strong>{{ tf }}</strong>
              <span class="pill-badge mono" data-tone="blue">
                {{ currentReviewItem.tf_distribution?.[tf] ?? 0 }} siswa
              </span>
            </div>
          </div>

          <div v-else-if="currentReviewItem.question_type === 'benar_salah_stimulus'" class="review-dist-list">
            <div
              v-for="(st, sIdx) in currentReviewItem.stimulus_stats || []"
              :key="st.id"
              class="review-dist-row"
            >
              <div style="display:flex;align-items:flex-start;gap:8px;flex:1">
                <strong>{{ sIdx + 1 }}.</strong>
                <div>
                  <div class="q-rich-content" v-html="sanitizeRichHtml(st.statement)" />
                  <span v-if="showReviewKey" class="pill-badge" data-tone="mint" style="margin-top:4px">
                    Kunci: {{ st.correct_key }}
                  </span>
                </div>
              </div>
              <span class="mono sub">{{ st.correct_count }} benar · {{ st.wrong_count }} salah</span>
            </div>
          </div>

          <div v-else class="review-dist-list">
            <div class="sub"><strong>Contoh Jawaban Siswa:</strong></div>
            <div v-if="!(currentReviewItem.sample_responses || []).length" class="sub">Belum ada jawaban teks peserta.</div>
            <div v-for="(sr, rIdx) in currentReviewItem.sample_responses || []" :key="rIdx" class="review-dist-row">
              <span><strong>{{ sr.participant_name }}:</strong> {{ sr.text }}</span>
              <span v-if="sr.teacher_score !== undefined && sr.teacher_score !== null" class="pill-badge mono" data-tone="mint">
                Skor {{ sr.teacher_score }}
              </span>
              <span v-else-if="sr.is_correct !== undefined" class="pill-badge" :data-tone="sr.is_correct ? 'mint' : 'pink'">
                {{ sr.is_correct ? 'Benar' : 'Salah' }}
              </span>
            </div>
          </div>

          <div v-if="showReviewKey" class="review-key-box">
            <div v-if="currentReviewItem.question_type === 'jawaban_singkat'">
              <strong>Jawaban Diterima:</strong> {{ (currentReviewItem.answer_key?.accepted_answers || []).join(', ') }}
            </div>
            <div v-else-if="currentReviewItem.question_type === 'uraian' && currentReviewItem.payload?.rubric_guide">
              <strong>Panduan / Rubrik Guru:</strong> {{ currentReviewItem.payload.rubric_guide }}
            </div>
            <div v-if="currentReviewItem.friendly_tip">
              <strong>Pembahasan:</strong>
              <div class="q-rich-content" style="margin-top:4px" v-html="sanitizeRichHtml(currentReviewItem.friendly_tip)" />
            </div>
          </div>
        </div>
      </template>

      <template #footer>
        <AppButton size="sm" variant="secondary" :disabled="reviewIndex === 0" @click="stepReview(-1)">
          ← Sebelumnya
        </AppButton>
        <div style="display:flex;gap:8px;align-items:center">
          <AppButton size="sm" variant="secondary" @click="showReviewDrawer = false">Tutup</AppButton>
          <AppButton size="sm" :disabled="reviewIndex >= sortedAnalysisItems.length - 1" @click="stepReview(1)">
            Berikutnya →
          </AppButton>
        </div>
      </template>
    </AppDrawer>
  </section>
</template>

<style scoped>
.quiz-editor-shell {
  display: grid;
  gap: 12px;
}

.editor-topbar {
  background: #ffffff;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  padding: 10px 14px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
  position: sticky;
  top: 8px;
  z-index: 20;
  box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
}

.editor-topbar-left {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}

.topbar-divider {
  width: 1px;
  height: 26px;
  background: #e2e8f0;
}

.editor-topbar-info {
  display: grid;
  gap: 2px;
}

.editor-topbar-title {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  font-size: 14.5px;
  font-weight: 700;
  color: #0f172a;
}

.editor-topbar-right {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
}

.topbar-points-tag {
  display: inline-flex;
  align-items: center;
  height: 32px;
  padding: 0 10px;
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #f8fafc;
  color: #334155;
  font-size: 12px;
  font-weight: 700;
}

.topbar-points-tag.is-complete {
  border-color: #0f766e;
  color: #0f766e;
}

.topbar-btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 32px;
  padding: 0 11px;
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #ffffff;
  color: #334155;
  font-size: 12.5px;
  font-weight: 600;
  cursor: pointer;
  transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}

.topbar-btn:hover:not(:disabled) {
  background: #f1f5f9;
  border-color: #94a3b8;
  color: #0f172a;
}

.topbar-btn:disabled {
  opacity: 0.6;
  cursor: wait;
}

.topbar-btn.is-primary {
  background: #1e293b;
  border-color: #1e293b;
  color: #ffffff;
}

.topbar-btn.is-primary:hover:not(:disabled) {
  background: #0f172a;
  border-color: #0f172a;
  color: #ffffff;
}

.topbar-btn.is-compact {
  height: 28px;
  padding: 0 9px;
  font-size: 12px;
}

.editor-save-btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 32px;
  padding: 0 14px;
  border-radius: 4px;
  border: 1px solid #0f766e;
  background: #0f766e;
  color: #ffffff;
  font-size: 12.5px;
  font-weight: 600;
  cursor: pointer;
  transition: background 0.15s ease;
}

.unsaved-dot {
  width: 6px;
  height: 6px;
  border-radius: 999px;
  background: #fde68a;
}

.editor-save-btn:hover:not(:disabled) {
  background: #115e59;
}

.editor-save-btn:disabled {
  opacity: 0.65;
  cursor: wait;
}

.editor-empty-state {
  background: #ffffff;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  padding: 24px 20px;
  text-align: center;
  color: #475569;
  font-size: 13.5px;
}

.quiz-editor-list {
  display: grid;
  gap: 10px;
}

.quiz-view-card {
  background: #ffffff;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  padding: 12px 16px;
  display: grid;
  gap: 8px;
  cursor: pointer;
  box-shadow: 0 1px 4px rgba(15, 23, 42, 0.03);
  transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.quiz-view-card:hover {
  border-color: #64748b;
  box-shadow: 0 2px 8px rgba(15, 23, 42, 0.06);
}

.quiz-editor-card {
  background: #ffffff;
  border: 1px solid #94a3b8;
  border-left: 3px solid #1e293b;
  border-radius: 6px;
  padding: 14px 16px;
  display: grid;
  gap: 10px;
  box-shadow: 0 2px 10px rgba(15, 23, 42, 0.05);
}

.view-stimulus-box {
  padding: 9px 12px;
  border-radius: 4px;
  background: #f8fafc;
  border: 1px solid #cbd5e1;
  font-size: 13.5px;
  color: #1e293b;
}

.view-question-text {
  font-size: 14.5px;
  font-weight: 600;
  color: #0f172a;
}

.view-pg-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 8px;
}

.view-pg-chip {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 6px 10px;
  border-radius: 4px;
  border: 1px solid #e2e8f0;
  background: #f8fafc;
  font-size: 13px;
  font-weight: 500;
  color: #334155;
}

.view-pg-chip.is-correct {
  border-color: #0f766e;
  background: #f8fafc;
  color: #0f172a;
}

.view-opt-key {
  width: 22px;
  height: 22px;
  border-radius: 4px;
  background: #e2e8f0;
  color: #475569;
  font-size: 11px;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.view-pg-chip.is-correct .view-opt-key {
  background: #0f766e;
  color: #ffffff;
}

.view-meta-row {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.view-stmt-list {
  display: grid;
  gap: 6px;
}

.view-stmt-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  padding: 6px 10px;
  border-radius: 4px;
  background: #f8fafc;
  border: 1px solid #e2e8f0;
  font-size: 13px;
}

.view-click-hint {
  font-size: 11.5px;
  font-weight: 600;
  color: #64748b;
  text-align: right;
}

.quiz-card-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  flex-wrap: nowrap;
  padding-bottom: 8px;
  border-bottom: 1px solid #e2e8f0;
}

.quiz-card-title-group {
  display: flex;
  align-items: center;
  gap: 7px;
  min-width: 0;
  flex: 1 1 auto;
  flex-wrap: nowrap;
}

.q-num-badge {
  width: 24px;
  height: 24px;
  border-radius: 4px;
  background: #1e293b;
  color: #ffffff;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 12px;
  font-weight: 700;
  flex-shrink: 0;
}

.q-type-label {
  font-size: 11.5px;
  font-weight: 700;
  letter-spacing: 0.03em;
  color: #334155;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.card-meta-tag {
  display: inline-flex;
  align-items: center;
  padding: 2px 8px;
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #f8fafc;
  font-size: 11.5px;
  font-weight: 600;
  color: #475569;
}

.quiz-card-controls {
  display: flex;
  align-items: center;
  gap: 6px;
  flex: 0 0 auto;
  flex-wrap: nowrap;
  white-space: nowrap;
}

.timer-pill-select {
  height: 28px;
  padding: 0 8px;
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #f8fafc;
  font-size: 11.5px;
  font-weight: 600;
  color: #1e293b;
  cursor: pointer;
}

.points-pill {
  height: 28px;
  padding: 0 8px;
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #f8fafc;
  display: inline-flex;
  align-items: center;
  gap: 4px;
  font-size: 12px;
  font-weight: 600;
  color: #475569;
}

.points-pill input {
  width: 34px;
  border: none;
  background: transparent;
  text-align: right;
  font-size: 12px;
  font-weight: 700;
  color: #0f172a;
  outline: none;
  -moz-appearance: textfield;
}

.points-pill input::-webkit-outer-spin-button,
.points-pill input::-webkit-inner-spin-button {
  -webkit-appearance: none;
  margin: 0;
}

.card-icon-btn {
  width: 30px;
  height: 30px;
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #ffffff;
  color: #64748b;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
}

.card-icon-btn:hover:not(:disabled) {
  background: #f1f5f9;
  color: #0f172a;
}

.card-icon-btn:disabled {
  opacity: 0.35;
  cursor: default;
}

.card-icon-btn.is-danger:hover:not(:disabled) {
  background: #fef2f2;
  border-color: #fca5a5;
  color: #b91c1c;
}

.q-textarea {
  width: 100%;
  box-sizing: border-box;
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #ffffff;
  padding: 9px 12px;
  font-size: 13.5px;
  font-weight: 500;
  color: #0f172a;
  line-height: 1.5;
  resize: vertical;
  font-family: inherit;
}

.q-textarea:focus,
.stimulus-title-input:focus,
.stimulus-row-input:focus {
  outline: none;
  border-color: #475569;
  background: #ffffff;
}

.modal-editor-stack {
  display: grid;
  gap: 12px;
}

.editor-answer-block {
  display: grid;
  gap: 6px;
}

.editor-micro-label {
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.04em;
  color: #64748b;
}

.editor-micro-label.is-green {
  color: #334155;
}

.pg-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 8px;
}

.pg-grid.is-single-col {
  grid-template-columns: 1fr;
}

.pg-opt-card {
  min-width: 0;
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #ffffff;
  overflow: hidden;
  transition: border-color 0.15s ease;
}

.pg-opt-card:hover {
  border-color: #94a3b8;
}

.pg-opt-card:focus-within {
  border-color: #475569;
}

.pg-opt-card.is-correct {
  border-color: #0f766e;
  box-shadow: 0 0 0 1px #0f766e inset;
}

.pg-opt-card :deep(.q-rich-toolbar) {
  border-radius: 0;
  border-left: none;
  border-right: none;
  border-top: none;
  margin-bottom: 0;
}

.pg-opt-card :deep(.q-rich-body) {
  padding: 6px 10px;
}

.pg-key-mini-badge {
  display: inline-flex;
  align-items: center;
  gap: 3px;
  padding: 1px 6px;
  border-radius: 4px;
  background: #0f766e;
  color: #ffffff;
  font-size: 10.5px;
  font-weight: 700;
}

.pg-key-selector-bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  flex-wrap: wrap;
  padding: 8px 12px;
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #f8fafc;
}

.pg-key-selector-label {
  font-size: 12px;
  font-weight: 700;
  color: #334155;
}

.pg-key-btn-group {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
}

.pg-key-choice-btn {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 5px 12px;
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #ffffff;
  color: #334155;
  font-size: 12.5px;
  font-weight: 600;
  cursor: pointer;
  transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}

.pg-key-choice-btn:hover {
  background: #f1f5f9;
  border-color: #94a3b8;
  color: #0f172a;
}

.pg-key-choice-btn.is-active {
  background: #0f766e;
  border-color: #0f766e;
  color: #ffffff;
}

.tf-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px;
}

.tf-choice-card {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 9px 12px;
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #ffffff;
  font-size: 13.5px;
  font-weight: 600;
  color: #1e293b;
  cursor: pointer;
  transition: border-color 0.15s ease, background 0.15s ease;
}

.tf-choice-card.is-correct {
  border-color: #0f766e;
  background: #f8fafc;
  color: #0f172a;
}

.tf-check-circle {
  width: 22px;
  height: 22px;
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #f1f5f9;
  color: #64748b;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}

.tf-check-circle.is-correct {
  border-color: #0f766e;
  background: #0f766e;
  color: #ffffff;
}

.stimulus-editor-box {
  padding: 10px 12px;
  border-radius: 4px;
  background: #f8fafc;
  border: 1px solid #cbd5e1;
  display: grid;
  gap: 6px;
}

.stimulus-title-input {
  width: 100%;
  box-sizing: border-box;
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #ffffff;
  padding: 7px 10px;
  font-size: 13.5px;
  font-weight: 600;
  color: #0f172a;
}

.stimulus-rows {
  display: grid;
  gap: 8px;
}

.stimulus-stmt-card {
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #ffffff;
  overflow: hidden;
  display: grid;
  gap: 0;
}

.stimulus-stmt-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  flex-wrap: wrap;
  padding: 6px 10px;
  background: #f8fafc;
  border-bottom: 1px solid #e2e8f0;
}

.stimulus-stmt-card :deep(.q-rich-toolbar) {
  border-radius: 0;
  border-left: none;
  border-right: none;
  border-top: none;
  margin-bottom: 0;
}

.stimulus-stmt-card :deep(.q-rich-body) {
  padding: 7px 10px;
}

.stimulus-row {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.stimulus-row-input {
  flex: 1;
  min-width: 200px;
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #f8fafc;
  padding: 7px 10px;
  font-size: 13px;
  font-weight: 500;
  color: #0f172a;
}

.stimulus-tf-toggle {
  display: inline-flex;
  gap: 4px;
}

.mini-tf-btn {
  padding: 4px 10px;
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #ffffff;
  font-size: 12px;
  font-weight: 600;
  color: #475569;
  cursor: pointer;
}

.mini-tf-btn.is-correct {
  border-color: #0f766e;
  background: #0f766e;
  color: #ffffff;
}

.short-key-grid {
  display: grid;
  grid-template-columns: 1fr 200px;
  gap: 8px;
}

.short-key-input {
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #f8fafc;
  padding: 8px 12px;
  font-size: 13.5px;
  font-weight: 600;
  color: #0f172a;
  outline: none;
}

.short-unit-input {
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #f8fafc;
  padding: 8px 12px;
  font-size: 13px;
  font-weight: 500;
  color: #334155;
  outline: none;
}

.card-tip-row {
  display: grid;
  gap: 6px;
}

.tip-toggle-btn {
  justify-self: start;
  border: none;
  background: transparent;
  color: #475569;
  font-size: 12px;
  font-weight: 600;
  padding: 0;
  cursor: pointer;
}

.tip-toggle-btn:hover {
  color: #0f172a;
}

.tip-inline-input {
  width: 100%;
  box-sizing: border-box;
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #f8fafc;
  padding: 8px 10px;
  font-size: 12.5px;
  color: #334155;
  outline: none;
}

.quiz-add-dock {
  background: #f8fafc;
  border: 1px dashed #cbd5e1;
  border-radius: 6px;
  padding: 12px 14px;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  flex-wrap: wrap;
}

.add-dock-label {
  font-size: 11.5px;
  font-weight: 700;
  letter-spacing: 0.05em;
  color: #64748b;
  margin-right: 4px;
}

.dock-btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 7px 12px;
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #ffffff;
  color: #1e293b;
  font-size: 12.5px;
  font-weight: 600;
  cursor: pointer;
  transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}

.dock-btn:hover {
  background: #1e293b;
  border-color: #1e293b;
  color: #ffffff;
}

.dock-btn.is-library {
  background: #f1f5f9;
  color: #334155;
  border: 1px solid #cbd5e1;
}

.dock-btn.is-library:hover {
  background: #e2e8f0;
  color: #0f172a;
}

.mini-num-input {
  width: 78px;
  padding: 6px 8px;
  border-radius: 8px;
  border: 1.5px solid #cbd5e1;
  font-size: 13px;
}

.drawer-summary-list {
  padding: 4px 18px;
  background: #ffffff;
  border-bottom: 1px solid #e2e8f0;
  display: grid;
}

.drawer-summary-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 8px 0;
  border-bottom: 1px solid #f1f5f9;
  font-size: 12.5px;
}

.drawer-summary-row:last-child {
  border-bottom: 0;
}

.drawer-summary-label {
  color: #64748b;
  flex-shrink: 0;
}

.drawer-summary-val {
  color: #0f172a;
  text-align: right;
  word-break: break-word;
}

.drawer-summary-val.is-accent {
  color: #0f766e;
}

.detail-acc-filters {
  padding: 9px 18px;
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
  background: #f8fafc;
  border-bottom: 1px solid #eef2f6;
}

.detail-acc-chip {
  height: 26px;
  padding: 0 10px;
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #ffffff;
  color: #475569;
  font-size: 11.5px;
  font-weight: 600;
  cursor: pointer;
  transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}

.detail-acc-chip:hover:not(.is-active) {
  background: #f1f5f9;
  color: #0f172a;
}

.detail-acc-chip.is-active {
  background: #0f172a;
  border-color: #0f172a;
  color: #ffffff;
}

.detail-answer-list {
  display: grid;
  background: #ffffff;
}

.detail-acc-item {
  border-bottom: 1px solid #eef2f6;
}

.detail-acc-item:last-child {
  border-bottom: 0;
}

.detail-acc-trigger {
  width: 100%;
  padding: 10px 18px;
  border: 0;
  background: #ffffff;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  text-align: left;
  cursor: pointer;
  transition: background 0.15s ease;
}

.detail-acc-trigger:hover {
  background: #f8fafc;
}

.detail-acc-status {
  width: 24px;
  height: 24px;
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #f8fafc;
  color: #64748b;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.detail-acc-status.is-correct {
  border-color: #99f6e4;
  color: #0f766e;
  background: #ffffff;
}

.detail-acc-status.is-wrong {
  border-color: #fecdd3;
  color: #be123c;
  background: #ffffff;
}

.detail-acc-status.is-pending {
  border-color: #fde68a;
  color: #b45309;
  background: #ffffff;
}

.detail-acc-summary {
  flex: 1 1 auto;
  min-width: 0;
  display: grid;
  gap: 2px;
}

.detail-acc-q {
  display: flex;
  align-items: baseline;
  gap: 4px;
  font-size: 12.5px;
  font-weight: 600;
  color: #0f172a;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.detail-acc-q span {
  overflow: hidden;
  text-overflow: ellipsis;
}

.detail-acc-a {
  font-size: 12px;
  color: #64748b;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.detail-acc-right {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  flex-shrink: 0;
}

.detail-acc-chevron {
  color: #64748b;
  transition: transform 0.15s ease;
}

.detail-acc-chevron.is-open {
  transform: rotate(180deg);
}

.detail-answer-score {
  font-size: 11.5px;
  font-weight: 700;
  color: #64748b;
  white-space: nowrap;
}

.detail-answer-score.is-correct {
  color: #0f766e;
}

.detail-answer-score.is-wrong {
  color: #be123c;
}

.detail-answer-score.is-pending {
  color: #b45309;
}

.detail-acc-body {
  padding: 10px 18px 12px 52px;
  background: #f8fafc;
  border-top: 1px dashed #e2e8f0;
  display: grid;
  gap: 8px;
}

.detail-answer-question {
  font-size: 13px;
  font-weight: 600;
  line-height: 1.5;
  color: #0f172a;
}

.detail-acc-kv {
  border-left: 2px solid #cbd5e1;
  padding-left: 10px;
  display: grid;
  gap: 4px;
  font-size: 12.5px;
  line-height: 1.45;
  color: #334155;
}

.detail-acc-kv.is-correct {
  border-left-color: #0f766e;
}

.detail-acc-kv.is-wrong {
  border-left-color: #be123c;
}

.detail-acc-kv.is-pending {
  border-left-color: #b45309;
}

.detail-answer-key {
  font-weight: 600;
  color: #64748b;
  margin-right: 4px;
}

.detail-answer-val {
  white-space: pre-wrap;
  word-break: break-word;
  color: #0f172a;
}

.detail-answer-note {
  font-size: 12px;
  line-height: 1.45;
  color: #475569;
  border-left: 2px solid #cbd5e1;
  padding-left: 10px;
  display: grid;
  gap: 2px;
}

.detail-answer-note.is-comment {
  border-left-color: #0f766e;
  color: #0f172a;
}

.essay-grade-list {
  display: grid;
  background: #ffffff;
}

.essay-grade-item {
  padding: 14px 18px;
  border-bottom: 1px solid #eef2f6;
  background: #ffffff;
  display: grid;
  gap: 10px;
}

.essay-grade-item:last-child {
  border-bottom: 0;
}

.essay-grade-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.essay-sub-label {
  display: block;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: #64748b;
}

.essay-grade-question {
  font-size: 13.5px;
  font-weight: 600;
  line-height: 1.5;
  color: #0f172a;
}

.essay-answer-text {
  font-size: 13px;
  line-height: 1.5;
  color: #0f172a;
  white-space: pre-wrap;
}

.essay-rubric-text {
  font-size: 12.5px;
  line-height: 1.45;
  color: #475569;
}

.essay-grade-inputs {
  display: grid;
  grid-template-columns: 1fr;
  gap: 10px;
}

.analysis-highlights {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px;
}

.analysis-stat-card {
  padding: 12px 14px;
  border-radius: 6px;
  border: 1px solid #cbd5e1;
  border-left-width: 3px;
  background: #ffffff;
  display: grid;
  gap: 4px;
}

.analysis-stat-card.is-wrong {
  border-left-color: #be123c;
}

.analysis-stat-card.is-right {
  border-left-color: #0f766e;
}

.analysis-stat-card.is-amber {
  border-left-color: #b45309;
}

.analysis-stat-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.analysis-stat-kicker {
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: #64748b;
}

.analysis-stat-metric {
  font-size: 11px;
  font-weight: 700;
  padding: 2px 6px;
  border-radius: 4px;
  background: #f8fafc;
  border: 1px solid #e2e8f0;
}

.analysis-stat-metric.is-wrong {
  color: #be123c;
  border-color: #fecdd3;
}

.analysis-stat-metric.is-right {
  color: #0f766e;
  border-color: #99f6e4;
}

.analysis-stat-metric.is-amber {
  color: #b45309;
  border-color: #fde68a;
}

.analysis-stat-value {
  font-size: 13.5px;
  font-weight: 700;
  color: #0f172a;
}

.analysis-stat-meta {
  font-size: 12px;
  color: #475569;
}

.analysis-item-meta {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
}

.analysis-question-snippet {
  margin-top: 3px;
  font-size: 12.5px;
  color: #475569;
  line-height: 1.45;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

.analysis-question-snippet.is-essay-preview {
  margin-top: 0;
  color: #1e293b;
}

.analysis-question-snippet.is-empty {
  color: #94a3b8;
  font-style: italic;
}

.essay-status-text {
  font-size: 12.5px;
  font-weight: 600;
}

.essay-status-text.is-done {
  color: #0f766e;
}

.essay-status-text.is-pending {
  color: #b45309;
}

.essay-detail-icon-btn {
  width: 28px;
  height: 28px;
  border: 0;
  border-radius: 4px;
  background: transparent;
  color: #64748b;
  display: inline-grid;
  place-items: center;
  cursor: pointer;
  transition: background .15s, color .15s;
}

.essay-detail-icon-btn:hover {
  background: #f1f5f9;
  color: #0f172a;
}

.analysis-nowrap {
  white-space: nowrap;
}

.m-card-actions :deep(.row-menu-wrap) {
  flex: 0 0 auto;
}

.exam-compact-table :deep(.tbl thead th),
.exam-compact-table :deep(.tbl tbody td) {
  padding: 10px;
}

.exam-title-link {
  border: 0;
  background: transparent;
  padding: 0;
  font: inherit;
  font-weight: 700;
  color: #0f172a;
  text-align: left;
  cursor: pointer;
  transition: color 0.15s ease;
}

.exam-title-link:hover {
  color: #0f766e;
  text-decoration: underline;
}

.exam-token-tag {
  display: inline-block;
  padding: 2px 7px;
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #f8fafc;
  color: #0f172a;
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.03em;
}

.exam-setting-tags {
  display: flex;
  align-items: center;
  gap: 4px;
  flex-wrap: wrap;
}

.exam-setting-tags .card-meta-tag {
  white-space: nowrap;
}

.exam-settings-sub {
  margin-top: 4px;
  line-height: 1.4;
}

.exam-note-snippet {
  margin-top: 3px;
  font-size: 11.5px;
  color: #64748b;
  display: -webkit-box;
  -webkit-line-clamp: 1;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

.card-meta-tag.is-active-tag {
  border-color: #99f6e4;
  background: #ffffff;
  color: #0f766e;
  font-weight: 700;
}

.card-meta-tag.is-inactive-tag {
  border-color: #cbd5e1;
  background: #f8fafc;
  color: #64748b;
  font-weight: 600;
}

.review-stage {
  display: grid;
  gap: 14px;
}

.review-top-bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  flex-wrap: wrap;
}

.review-stimulus {
  padding: 12px 14px;
  border-radius: 12px;
  background: #fffbeb;
  border: 1px solid #fde68a;
  font-size: 13.5px;
  line-height: 1.55;
}

.review-question-text {
  font-size: 16.5px;
  font-weight: 700;
  line-height: 1.5;
  color: #18384f;
}

.review-dist-list {
  display: grid;
  gap: 8px;
}

.review-dist-row {
  padding: 10px 14px;
  border-radius: 10px;
  border: 1px solid #e2e8f0;
  background: #ffffff;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.review-dist-row.is-key {
  background: #ecfdf5;
  border-color: #34d399;
}

.review-key-box {
  padding: 12px 14px;
  border-radius: 12px;
  background: #eff6ff;
  border: 1px solid #bfdbfe;
  font-size: 13.5px;
  line-height: 1.55;
  display: grid;
  gap: 4px;
}

.review-nav-footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding-top: 6px;
}

.library-filter-row {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 8px;
}

.detail-topbar-nav {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.detail-menu-toggle {
  display: none;
  align-items: center;
  justify-content: center;
  width: 32px;
  height: 32px;
  padding: 0;
  border: 0;
  border-radius: 4px;
  background: transparent;
  color: #334155;
  cursor: pointer;
  transition: background 0.15s ease, color 0.15s ease;
}

.detail-menu-toggle:hover {
  background: #f1f5f9;
  color: #0f172a;
}

.detail-page-layout {
  display: grid;
  grid-template-columns: 224px minmax(0, 1fr);
  gap: 14px;
  align-items: start;
}

.detail-page-body {
  display: grid;
  gap: 12px;
  min-width: 0;
}

.detail-nav-right {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.detail-mobile-more {
  display: none;
}

.detail-desktop-more {
  display: inline-flex;
  align-items: center;
}

@media (max-width: 1100px) {
  .detail-menu-toggle {
    display: inline-flex;
  }

  .detail-page-layout {
    grid-template-columns: minmax(0, 1fr);
  }
}

@media (max-width: 720px) {
  .editor-topbar {
    position: static;
    padding: 10px 12px;
    gap: 10px;
  }

  .topbar-divider {
    display: none;
  }

  .editor-topbar-left {
    width: 100%;
    flex-direction: column;
    align-items: flex-start;
    gap: 8px;
  }

  .detail-topbar-nav {
    width: 100%;
    justify-content: space-between;
  }

  .detail-mobile-more {
    display: inline-flex;
    align-items: center;
  }

  .detail-desktop-more,
  .editor-topbar-right.is-mobile-empty {
    display: none;
  }

  .detail-save-push {
    margin-left: auto;
  }

  .editor-topbar-title {
    font-size: 14px;
    gap: 6px;
  }

  .editor-topbar-right {
    width: 100%;
    padding-top: 8px;
    border-top: 1px dashed #e2e8f0;
    gap: 6px;
  }

  .editor-topbar-right .topbar-btn,
  .editor-topbar-right .topbar-points-tag,
  .editor-topbar-right .editor-save-btn {
    height: 30px;
    padding: 0 10px;
    font-size: 12px;
  }

  .quiz-add-dock {
    padding: 12px;
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px;
  }

  .add-dock-label {
    grid-column: 1 / -1;
    margin: 0;
  }

  .dock-btn {
    width: 100%;
    justify-content: center;
    padding: 8px 10px;
    font-size: 12px;
  }

  .quiz-card-controls {
    gap: 4px;
  }

  .timer-pill-select {
    max-width: 80px;
    padding: 0 5px;
    font-size: 11px;
  }

  .points-pill {
    padding: 0 6px;
  }

  .points-pill input {
    width: 28px;
  }

  .analysis-highlights,
  .library-filter-row,
  .pg-grid,
  .view-pg-grid,
  .tf-grid,
  .short-key-grid {
    grid-template-columns: 1fr;
  }
}
</style>
