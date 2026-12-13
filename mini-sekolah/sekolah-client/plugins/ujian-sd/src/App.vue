<script setup lang="ts">
import { computed, onUnmounted, reactive, ref, watch } from 'vue';
import loginHeroImg from './assets/sd-login-hero.jpg';
import type { SdOptionKey, SdQuestionType, SdTfValue } from './data/dummySdExams';
import { sanitizeRichHtml } from '../../../src/lib/richHtml';

type Phase = 'login' | 'exam' | 'result';
type TimingMode = 'per_exam' | 'per_question';

interface LiveQuestion {
  attempt_answer_id: number;
  item_id: number;
  question_id: number;
  display_order: number;
  question_type: SdQuestionType;
  illustration_key?: 'apples' | 'clock' | 'shapes' | 'plant' | 'coins' | null;
  stimulus_title?: string | null;
  stimulus_story?: string | null;
  question_text: string;
  options?: Record<SdOptionKey, string> | null;
  stimulus_items?: Array<{ id: string; statement: string }> | null;
  unit_suffix?: string | null;
  placeholder?: string | null;
  points: number;
  effective_seconds?: number | null;
  is_locked: boolean;
  answer_payload?: SdAnswerEntry | null;
}

interface LiveExam {
  id: number;
  exam_code: string;
  title: string;
  target_level: string;
  grade_label?: string | null;
  assessment_type: string;
  timing_mode: TimingMode;
  duration_minutes: number;
  default_question_seconds?: number | null;
  shuffle_questions: boolean;
  shuffle_options: boolean;
  subject?: { name: string; kkm_score?: number };
  questions: LiveQuestion[];
}

interface SdAnswerEntry {
  choice?: SdOptionKey;
  tf?: SdTfValue;
  stimulus?: Record<string, SdTfValue>;
  text?: string;
  essay?: string;
}

interface LeaderboardEntry {
  rank: number;
  attempt_code: string;
  participant_name: string;
  storage_mode: 'relasi_nisn' | 'nilai_umum';
  score: number;
  duration_seconds: number;
  status: string;
  has_pending_essay: boolean;
  is_self: boolean;
}

interface LeaderboardData {
  total_participants: number;
  top: LeaderboardEntry[];
  self: LeaderboardEntry | null;
}

const phase = ref<Phase>('login');

const form = reactive({
  studentName: 'Budi',
  nisn: '',
  token: 'MTKSD',
});

const sampleTokens = ['MTKSD', 'BINSD', 'IPASD'];
const matchedExamMeta = ref<any | null>(null);
const loginLoading = ref(false);
const busyNav = ref(false);
const loginError = ref('');

const attempt = ref<any | null>(null);
const activeExam = ref<LiveExam | null>(null);
const answers = ref<Record<number, SdAnswerEntry>>({});
const checkLater = ref<Record<number, boolean>>({});
const currentIdx = ref(0);
const examRemainingSeconds = ref(0);
const questionRemainingSeconds = ref(0);
const revealedScore = ref<number | null>(null);

const showQuestionMap = ref(false);
const showFinishModal = ref(false);
const showAnswers = ref(false);

const resultAttempt = ref<any | null>(null);
const resultLeaderboard = ref<LeaderboardData | null>(null);
const reviewItems = ref<any[]>([]);

let timer: number | undefined;
let lookupDebounce: number | undefined;

const normalizedToken = computed(() => form.token.trim().toUpperCase());
const normalizedNisn = computed(() => form.nisn.trim());
const isLinkedNisn = computed(() => normalizedNisn.value.length > 0);

const questions = computed(() => activeExam.value?.questions || []);
const currentQuestion = computed(() => questions.value[currentIdx.value] || null);
const isPerQuestionMode = computed(() => activeExam.value?.timing_mode === 'per_question');

const answeredCount = computed(() => questions.value.filter((q) => isQuestionAnswered(q)).length);
const checkCount = computed(() => Object.values(checkLater.value).filter(Boolean).length);
const progressPct = computed(() => {
  if (!questions.value.length) return 0;
  if (isPerQuestionMode.value) {
    return Math.round(((currentIdx.value + 1) / questions.value.length) * 100);
  }
  return Math.round((answeredCount.value / questions.value.length) * 100);
});

const questionTypeLabels: Record<SdQuestionType, string> = {
  pilihan_ganda: 'Pilihan Ganda',
  benar_salah_stimulus: 'Cerita · Benar / Salah',
  benar_salah: 'Benar / Salah',
  jawaban_singkat: 'Jawaban Singkat',
  uraian: 'Uraian Esai',
};

const calmExamTimerText = computed(() => {
  const s = Math.max(0, examRemainingSeconds.value);
  if (s > 180) return `${Math.ceil(s / 60)} menit`;
  const m = Math.floor(s / 60);
  const rem = s % 60;
  return `${String(m).padStart(2, '0')}:${String(rem).padStart(2, '0')}`;
});

const questionTimerPct = computed(() => {
  const limit = currentQuestion.value?.effective_seconds || activeExam.value?.default_question_seconds || 1;
  return Math.max(0, Math.min(100, Math.round((questionRemainingSeconds.value / limit) * 100)));
});

function isQuestionAnswered(q: LiveQuestion): boolean {
  const entry = answers.value[q.item_id];
  if (!entry) return false;
  switch (q.question_type) {
    case 'pilihan_ganda':
      return Boolean(entry.choice);
    case 'benar_salah':
      return Boolean(entry.tf);
    case 'benar_salah_stimulus':
      return Boolean(
        q.stimulus_items?.length && q.stimulus_items.every((it) => Boolean(entry.stimulus?.[it.id])),
      );
    case 'jawaban_singkat':
      return Boolean(entry.text?.trim());
    case 'uraian':
      return Boolean(entry.essay?.trim());
  }
}

function formatMapPreview(q: LiveQuestion): string {
  const entry = answers.value[q.item_id];
  if (!entry) return '';
  if (q.question_type === 'pilihan_ganda') return entry.choice || '';
  if (q.question_type === 'benar_salah') return entry.tf === 'Benar' ? 'B' : entry.tf === 'Salah' ? 'S' : '';
  if (q.question_type === 'benar_salah_stimulus') {
    const done = Object.keys(entry.stimulus || {}).length;
    const tot = q.stimulus_items?.length || 0;
    return done ? `${done}/${tot}` : '';
  }
  if (q.question_type === 'jawaban_singkat') return entry.text?.trim() ? 'Aa' : '';
  if (q.question_type === 'uraian') return entry.essay?.trim() ? 'Esai' : '';
  return '';
}

function formatLookupTiming(ex: any): string {
  if (ex.timing_mode === 'per_question') {
    return `${ex.default_question_seconds || 45} dtk/soal`;
  }
  return `${ex.duration_minutes} menit`;
}

function formatDuration(sec: number): string {
  const m = Math.floor(sec / 60);
  const s = sec % 60;
  return m > 0 ? `${m}m ${s}s` : `${s} dtk`;
}

async function fetchJson(url: string, init?: RequestInit) {
  const res = await fetch(url, {
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    ...init,
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    const firstErr = data?.errors ? Object.values(data.errors).flat()[0] : null;
    throw new Error(String(firstErr || data?.message || 'Terjadi kesalahan server.'));
  }
  return data;
}

async function lookupTokenMeta(token: string) {
  if (!token) {
    matchedExamMeta.value = null;
    return;
  }
  try {
    const res = await fetchJson(`/api/public/exams/lookup?token=${encodeURIComponent(token)}`);
    matchedExamMeta.value = res.exam || null;
  } catch {
    matchedExamMeta.value = null;
  }
}

watch(
  normalizedToken,
  (val) => {
    if (lookupDebounce) window.clearTimeout(lookupDebounce);
    lookupDebounce = window.setTimeout(() => lookupTokenMeta(val), 180);
  },
  { immediate: true },
);

function useDummyToken(token: string) {
  form.token = token;
  loginError.value = '';
}

function hydrateSessionPayload(data: any) {
  attempt.value = data.attempt;
  activeExam.value = data.exam;
  examRemainingSeconds.value = Number(data.remaining_seconds ?? 0);
  revealedScore.value = data.revealed_score !== null && data.revealed_score !== undefined ? Number(data.revealed_score) : null;

  const restored: Record<number, SdAnswerEntry> = {};
  for (const q of data.exam?.questions || []) {
    if (q.answer_payload) {
      restored[q.item_id] = q.answer_payload;
    }
  }
  answers.value = restored;

  const order = Number(data.attempt?.current_question_order || 1);
  currentIdx.value = Math.max(0, Math.min((data.exam?.questions?.length || 1) - 1, order - 1));

  const qLimit = currentQuestion.value?.effective_seconds || data.exam?.default_question_seconds || 45;
  questionRemainingSeconds.value =
    data.question_remaining_seconds !== null && data.question_remaining_seconds !== undefined
      ? Number(data.question_remaining_seconds)
      : Number(qLimit);
}

async function startExamFlow() {
  loginError.value = '';
  if (!form.studentName.trim()) {
    loginError.value = 'Yuk tulis nama kamu dulu ya!';
    return;
  }
  if (!normalizedToken.value) {
    loginError.value = 'Yuk masukkan token ujian dari Ibu/Bapak Guru!';
    return;
  }

  loginLoading.value = true;
  try {
    const data = await fetchJson('/api/public/exams/login', {
      method: 'POST',
      body: JSON.stringify({
        token_code: normalizedToken.value,
        student_name: form.studentName.trim(),
        nisn: normalizedNisn.value || null,
      }),
    });

    if (data.attempt?.status && data.attempt.status !== 'in_progress') {
      // Sudah selesai dikerjakan sebelumnya -> langsung tampilkan hasil & leaderboard
      activeExam.value = data.exam;
      attempt.value = data.attempt;
      const submitted = await fetchJson(`/api/public/exams/attempts/${data.attempt.attempt_code}/submit`, {
        method: 'POST',
        body: JSON.stringify({}),
      });
      applyResultPayload(submitted);
      return;
    }

    hydrateSessionPayload(data);
    checkLater.value = {};
    showQuestionMap.value = false;
    showFinishModal.value = false;
    showAnswers.value = false;
    phase.value = 'exam';
    startTicker();
  } catch (err: any) {
    loginError.value = err.message;
  } finally {
    loginLoading.value = false;
  }
}

function startTicker() {
  if (timer) window.clearInterval(timer);
  timer = window.setInterval(() => {
    if (!activeExam.value || phase.value !== 'exam') return;

    if (isPerQuestionMode.value) {
      if (questionRemainingSeconds.value > 0) {
        questionRemainingSeconds.value--;
        if (questionRemainingSeconds.value === 0) {
          void advanceOrFinishPerQuestion(true);
        }
      }
      return;
    }

    if (examRemainingSeconds.value > 0) {
      examRemainingSeconds.value--;
      if (examRemainingSeconds.value === 0) {
        void finishExam();
      }
    }
  }, 1000);
}

let answerSaveTimers: Record<number, number> = {};

function persistAnswer(itemId: number, payload: SdAnswerEntry, immediate = true) {
  answers.value = { ...answers.value, [itemId]: payload };
  if (!attempt.value) return;

  const send = () => {
    void fetchJson(`/api/public/exams/attempts/${attempt.value.attempt_code}/answer`, {
      method: 'POST',
      body: JSON.stringify({ item_id: itemId, answer_payload: payload }),
    }).catch(() => {});
  };

  if (immediate) {
    send();
  } else {
    if (answerSaveTimers[itemId]) window.clearTimeout(answerSaveTimers[itemId]);
    answerSaveTimers[itemId] = window.setTimeout(send, 300);
  }
}

function chooseAnswer(itemId: number, opt: SdOptionKey) {
  persistAnswer(itemId, { ...answers.value[itemId], choice: opt }, true);
}

function chooseTf(itemId: number, val: SdTfValue) {
  persistAnswer(itemId, { ...answers.value[itemId], tf: val }, true);
}

function chooseStimulusTf(itemId: number, stmtId: string, val: SdTfValue) {
  const prev = answers.value[itemId]?.stimulus || {};
  persistAnswer(
    itemId,
    { ...answers.value[itemId], stimulus: { ...prev, [stmtId]: val } },
    true,
  );
}

function updateShortAnswer(itemId: number, text: string) {
  persistAnswer(itemId, { ...answers.value[itemId], text }, false);
}

function updateEssayAnswer(itemId: number, essay: string) {
  persistAnswer(itemId, { ...answers.value[itemId], essay }, false);
}

async function advanceOrFinishPerQuestion(expired = false) {
  if (!attempt.value || busyNav.value) return;
  busyNav.value = true;
  try {
    // Ensure current question's latest text/essay is flushed before advance
    if (currentQuestion.value && answers.value[currentQuestion.value.item_id]) {
      await fetchJson(`/api/public/exams/attempts/${attempt.value.attempt_code}/answer`, {
        method: 'POST',
        body: JSON.stringify({
          item_id: currentQuestion.value.item_id,
          answer_payload: answers.value[currentQuestion.value.item_id],
        }),
      }).catch(() => {});
    }

    const res = await fetchJson(`/api/public/exams/attempts/${attempt.value.attempt_code}/advance`, {
      method: 'POST',
      body: JSON.stringify({ expired }),
    });

    if (res.leaderboard) {
      applyResultPayload(res);
    } else {
      hydrateSessionPayload(res);
    }
  } catch (err: any) {
    loginError.value = err.message;
  } finally {
    busyNav.value = false;
  }
}

async function finishExam() {
  if (!attempt.value || busyNav.value) return;
  busyNav.value = true;
  showFinishModal.value = false;
  try {
    if (isPerQuestionMode.value) {
      await advanceOrFinishPerQuestion(false);
      return;
    }

    const res = await fetchJson(`/api/public/exams/attempts/${attempt.value.attempt_code}/submit`, {
      method: 'POST',
      body: JSON.stringify({ answers: answers.value }),
    });
    applyResultPayload(res);
  } finally {
    busyNav.value = false;
  }
}

function applyResultPayload(res: any) {
  if (timer) window.clearInterval(timer);
  showFinishModal.value = false;
  showQuestionMap.value = false;
  resultAttempt.value = res.attempt;
  resultLeaderboard.value = res.leaderboard || null;
  reviewItems.value = res.review_items || [];
  phase.value = 'result';
}

function goToQuestion(idx: number) {
  if (isPerQuestionMode.value) return;
  currentIdx.value = idx;
  showQuestionMap.value = false;
}

function toggleCheckLater(qId: number) {
  checkLater.value = { ...checkLater.value, [qId]: !checkLater.value[qId] };
}

function backToStart() {
  if (timer) window.clearInterval(timer);
  phase.value = 'login';
  activeExam.value = null;
  attempt.value = null;
  answers.value = {};
  checkLater.value = {};
  revealedScore.value = null;
  resultAttempt.value = null;
  resultLeaderboard.value = null;
  reviewItems.value = [];
  showFinishModal.value = false;
  showQuestionMap.value = false;
  showAnswers.value = false;
}

const brandLetters = [
  { ch: 'U', color: '#F06A6A' },
  { ch: 'j', color: '#F59E0B' },
  { ch: 'i', color: '#5DA9E9' },
  { ch: 'a', color: '#38B889' },
  { ch: 'n', color: '#9D7CE8' },
  { ch: 'S', color: '#EE73A8' },
  { ch: 'D', color: '#EB9B3E' },
];

onUnmounted(() => {
  if (timer) window.clearInterval(timer);
});
</script>

<template>
  <!-- 1. LOGIN ANAK SD/MI (STORYBOOK + TOKEN LOOKUP + NISN OPSIONAL) -->
  <div v-if="phase === 'login'" class="kids-backdrop">
    <div class="kids-phone-card">
      <svg class="kids-clouds" viewBox="0 0 400 72" fill="none" aria-hidden="true">
        <path d="M28 46c-8 0-14-5-14-12s6-12 14-12c2-7 9-12 17-12 9 0 16 6 17 13 6 1 11 5 11 11 0 7-6 12-14 12H28Z" fill="#FFFFFF" opacity="0.7" />
        <path d="M322 38c-6 0-11-4-11-9s5-9 11-9c1-5 7-9 13-9 7 0 13 4 14 10 5 1 8 4 8 8 0 5-5 9-11 9h-24Z" fill="#FFFFFF" opacity="0.75" />
      </svg>

      <div class="kids-card-body">
        <div class="kids-brand-wrap">
          <h1 class="kids-logo" aria-label="UjianSD">
            <span v-for="(item, idx) in brandLetters" :key="idx" class="kids-logo-char" :style="{ color: item.color }">
              {{ item.ch }}
            </span>
          </h1>
          <p class="kids-tagline">Ujian Online Ramah Anak SD / MI</p>
        </div>

        <form class="kids-form" @submit.prevent="startExamFlow">
          <div class="kids-field">
            <input
              id="sd-token"
              v-model.trim="form.token"
              class="kids-pill-input kids-pill-token mono"
              placeholder="Token Ujian (contoh: MTKSD)"
              autocomplete="off"
              aria-label="Kode Token Ujian"
              required
            />
            <div v-if="matchedExamMeta" class="kids-token-pill">
              {{ matchedExamMeta.subject?.name }} · {{ matchedExamMeta.items_count }} soal · {{ formatLookupTiming(matchedExamMeta) }}
            </div>
          </div>

          <div class="kids-field">
            <input
              id="sd-name"
              v-model.trim="form.studentName"
              class="kids-pill-input"
              placeholder="Nama Kamu"
              aria-label="Nama Lengkap atau Panggilan"
              required
            />
          </div>

          <div class="kids-field">
            <input
              id="sd-nisn"
              v-model.trim="form.nisn"
              class="kids-pill-input mono"
              inputmode="numeric"
              placeholder="NISN (Opsional · kosong = Nilai Umum)"
              aria-label="Nomor NISN Opsional"
            />
            <div class="kids-nisn-note" :class="isLinkedNisn ? 'is-linked' : 'is-general'">
              {{ isLinkedNisn ? `Terrelasi ke NISN: ${normalizedNisn}` : 'NISN dikosongkan → masuk Nilai Umum' }}
            </div>
          </div>

          <p v-if="loginError" class="sd-err">{{ loginError }}</p>

          <button type="submit" class="kids-go-btn" :disabled="loginLoading">
            {{ loginLoading ? 'MEMBUKA...' : 'GO' }}
          </button>
        </form>

        <div class="kids-sub-links">
          <div class="kids-token-row">
            <span>Token contoh:</span>
            <button
              v-for="tk in sampleTokens"
              :key="tk"
              type="button"
              class="kids-chip-link mono"
              :class="{ 'is-active': normalizedToken === tk }"
              @click="useDummyToken(tk)"
            >
              {{ tk }}
            </button>
          </div>
          <a class="kids-portal-link" href="http://localhost:5173/ujian" target="_blank" rel="noopener">
            Kelola Soal di Admin? <span>Buka Admin</span>
          </a>
        </div>
      </div>

      <div class="kids-hero-art">
        <img :src="loginHeroImg" alt="Ilustrasi dua siswa SD naik dinosaurus hijau ceria" class="kids-hero-img" />
      </div>
    </div>
  </div>

  <!-- 2. WORKSPACE SOAL ZERO-SCROLL -->
  <div v-else-if="phase === 'exam' && activeExam" class="sd-exam-viewport">
    <header class="sd-topbar">
      <div class="sd-topbar-inner">
        <div class="sd-topbar-identity">
          <div class="sd-student-avatar" aria-hidden="true">
            {{ form.studentName.trim().charAt(0).toUpperCase() || 'S' }}
          </div>
          <div class="sd-identity-text">
            <div class="sd-title-line">
              <strong class="sd-topbar-title">{{ activeExam.title }}</strong>
              <span v-if="activeExam.grade_label" class="sd-grade-chip">{{ activeExam.grade_label }}</span>
            </div>
            <div class="sd-topbar-sub">
              <span>{{ form.studentName }}</span>
              <span aria-hidden="true">·</span>
              <span>{{ activeExam.subject?.name }}</span>
              <template v-if="attempt?.submitted_nisn">
                <span aria-hidden="true">·</span>
                <span class="mono">NISN {{ attempt.submitted_nisn }}</span>
              </template>
            </div>
          </div>
        </div>

        <div class="sd-topbar-metrics">
          <!-- Skor HANYA tampil pada mode per_question (dan nilainya terupdate setelah pindah soal!) -->
          <div v-if="isPerQuestionMode && revealedScore !== null" class="sd-metric-pill is-score">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
              <path d="M12 2l2.9 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l7.1-1.01L12 2z" />
            </svg>
            <span class="sd-metric-label">Skor</span>
            <strong class="sd-metric-val mono">{{ Math.round(revealedScore) }}</strong>
          </div>

          <div
            v-if="!isPerQuestionMode"
            class="sd-metric-pill is-timer"
            :class="{ 'is-urgent': examRemainingSeconds <= 180 }"
          >
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
              <circle cx="12" cy="12" r="9" />
              <path d="M12 7v5l3 2" stroke-linecap="round" />
            </svg>
            <span class="sd-metric-label">Ujian</span>
            <strong class="sd-metric-val">{{ calmExamTimerText }}</strong>
          </div>

          <div
            v-else
            class="sd-metric-pill is-timer"
            :class="{ 'is-urgent': questionRemainingSeconds <= 10 }"
          >
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
              <circle cx="12" cy="12" r="9" />
              <path d="M12 7v5l3 2" stroke-linecap="round" />
            </svg>
            <span class="sd-metric-label">Soal ini</span>
            <strong class="sd-metric-val mono">{{ questionRemainingSeconds }} dtk</strong>
          </div>
        </div>

        <button type="button" class="sd-exit-btn" @click="showFinishModal = true">
          Akhiri
        </button>
      </div>

      <div class="sd-progress-track" aria-hidden="true">
        <div class="sd-progress-bar" :style="{ width: `${progressPct}%` }" />
      </div>
    </header>

    <main class="sd-exam-stage">
      <section v-if="currentQuestion" class="sd-question-card">
        <div class="sd-card-head">
          <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
            <span class="sd-pill mono" data-tone="blue">SOAL {{ currentIdx + 1 }} DARI {{ questions.length }}</span>
            <span class="sd-type-chip">{{ questionTypeLabels[currentQuestion.question_type] }}</span>
          </div>

          <button
            v-if="!isPerQuestionMode"
            type="button"
            class="sd-pin-btn"
            :class="{ 'is-pinned': Boolean(checkLater[currentQuestion.item_id]) }"
            @click="toggleCheckLater(currentQuestion.item_id)"
          >
            <svg width="14" height="14" viewBox="0 0 24 24" :fill="checkLater[currentQuestion.item_id] ? 'currentColor' : 'none'" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
              <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z" />
            </svg>
            {{ checkLater[currentQuestion.item_id] ? 'Ditandai cek lagi' : 'Ingatkan cek lagi' }}
          </button>
          <span v-else class="sd-type-chip">Mode maju per soal (tidak bisa kembali)</span>
        </div>

        <div
          v-if="isPerQuestionMode"
          class="sd-qtimer-strip"
          :class="{ 'is-urgent': questionRemainingSeconds <= 10 }"
        >
          <div class="sd-qtimer-label">
            <span>Waktu soal ini: <strong>{{ questionRemainingSeconds }} detik</strong> — selesai tidak selesai lanjut otomatis</span>
          </div>
          <div class="sd-qtimer-track">
            <div class="sd-qtimer-fill" :style="{ width: `${questionTimerPct}%` }" />
          </div>
        </div>

        <div class="sd-prompt-row" :class="{ 'has-illustration': Boolean(currentQuestion.illustration_key) }">
          <div v-if="currentQuestion.illustration_key === 'apples'" class="sd-illustration">
            <svg viewBox="0 0 280 110" aria-label="4 apel merah dan 3 apel hijau">
              <rect x="10" y="15" width="115" height="80" rx="16" fill="#FFE4EE" stroke="#FFB8D2" stroke-width="2" />
              <circle cx="40" cy="45" r="13" fill="#FF6B8B" /><circle cx="70" cy="45" r="13" fill="#FF6B8B" />
              <circle cx="40" cy="74" r="13" fill="#FF6B8B" /><circle cx="70" cy="74" r="13" fill="#FF6B8B" />
              <text x="102" y="62" font-size="16" font-weight="800" fill="#7A1D3D">4</text>
              <text x="137" y="62" font-size="22" font-weight="800" fill="#18384F">+</text>
              <rect x="155" y="15" width="115" height="80" rx="16" fill="#DCF8EE" stroke="#9AE3CA" stroke-width="2" />
              <circle cx="185" cy="45" r="13" fill="#2EB88A" /><circle cx="215" cy="45" r="13" fill="#2EB88A" />
              <circle cx="185" cy="74" r="13" fill="#2EB88A" />
              <text x="246" y="62" font-size="16" font-weight="800" fill="#14533C">3</text>
            </svg>
          </div>
          <div v-else-if="currentQuestion.illustration_key === 'clock'" class="sd-illustration">
            <svg viewBox="0 0 150 150" aria-label="Jam menunjuk pukul 09.00">
              <circle cx="75" cy="75" r="62" fill="#E2F2FF" stroke="#18384F" stroke-width="4" />
              <text x="75" y="30" text-anchor="middle" font-size="14" font-weight="800" fill="#18384F">12</text>
              <text x="122" y="80" text-anchor="middle" font-size="14" font-weight="800" fill="#18384F">3</text>
              <text x="75" y="130" text-anchor="middle" font-size="14" font-weight="800" fill="#18384F">6</text>
              <text x="28" y="80" text-anchor="middle" font-size="14" font-weight="800" fill="#18384F">9</text>
              <line x1="75" y1="75" x2="75" y2="34" stroke="#356F92" stroke-width="4" stroke-linecap="round" />
              <line x1="75" y1="75" x2="43" y2="75" stroke="#18384F" stroke-width="5" stroke-linecap="round" />
              <circle cx="75" cy="75" r="5" fill="#18384F" />
            </svg>
          </div>
          <div v-else-if="currentQuestion.illustration_key === 'shapes'" class="sd-illustration">
            <svg viewBox="0 0 180 130" aria-label="Persegi sisi 5 cm">
              <rect x="45" y="20" width="85" height="85" rx="6" fill="#FBF8CC" stroke="#18384F" stroke-width="3" />
              <text x="87" y="14" text-anchor="middle" font-size="13" font-weight="700" fill="#18384F">5 cm</text>
              <text x="148" y="67" font-size="13" font-weight="700" fill="#18384F">5 cm</text>
            </svg>
          </div>
          <div v-else-if="currentQuestion.illustration_key === 'coins'" class="sd-illustration">
            <svg viewBox="0 0 240 90" aria-label="Uang Rp5.000 dikurangi Rp3.000">
              <rect x="12" y="18" width="96" height="54" rx="10" fill="#C4F4E4" stroke="#14533C" stroke-width="2" />
              <text x="60" y="50" text-anchor="middle" font-size="14" font-weight="800" fill="#14533C">Rp5.000</text>
              <text x="122" y="52" text-anchor="middle" font-size="22" font-weight="800" fill="#18384F">-</text>
              <rect x="136" y="18" width="92" height="54" rx="10" fill="#FEE1C5" stroke="#6E3B12" stroke-width="2" />
              <text x="182" y="50" text-anchor="middle" font-size="14" font-weight="800" fill="#6E3B12">Rp3.000</text>
            </svg>
          </div>
          <div v-else-if="currentQuestion.illustration_key === 'plant'" class="sd-illustration">
            <svg viewBox="0 0 180 140" aria-label="Bagian tumbuhan">
              <rect x="20" y="96" width="140" height="32" rx="8" fill="#FEE1C5" />
              <line x1="90" y1="35" x2="90" y2="96" stroke="#14533C" stroke-width="5" stroke-linecap="round" />
              <ellipse cx="68" cy="62" rx="18" ry="9" fill="#2EB88A" />
              <ellipse cx="112" cy="54" rx="18" ry="9" fill="#2EB88A" />
              <circle cx="90" cy="26" r="14" fill="#FFD0E1" stroke="#7A1D3D" stroke-width="2" />
              <path d="M90 96 L74 118 M90 96 L90 122 M90 96 L106 118" stroke="#6E3B12" stroke-width="3" stroke-linecap="round" />
            </svg>
          </div>

          <div v-if="currentQuestion.question_type !== 'benar_salah_stimulus'" class="sd-question-text q-rich-content" v-html="sanitizeRichHtml(currentQuestion.question_text)" />
        </div>

        <!-- 1. PILIHAN GANDA -->
        <div v-if="currentQuestion.question_type === 'pilihan_ganda' && currentQuestion.options" class="sd-options">
          <button
            v-for="opt in (['A', 'B', 'C', 'D'] as SdOptionKey[])"
            :key="opt"
            type="button"
            class="sd-option-btn"
            :class="{ 'is-selected': answers[currentQuestion.item_id]?.choice === opt }"
            @click="chooseAnswer(currentQuestion.item_id, opt)"
          >
            <span class="sd-option-badge">{{ opt }}</span>
            <span class="q-rich-content" v-html="sanitizeRichHtml(currentQuestion.options[opt])" />
          </button>
        </div>

        <!-- 2. STIMULUS + BENAR/SALAH -->
        <div v-else-if="currentQuestion.question_type === 'benar_salah_stimulus'" class="sd-stimulus-layout">
          <article class="sd-story-box">
            <span class="sd-story-tag">Cerita Bacaan</span>
            <h3 v-if="currentQuestion.stimulus_title" class="sd-story-title">{{ currentQuestion.stimulus_title }}</h3>
            <div class="sd-story-text q-rich-content" v-html="sanitizeRichHtml(currentQuestion.stimulus_story)" />
          </article>

          <div class="sd-stimulus-list">
            <div v-for="(item, sIdx) in currentQuestion.stimulus_items || []" :key="item.id" class="sd-stimulus-row">
              <div class="sd-stimulus-stmt" style="display:flex;gap:8px;align-items:flex-start">
                <strong>{{ sIdx + 1 }}.</strong>
                <div class="sd-rich-stmt q-rich-content" v-html="sanitizeRichHtml(item.statement)" />
              </div>
              <div class="sd-tf-pair">
                <button
                  type="button"
                  class="sd-tf-mini is-true"
                  :class="{ 'is-selected': answers[currentQuestion.item_id]?.stimulus?.[item.id] === 'Benar' }"
                  @click="chooseStimulusTf(currentQuestion.item_id, item.id, 'Benar')"
                >
                  Benar
                </button>
                <button
                  type="button"
                  class="sd-tf-mini is-false"
                  :class="{ 'is-selected': answers[currentQuestion.item_id]?.stimulus?.[item.id] === 'Salah' }"
                  @click="chooseStimulusTf(currentQuestion.item_id, item.id, 'Salah')"
                >
                  Salah
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- 3. BENAR / SALAH TANPA STIMULUS -->
        <div v-else-if="currentQuestion.question_type === 'benar_salah'" class="sd-tf-cards">
          <button
            type="button"
            class="sd-tf-card is-true"
            :class="{ 'is-selected': answers[currentQuestion.item_id]?.tf === 'Benar' }"
            @click="chooseTf(currentQuestion.item_id, 'Benar')"
          >
            <span class="sd-tf-icon" aria-hidden="true">✓</span>
            <div><strong>Benar</strong><small>Pernyataan sesuai</small></div>
          </button>
          <button
            type="button"
            class="sd-tf-card is-false"
            :class="{ 'is-selected': answers[currentQuestion.item_id]?.tf === 'Salah' }"
            @click="chooseTf(currentQuestion.item_id, 'Salah')"
          >
            <span class="sd-tf-icon" aria-hidden="true">✕</span>
            <div><strong>Salah</strong><small>Pernyataan tidak sesuai</small></div>
          </button>
        </div>

        <!-- 4. JAWABAN SINGKAT -->
        <div v-else-if="currentQuestion.question_type === 'jawaban_singkat'" class="sd-short-wrap">
          <div class="sd-short-box">
            <input
              :value="answers[currentQuestion.item_id]?.text || ''"
              class="sd-short-input"
              :placeholder="currentQuestion.placeholder || 'Ketik jawaban singkatmu...'"
              @input="updateShortAnswer(currentQuestion.item_id, ($event.target as HTMLInputElement).value)"
            />
            <span v-if="currentQuestion.unit_suffix" class="sd-short-unit">{{ currentQuestion.unit_suffix }}</span>
          </div>
          <small class="sd-hint">Cukup tulis angka atau kata singkatnya dengan jelas.</small>
        </div>

        <!-- 5. URAIAN / ESAI -->
        <div v-else-if="currentQuestion.question_type === 'uraian'" class="sd-essay-wrap">
          <textarea
            :value="answers[currentQuestion.item_id]?.essay || ''"
            class="sd-essay-input"
            rows="4"
            :placeholder="currentQuestion.placeholder || 'Tuliskan jawaban lengkapmu dengan kalimat sendiri...'"
            @input="updateEssayAnswer(currentQuestion.item_id, ($event.target as HTMLTextAreaElement).value)"
          />
          <div class="sd-essay-meta">
            <span>{{ (answers[currentQuestion.item_id]?.essay || '').trim().length }} huruf ditulis</span>
            <span>Diperiksa langsung oleh Ibu/Bapak Guru</span>
          </div>
        </div>
      </section>
    </main>

    <footer v-if="currentQuestion" class="sd-bottom-dock">
      <div class="sd-dock-grid" :class="{ 'is-first': currentIdx === 0 || isPerQuestionMode }">
        <div class="sd-dock-left">
          <button
            v-if="currentIdx > 0 && !isPerQuestionMode"
            type="button"
            class="sd-btn-back"
            @click="currentIdx--"
          >
            ← Kembali
          </button>
        </div>

        <button
          v-if="!isPerQuestionMode"
          type="button"
          class="sd-map-trigger"
          @click="showQuestionMap = true"
        >
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
            <rect x="3" y="3" width="7" height="7" rx="1.5" />
            <rect x="14" y="3" width="7" height="7" rx="1.5" />
            <rect x="3" y="14" width="7" height="7" rx="1.5" />
            <rect x="14" y="14" width="7" height="7" rx="1.5" />
          </svg>
          <span>Peta Soal<template v-if="answeredCount > 0"> · {{ answeredCount }} terjawab</template></span>
          <span v-if="checkCount > 0" class="sd-map-flag">{{ checkCount }} ditandai</span>
        </button>
        <div v-else class="sd-locked-step-info">
          Langkah {{ currentIdx + 1 }} / {{ questions.length }}
        </div>

        <div class="sd-dock-right">
          <button
            v-if="currentIdx < questions.length - 1"
            type="button"
            class="sd-cta-primary is-next"
            :disabled="busyNav"
            @click="isPerQuestionMode ? advanceOrFinishPerQuestion(false) : currentIdx++"
          >
            {{ busyNav ? 'Memproses...' : 'Lanjut →' }}
          </button>
          <button
            v-else
            type="button"
            class="sd-cta-primary is-submit"
            :disabled="busyNav"
            @click="isPerQuestionMode ? advanceOrFinishPerQuestion(false) : (showFinishModal = true)"
          >
            {{ busyNav ? 'Mengirim...' : 'Kirim Jawaban ✓' }}
          </button>
        </div>
      </div>
    </footer>

    <!-- Modal Peta Nomor Soal (mode per_exam) -->
    <div v-if="showQuestionMap" class="sd-modal-bg" @click.self="showQuestionMap = false">
      <div class="sd-modal sd-map-modal">
        <div class="sd-map-head">
          <div>
            <h3 style="margin:0;font-size:18px">Peta Nomor Soal</h3>
            <small class="sd-hint">{{ answeredCount }} terjawab · {{ questions.length - answeredCount }} belum dijawab</small>
          </div>
          <button type="button" class="sd-map-close" aria-label="Tutup peta soal" @click="showQuestionMap = false">✕</button>
        </div>

        <div class="sd-map-legend">
          <span class="sd-legend-item"><i class="dot is-cur" /> Dibuka</span>
          <span class="sd-legend-item"><i class="dot is-ok" /> Terjawab</span>
          <span class="sd-legend-item"><i class="dot is-pin" /> Cek lagi</span>
        </div>

        <div class="sd-map-grid">
          <button
            v-for="(q, idx) in questions"
            :key="q.item_id"
            type="button"
            class="sd-map-cell"
            :class="{
              'is-check': Boolean(checkLater[q.item_id]),
              'is-answered': !checkLater[q.item_id] && isQuestionAnswered(q),
              'is-current': idx === currentIdx,
            }"
            @click="goToQuestion(idx)"
          >
            <span>{{ idx + 1 }}</span>
            <small v-if="!checkLater[q.item_id] && formatMapPreview(q)" class="sd-cell-opt">{{ formatMapPreview(q) }}</small>
          </button>
        </div>
      </div>
    </div>

    <div v-if="showFinishModal" class="sd-modal-bg">
      <div class="sd-modal">
        <h3 style="margin:0;font-size:20px">Sudah Selesai Mengerjakan?</h3>
        <p class="sd-sub">
          Kamu sudah menjawab <strong>{{ answeredCount }}</strong> dari <strong>{{ questions.length }}</strong> soal.
          <span v-if="checkCount > 0 && !isPerQuestionMode">Masih ada <strong>{{ checkCount }}</strong> soal yang ditandai cek lagi.</span>
        </p>
        <div style="display:flex;justify-content:flex-end;gap:10px;flex-wrap:wrap">
          <button type="button" class="btn-big-secondary" @click="showFinishModal = false">Periksa Dulu</button>
          <button type="button" class="btn-big-primary" :disabled="busyNav" @click="finishExam">Ya, Kirim Jawaban</button>
        </div>
      </div>
    </div>
  </div>

  <!-- 3. LAYAR HASIL + PAPAN PERINGKAT (LEADERBOARD) -->
  <div v-else-if="phase === 'result' && activeExam && resultAttempt" class="sd-wrap">
    <section class="sd-login-card">
      <div class="sd-result-hero">
        <span class="sd-pill" data-tone="mint" style="margin:0 auto">UJIAN SELESAI!</span>
        <h2 style="margin:12px 0 4px;font-size:24px">Hebat, {{ resultAttempt.participant_name }}!</h2>
        <p class="sd-sub">{{ activeExam.title }}</p>
        <div style="margin-top:10px;font-size:13px;font-weight:700;color:var(--ink-secondary)">
          {{ resultAttempt.essay_pending_count > 0 ? 'Skor Sementara (Menunggu Koreksi Uraian)' : 'Skor yang Diperoleh' }}
        </div>
        <strong class="sd-big-score mono">{{ Math.round(Number(resultAttempt.score ?? 0)) }}</strong>
        <p class="sd-sub">
          Benar: <strong>{{ resultAttempt.correct_count }}</strong> soal
          <template v-if="resultAttempt.essay_pending_count > 0">
            · <strong>{{ resultAttempt.essay_pending_count }}</strong> soal uraian menunggu guru
          </template>
          · Durasi: <strong>{{ formatDuration(resultAttempt.duration_seconds || 0) }}</strong>
        </p>
      </div>

      <!-- Status Relasi NISN vs Nilai Umum -->
      <div class="sd-storage-box" :data-mode="resultAttempt.storage_mode">
        <span class="sd-pill" :data-tone="resultAttempt.storage_mode === 'relasi_nisn' ? 'mint' : 'peach'">
          {{ resultAttempt.storage_mode === 'relasi_nisn' ? `Terrelasi ke NISN: ${resultAttempt.submitted_nisn}` : 'Disimpan ke Nilai Umum' }}
        </span>
        <small class="sd-hint" style="margin-top:4px">
          <template v-if="resultAttempt.storage_mode === 'relasi_nisn'">
            Nilai otomatis tercatat pada siswa pemilik NISN <strong class="mono">{{ resultAttempt.submitted_nisn }}</strong>
            sebagai nilai <strong style="text-transform:uppercase">{{ activeExam.assessment_type }}</strong>.
          </template>
          <template v-else>
            Disimpan dalam daftar Nilai Umum atas nama <strong>{{ resultAttempt.participant_name }}</strong>.
          </template>
        </small>
      </div>

      <!-- PAPAN PERINGKAT / LEADERBOARD -->
      <div v-if="resultLeaderboard" class="sd-leaderboard-card">
        <div class="sd-lb-head">
          <div>
            <strong>Papan Peringkat</strong>
            <div class="sd-hint">{{ resultLeaderboard.total_participants }} peserta telah menyelesaikan ujian</div>
          </div>
          <span v-if="resultLeaderboard.self" class="sd-pill" data-tone="blue">
            Peringkatmu: #{{ resultLeaderboard.self.rank }}
          </span>
        </div>

        <div class="sd-lb-list">
          <div
            v-for="row in resultLeaderboard.top"
            :key="row.attempt_code"
            class="sd-lb-row"
            :class="{ 'is-self': row.is_self }"
          >
            <div class="sd-lb-left">
              <span class="sd-lb-rank" :class="`rank-${row.rank}`">#{{ row.rank }}</span>
              <div>
                <strong>{{ row.participant_name }}</strong>
                <div class="sd-hint">{{ formatDuration(row.duration_seconds) }} · {{ row.storage_mode === 'relasi_nisn' ? 'NISN' : 'Umum' }}</div>
              </div>
            </div>
            <strong class="sd-lb-score mono">{{ Math.round(row.score) }}</strong>
          </div>
        </div>
      </div>

      <div style="display:flex;justify-content:center;gap:12px;flex-wrap:wrap">
        <button type="button" class="btn-big-secondary" @click="showAnswers = !showAnswers">
          {{ showAnswers ? 'Tutup Pembahasan' : 'Lihat Pembahasan' }}
        </button>
        <button type="button" class="btn-big-primary" @click="backToStart">Masukkan Token Lain</button>
      </div>

      <div v-if="showAnswers" style="display:grid;gap:10px">
        <div
          v-for="item in reviewItems"
          :key="item.attempt_answer_id"
          style="background:#fff;border:2px solid var(--border-soft);border-radius:16px;padding:14px 16px;display:grid;gap:6px"
        >
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap">
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
              <strong>Soal #{{ item.display_order }}</strong>
              <span class="sd-type-chip">{{ questionTypeLabels[item.question_type as SdQuestionType] || item.question_type }}</span>
            </div>
            <span
              class="sd-pill"
              :data-tone="item.question_type === 'uraian' && item.teacher_score === null ? 'lavender' : item.is_correct ? 'mint' : 'pink'"
            >
              {{
                item.question_type === 'uraian'
                  ? item.teacher_score !== null
                    ? `Nilai Guru: ${item.teacher_score}/${item.max_points}`
                    : 'Menunggu Guru'
                  : item.is_correct
                    ? 'Benar!'
                    : `Poin ${item.earned_points}/${item.max_points}`
              }}
            </span>
          </div>
          <div class="sd-review-question q-rich-content" style="font-size:14.5px;font-weight:600" v-html="sanitizeRichHtml(item.question_text)" />
          <div v-if="item.friendly_tip" class="sd-review-tip q-rich-content" style="color:var(--ink-secondary);font-size:13.5px" v-html="sanitizeRichHtml(item.friendly_tip)" />
        </div>
      </div>
    </section>
  </div>
</template>
