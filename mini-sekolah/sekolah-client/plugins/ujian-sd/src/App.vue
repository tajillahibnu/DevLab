<script setup lang="ts">
import { computed, onUnmounted, reactive, ref } from 'vue';
import loginHeroImg from './assets/sd-login-hero.jpg';
import {
  DUMMY_SD_EXAMS,
  type SdExamPackage,
  type SdOptionKey,
  type SdQuestion,
  type SdQuestionType,
  type SdTfValue,
} from './data/dummySdExams';

type Phase = 'login' | 'exam' | 'result';

interface SdAnswerEntry {
  choice?: SdOptionKey;
  tf?: SdTfValue;
  stimulus?: Record<string, SdTfValue>;
  text?: string;
  essay?: string;
}

interface SdAttemptSummary {
  studentName: string;
  nisn: string | null;
  storageMode: 'relasi_nisn' | 'nilai_umum';
  token: string;
  subject: string;
  gradeLabel: string;
  score: number;
  correct: number;
  total: number;
  savedAt: string;
}

const phase = ref<Phase>('login');

const form = reactive({
  studentName: 'Budi',
  nisn: '',
  token: 'MTKSD',
});

const loginError = ref('');
const activeExam = ref<SdExamPackage | null>(null);
const answers = ref<Record<number, SdAnswerEntry>>({});
const checkLater = ref<Record<number, boolean>>({});
const currentIdx = ref(0);
const remainingSeconds = ref(0);
const questionRemaining = ref<Record<number, number>>({});
const showQuestionMap = ref(false);
const showFinishModal = ref(false);
const showAnswers = ref(false);
const lastAttempt = ref<SdAttemptSummary | null>(null);

let timer: number | undefined;

const brandLetters = [
  { ch: 'U', color: '#F06A6A' },
  { ch: 'j', color: '#F59E0B' },
  { ch: 'i', color: '#5DA9E9' },
  { ch: 'a', color: '#38B889' },
  { ch: 'n', color: '#9D7CE8' },
  { ch: 'S', color: '#EE73A8' },
  { ch: 'D', color: '#EB9B3E' },
];

const normalizedToken = computed(() => form.token.trim().toUpperCase());
const normalizedNisn = computed(() => form.nisn.trim());
const matchedExam = computed(
  () => DUMMY_SD_EXAMS.find((e) => e.token === normalizedToken.value) || null,
);
const isLinkedNisn = computed(() => normalizedNisn.value.length > 0);

const questions = computed(() => activeExam.value?.questions || []);
const currentQuestion = computed(() => questions.value[currentIdx.value] || null);
const answeredCount = computed(() =>
  questions.value.filter((q) => isQuestionAnswered(q)).length,
);
const checkCount = computed(() => Object.values(checkLater.value).filter(Boolean).length);
const progressPct = computed(() =>
  questions.value.length ? Math.round((answeredCount.value / questions.value.length) * 100) : 0,
);

const questionTypeLabels: Record<SdQuestionType, string> = {
  pilihan_ganda: 'Pilihan Ganda',
  benar_salah_stimulus: 'Cerita · Benar / Salah',
  benar_salah: 'Benar / Salah',
  jawaban_singkat: 'Jawaban Singkat',
  uraian: 'Uraian Esai',
};

function isQuestionAnswered(q: SdQuestion): boolean {
  const entry = answers.value[q.id];
  if (!entry) return false;
  switch (q.type) {
    case 'pilihan_ganda':
      return Boolean(entry.choice);
    case 'benar_salah':
      return Boolean(entry.tf);
    case 'benar_salah_stimulus':
      return Boolean(
        q.stimulusItems?.length && q.stimulusItems.every((item) => Boolean(entry.stimulus?.[item.id])),
      );
    case 'jawaban_singkat':
      return Boolean(entry.text?.trim());
    case 'uraian':
      return Boolean(entry.essay?.trim());
  }
}

function normalizeShortText(val: string | undefined): string {
  return (val || '').trim().toLowerCase().replace(/\s+/g, ' ');
}

function evaluateQuestion(q: SdQuestion): {
  status: 'correct' | 'partial' | 'wrong' | 'manual' | 'empty';
  earned: number;
  max: number;
  badgeText: string;
  tone: 'mint' | 'yellow' | 'pink' | 'blue' | 'lavender';
} {
  const entry = answers.value[q.id];
  if (q.type === 'uraian') {
    const filled = Boolean(entry?.essay?.trim());
    return {
      status: filled ? 'manual' : 'empty',
      earned: 0,
      max: 0,
      badgeText: filled ? 'Diperiksa Guru' : 'Belum Diisi',
      tone: filled ? 'lavender' : 'pink',
    };
  }

  if (q.type === 'pilihan_ganda') {
    const ok = entry?.choice === q.correctOption;
    return {
      status: ok ? 'correct' : 'wrong',
      earned: ok ? 1 : 0,
      max: 1,
      badgeText: ok ? 'Benar!' : `Kunci: ${q.correctOption}`,
      tone: ok ? 'mint' : 'pink',
    };
  }

  if (q.type === 'benar_salah') {
    const ok = entry?.tf === q.correctTf;
    return {
      status: ok ? 'correct' : 'wrong',
      earned: ok ? 1 : 0,
      max: 1,
      badgeText: ok ? 'Benar!' : `Kunci: ${q.correctTf}`,
      tone: ok ? 'mint' : 'pink',
    };
  }

  if (q.type === 'jawaban_singkat') {
    const ans = normalizeShortText(entry?.text);
    const accepted = (q.acceptedAnswers || []).map((a) => normalizeShortText(a));
    const ok = Boolean(ans) && accepted.includes(ans);
    return {
      status: ok ? 'correct' : 'wrong',
      earned: ok ? 1 : 0,
      max: 1,
      badgeText: ok ? 'Benar!' : `Kunci: ${q.acceptedAnswers?.[0] || '-'}`,
      tone: ok ? 'mint' : 'pink',
    };
  }

  // benar_salah_stimulus: skor proporsional jumlah pernyataan benar
  const items = q.stimulusItems || [];
  const totalItems = items.length || 1;
  const matched = items.filter((it) => entry?.stimulus?.[it.id] === it.correct).length;
  if (matched === totalItems) {
    return {
      status: 'correct',
      earned: 1,
      max: 1,
      badgeText: `${matched}/${totalItems} Benar`,
      tone: 'mint',
    };
  }
  return {
    status: matched > 0 ? 'partial' : 'wrong',
    earned: matched / totalItems,
    max: 1,
    badgeText: `${matched}/${totalItems} Benar`,
    tone: matched > 0 ? 'yellow' : 'pink',
  };
}

function formatMapPreview(q: SdQuestion): string {
  const entry = answers.value[q.id];
  if (!entry) return '';
  if (q.type === 'pilihan_ganda') return entry.choice || '';
  if (q.type === 'benar_salah') return entry.tf === 'Benar' ? 'B' : entry.tf === 'Salah' ? 'S' : '';
  if (q.type === 'benar_salah_stimulus') {
    const done = Object.keys(entry.stimulus || {}).length;
    const tot = q.stimulusItems?.length || 0;
    return done ? `${done}/${tot}` : '';
  }
  if (q.type === 'jawaban_singkat') return entry.text?.trim() ? 'Aa' : '';
  if (q.type === 'uraian') return entry.essay?.trim() ? 'Esai' : '';
  return '';
}

const hasExamTimer = computed(
  () => activeExam.value?.timingMode === 'per_exam' || activeExam.value?.timingMode === 'both',
);
const hasQuestionTimer = computed(
  () =>
    (activeExam.value?.timingMode === 'per_question' || activeExam.value?.timingMode === 'both') &&
    Boolean(activeExam.value?.questionSeconds),
);
const currentQuestionSeconds = computed(() =>
  currentQuestion.value ? (questionRemaining.value[currentQuestion.value.id] ?? 0) : 0,
);
const isQuestionExpired = computed(
  () => hasQuestionTimer.value && currentQuestionSeconds.value <= 0,
);
const questionTimerPct = computed(() => {
  const max = activeExam.value?.questionSeconds || 1;
  return Math.max(0, Math.min(100, Math.round((currentQuestionSeconds.value / max) * 100)));
});

const calmTimerText = computed(() => {
  const s = Math.max(0, remainingSeconds.value);
  if (s > 180) {
    return `${Math.ceil(s / 60)} menit`;
  }
  const m = Math.floor(s / 60);
  const rem = s % 60;
  return `${String(m).padStart(2, '0')}:${String(rem).padStart(2, '0')}`;
});

function formatTimingBadge(exam: SdExamPackage) {
  if (exam.timingMode === 'per_question') return `${exam.questionSeconds} dtk/soal`;
  if (exam.timingMode === 'both') return `${exam.durationMinutes} mnt + ${exam.questionSeconds} dtk/soal`;
  return `${exam.durationMinutes} menit`;
}

const resultStats = computed(() => {
  if (!activeExam.value) return null;
  let earned = 0;
  let maxAuto = 0;
  let fullCorrect = 0;
  let essayTotal = 0;
  let essayAnswered = 0;

  for (const q of activeExam.value.questions) {
    const ev = evaluateQuestion(q);
    if (q.type === 'uraian') {
      essayTotal++;
      if (ev.status === 'manual') essayAnswered++;
    } else {
      earned += ev.earned;
      maxAuto += ev.max;
      if (ev.status === 'correct') fullCorrect++;
    }
  }

  const score = maxAuto > 0 ? Math.round((earned / maxAuto) * 100) : 0;
  return {
    correct: fullCorrect,
    totalAuto: maxAuto,
    total: activeExam.value.questions.length,
    essayTotal,
    essayAnswered,
    score,
  };
});

function useDummyToken(token: string) {
  form.token = token;
  loginError.value = '';
}

function startExamFlow() {
  loginError.value = '';
  if (!form.studentName.trim()) {
    loginError.value = 'Yuk tulis nama kamu dulu ya!';
    return;
  }

  const token = normalizedToken.value;
  if (!token) {
    loginError.value = 'Yuk masukkan token ujian dari Ibu/Bapak Guru dulu!';
    return;
  }

  const exam = DUMMY_SD_EXAMS.find((e) => e.token === token);
  if (!exam) {
    loginError.value = `Token "${token}" tidak ditemukan. Cek lagi huruf token dari Ibu/Bapak Guru ya!`;
    return;
  }

  activeExam.value = exam;
  answers.value = {};
  checkLater.value = {};
  currentIdx.value = 0;
  showQuestionMap.value = false;
  showFinishModal.value = false;
  showAnswers.value = false;
  lastAttempt.value = null;
  remainingSeconds.value = exam.durationMinutes * 60;

  const perQ: Record<number, number> = {};
  if (exam.questionSeconds) {
    for (const q of exam.questions) {
      perQ[q.id] = exam.questionSeconds;
    }
  }
  questionRemaining.value = perQ;
  phase.value = 'exam';

  if (timer) window.clearInterval(timer);
  timer = window.setInterval(() => {
    if (hasExamTimer.value) {
      if (remainingSeconds.value > 0) {
        remainingSeconds.value--;
      } else {
        finishExam();
        return;
      }
    }

    if (hasQuestionTimer.value && currentQuestion.value) {
      const qId = currentQuestion.value.id;
      const cur = questionRemaining.value[qId] ?? 0;
      if (cur > 0) {
        questionRemaining.value = { ...questionRemaining.value, [qId]: cur - 1 };
        if (cur - 1 === 0) {
          if (currentIdx.value < questions.value.length - 1) {
            currentIdx.value++;
          } else if (!hasExamTimer.value) {
            finishExam();
          }
        }
      }
    }
  }, 1000);
}

function chooseAnswer(qId: number, opt: SdOptionKey) {
  if (hasQuestionTimer.value && (questionRemaining.value[qId] ?? 0) <= 0) return;
  answers.value = { ...answers.value, [qId]: { ...answers.value[qId], choice: opt } };
}

function chooseTf(qId: number, val: SdTfValue) {
  if (hasQuestionTimer.value && (questionRemaining.value[qId] ?? 0) <= 0) return;
  answers.value = { ...answers.value, [qId]: { ...answers.value[qId], tf: val } };
}

function chooseStimulusTf(qId: number, itemId: string, val: SdTfValue) {
  if (hasQuestionTimer.value && (questionRemaining.value[qId] ?? 0) <= 0) return;
  const prev = answers.value[qId]?.stimulus || {};
  answers.value = {
    ...answers.value,
    [qId]: {
      ...answers.value[qId],
      stimulus: { ...prev, [itemId]: val },
    },
  };
}

function updateShortAnswer(qId: number, text: string) {
  if (hasQuestionTimer.value && (questionRemaining.value[qId] ?? 0) <= 0) return;
  answers.value = { ...answers.value, [qId]: { ...answers.value[qId], text } };
}

function updateEssayAnswer(qId: number, essay: string) {
  if (hasQuestionTimer.value && (questionRemaining.value[qId] ?? 0) <= 0) return;
  answers.value = { ...answers.value, [qId]: { ...answers.value[qId], essay } };
}

function goToQuestion(idx: number) {
  currentIdx.value = idx;
  showQuestionMap.value = false;
}

function toggleCheckLater(qId: number) {
  checkLater.value = { ...checkLater.value, [qId]: !checkLater.value[qId] };
}

function finishExam() {
  if (timer) window.clearInterval(timer);
  showFinishModal.value = false;

  if (activeExam.value && resultStats.value) {
    lastAttempt.value = {
      studentName: form.studentName.trim(),
      nisn: normalizedNisn.value || null,
      storageMode: normalizedNisn.value ? 'relasi_nisn' : 'nilai_umum',
      token: activeExam.value.token,
      subject: activeExam.value.subject,
      gradeLabel: activeExam.value.gradeLabel,
      score: resultStats.value.score,
      correct: resultStats.value.correct,
      total: resultStats.value.total,
      savedAt: new Date().toLocaleTimeString('id-ID', {
        hour: '2-digit',
        minute: '2-digit',
      }),
    };
  }

  phase.value = 'result';
}

function backToStart() {
  if (timer) window.clearInterval(timer);
  phase.value = 'login';
  activeExam.value = null;
  answers.value = {};
  checkLater.value = {};
  showFinishModal.value = false;
  showAnswers.value = false;
  lastAttempt.value = null;
}

onUnmounted(() => {
  if (timer) window.clearInterval(timer);
});
</script>

<template>
  <!-- 1. LOGIN ANAK SD/MI (GAYA REFERENSI STORYBOOK + ILUSTRASI) -->
  <div v-if="phase === 'login'" class="kids-backdrop">
    <div class="kids-phone-card">
      <!-- Dekorasi awan tipis di bagian atas seperti referensi -->
      <svg class="kids-clouds" viewBox="0 0 400 72" fill="none" aria-hidden="true">
        <path
          d="M28 46c-8 0-14-5-14-12s6-12 14-12c2-7 9-12 17-12 9 0 16 6 17 13 6 1 11 5 11 11 0 7-6 12-14 12H28Z"
          fill="#FFFFFF"
          opacity="0.7"
        />
        <path
          d="M322 38c-6 0-11-4-11-9s5-9 11-9c1-5 7-9 13-9 7 0 13 4 14 10 5 1 8 4 8 8 0 5-5 9-11 9h-24Z"
          fill="#FFFFFF"
          opacity="0.75"
        />
      </svg>

      <div class="kids-card-body">
        <div class="kids-brand-wrap">
          <h1 class="kids-logo" aria-label="UjianSD">
            <span
              v-for="(item, idx) in brandLetters"
              :key="idx"
              class="kids-logo-char"
              :style="{ color: item.color }"
            >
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
            <div v-if="matchedExam" class="kids-token-pill">
              {{ matchedExam.subject }} · {{ matchedExam.questions.length }} soal · {{ formatTimingBadge(matchedExam) }}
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

          <button type="submit" class="kids-go-btn">GO</button>
        </form>

        <div class="kids-sub-links">
          <div class="kids-token-row">
            <span>Token contoh:</span>
            <button
              v-for="ex in DUMMY_SD_EXAMS"
              :key="ex.code"
              type="button"
              class="kids-chip-link mono"
              :class="{ 'is-active': normalizedToken === ex.token }"
              @click="useDummyToken(ex.token)"
            >
              {{ ex.token }}
            </button>
          </div>
          <a class="kids-portal-link" href="http://localhost:5173" target="_blank" rel="noopener">
            Masuk Portal Guru? <span>Buka Admin</span>
          </a>
        </div>
      </div>

      <div class="kids-hero-art">
        <img
          :src="loginHeroImg"
          alt="Ilustrasi dua siswa SD naik dinosaurus hijau ceria"
          class="kids-hero-img"
        />
      </div>
    </div>
  </div>

  <!-- 2. WORKSPACE SOAL ZERO-SCROLL (KONSISTEN DI HP, TABLET, LAPTOP & DESKTOP) -->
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
              <span class="sd-grade-chip">{{ activeExam.gradeLabel }}</span>
            </div>
            <div class="sd-topbar-sub">
              <span>{{ form.studentName }}</span>
              <span aria-hidden="true">·</span>
              <span>{{ activeExam.subject }}</span>
              <template v-if="isLinkedNisn">
                <span aria-hidden="true">·</span>
                <span class="mono">NISN {{ normalizedNisn }}</span>
              </template>
            </div>
          </div>
        </div>

        <div class="sd-topbar-metrics">
          <div class="sd-metric-pill is-score" title="Skor yang diperoleh sementara">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
              <path d="M12 2l2.9 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l7.1-1.01L12 2z" />
            </svg>
            <span class="sd-metric-label">Skor</span>
            <strong class="sd-metric-val mono">{{ resultStats?.score ?? 0 }}</strong>
          </div>

          <div
            v-if="hasExamTimer"
            class="sd-metric-pill is-timer"
            :class="{ 'is-urgent': remainingSeconds <= 180 }"
            title="Sisa waktu keseluruhan ujian"
          >
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
              <circle cx="12" cy="12" r="9" />
              <path d="M12 7v5l3 2" stroke-linecap="round" />
            </svg>
            <span class="sd-metric-label">Ujian</span>
            <strong class="sd-metric-val">{{ calmTimerText }}</strong>
          </div>

          <div
            v-else-if="hasQuestionTimer"
            class="sd-metric-pill is-timer"
            :class="{ 'is-urgent': currentQuestionSeconds <= 10 }"
            title="Sisa waktu soal ini"
          >
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
              <circle cx="12" cy="12" r="9" />
              <path d="M12 7v5l3 2" stroke-linecap="round" />
            </svg>
            <span class="sd-metric-label">Soal ini</span>
            <strong class="sd-metric-val mono">{{ currentQuestionSeconds }} dtk</strong>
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
            <span class="sd-type-chip">{{ questionTypeLabels[currentQuestion.type] }}</span>
          </div>

          <button
            type="button"
            class="sd-pin-btn"
            :class="{ 'is-pinned': Boolean(checkLater[currentQuestion.id]) }"
            @click="toggleCheckLater(currentQuestion.id)"
          >
            <svg width="14" height="14" viewBox="0 0 24 24" :fill="checkLater[currentQuestion.id] ? 'currentColor' : 'none'" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
              <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z" />
            </svg>
            {{ checkLater[currentQuestion.id] ? 'Ditandai cek lagi' : 'Ingatkan cek lagi' }}
          </button>
        </div>

        <!-- Bar waktu khusus per soal (hanya tampil jika mode waktu per soal aktif) -->
        <div
          v-if="hasQuestionTimer"
          class="sd-qtimer-strip"
          :class="{ 'is-urgent': currentQuestionSeconds <= 10, 'is-expired': isQuestionExpired }"
        >
          <div class="sd-qtimer-label">
            <span>{{ isQuestionExpired ? 'Waktu soal ini sudah habis' : `Waktu soal ini: ${currentQuestionSeconds} detik` }}</span>
          </div>
          <div class="sd-qtimer-track">
            <div class="sd-qtimer-fill" :style="{ width: `${questionTimerPct}%` }" />
          </div>
        </div>

        <div class="sd-prompt-row" :class="{ 'has-illustration': Boolean(currentQuestion.illustration) }">
          <!-- Ilustrasi Ramah Anak SD/MI -->
          <div v-if="currentQuestion.illustration === 'apples'" class="sd-illustration">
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

          <div v-else-if="currentQuestion.illustration === 'clock'" class="sd-illustration">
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

          <div v-else-if="currentQuestion.illustration === 'shapes'" class="sd-illustration">
            <svg viewBox="0 0 180 130" aria-label="Persegi sisi 5 cm">
              <rect x="45" y="20" width="85" height="85" rx="6" fill="#FBF8CC" stroke="#18384F" stroke-width="3" />
              <text x="87" y="14" text-anchor="middle" font-size="13" font-weight="700" fill="#18384F">5 cm</text>
              <text x="148" y="67" font-size="13" font-weight="700" fill="#18384F">5 cm</text>
            </svg>
          </div>

          <div v-else-if="currentQuestion.illustration === 'coins'" class="sd-illustration">
            <svg viewBox="0 0 240 90" aria-label="Uang Rp5.000 dikurangi Rp3.000">
              <rect x="12" y="18" width="96" height="54" rx="10" fill="#C4F4E4" stroke="#14533C" stroke-width="2" />
              <text x="60" y="50" text-anchor="middle" font-size="14" font-weight="800" fill="#14533C">Rp5.000</text>
              <text x="122" y="52" text-anchor="middle" font-size="22" font-weight="800" fill="#18384F">-</text>
              <rect x="136" y="18" width="92" height="54" rx="10" fill="#FEE1C5" stroke="#6E3B12" stroke-width="2" />
              <text x="182" y="50" text-anchor="middle" font-size="14" font-weight="800" fill="#6E3B12">Rp3.000</text>
            </svg>
          </div>

          <div v-else-if="currentQuestion.illustration === 'plant'" class="sd-illustration">
            <svg viewBox="0 0 180 140" aria-label="Bagian tumbuhan">
              <rect x="20" y="96" width="140" height="32" rx="8" fill="#FEE1C5" />
              <line x1="90" y1="35" x2="90" y2="96" stroke="#14533C" stroke-width="5" stroke-linecap="round" />
              <ellipse cx="68" cy="62" rx="18" ry="9" fill="#2EB88A" />
              <ellipse cx="112" cy="54" rx="18" ry="9" fill="#2EB88A" />
              <circle cx="90" cy="26" r="14" fill="#FFD0E1" stroke="#7A1D3D" stroke-width="2" />
              <path d="M90 96 L74 118 M90 96 L90 122 M90 96 L106 118" stroke="#6E3B12" stroke-width="3" stroke-linecap="round" />
            </svg>
          </div>

          <p class="sd-question-text">{{ currentQuestion.questionText }}</p>
        </div>

        <!-- TIPE 1: PILIHAN GANDA -->
        <div v-if="currentQuestion.type === 'pilihan_ganda' && currentQuestion.options" class="sd-options">
          <button
            v-for="opt in (['A', 'B', 'C', 'D'] as SdOptionKey[])"
            :key="opt"
            type="button"
            class="sd-option-btn"
            :class="{ 'is-selected': answers[currentQuestion.id]?.choice === opt }"
            :disabled="isQuestionExpired"
            @click="chooseAnswer(currentQuestion.id, opt)"
          >
            <span class="sd-option-badge">{{ opt }}</span>
            <span>{{ currentQuestion.options[opt] }}</span>
          </button>
        </div>

        <!-- TIPE 2: BENAR & SALAH DENGAN STIMULUS CERITA -->
        <div v-else-if="currentQuestion.type === 'benar_salah_stimulus'" class="sd-stimulus-layout">
          <article class="sd-story-box">
            <span class="sd-story-tag">Cerita Bacaan</span>
            <h3 v-if="currentQuestion.stimulusTitle" class="sd-story-title">{{ currentQuestion.stimulusTitle }}</h3>
            <p class="sd-story-text">{{ currentQuestion.stimulusStory }}</p>
          </article>

          <div class="sd-stimulus-list">
            <div
              v-for="(item, sIdx) in currentQuestion.stimulusItems || []"
              :key="item.id"
              class="sd-stimulus-row"
            >
              <p class="sd-stimulus-stmt">
                <strong>{{ sIdx + 1 }}.</strong> {{ item.statement }}
              </p>
              <div class="sd-tf-pair">
                <button
                  type="button"
                  class="sd-tf-mini is-true"
                  :class="{ 'is-selected': answers[currentQuestion.id]?.stimulus?.[item.id] === 'Benar' }"
                  :disabled="isQuestionExpired"
                  @click="chooseStimulusTf(currentQuestion.id, item.id, 'Benar')"
                >
                  Benar
                </button>
                <button
                  type="button"
                  class="sd-tf-mini is-false"
                  :class="{ 'is-selected': answers[currentQuestion.id]?.stimulus?.[item.id] === 'Salah' }"
                  :disabled="isQuestionExpired"
                  @click="chooseStimulusTf(currentQuestion.id, item.id, 'Salah')"
                >
                  Salah
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- TIPE 3: BENAR / SALAH TANPA STIMULUS -->
        <div v-else-if="currentQuestion.type === 'benar_salah'" class="sd-tf-cards">
          <button
            type="button"
            class="sd-tf-card is-true"
            :class="{ 'is-selected': answers[currentQuestion.id]?.tf === 'Benar' }"
            :disabled="isQuestionExpired"
            @click="chooseTf(currentQuestion.id, 'Benar')"
          >
            <span class="sd-tf-icon" aria-hidden="true">✓</span>
            <div>
              <strong>Benar</strong>
              <small>Pernyataan sesuai</small>
            </div>
          </button>

          <button
            type="button"
            class="sd-tf-card is-false"
            :class="{ 'is-selected': answers[currentQuestion.id]?.tf === 'Salah' }"
            :disabled="isQuestionExpired"
            @click="chooseTf(currentQuestion.id, 'Salah')"
          >
            <span class="sd-tf-icon" aria-hidden="true">✕</span>
            <div>
              <strong>Salah</strong>
              <small>Pernyataan tidak sesuai</small>
            </div>
          </button>
        </div>

        <!-- TIPE 4: JAWABAN SINGKAT -->
        <div v-else-if="currentQuestion.type === 'jawaban_singkat'" class="sd-short-wrap">
          <div class="sd-short-box">
            <input
              :value="answers[currentQuestion.id]?.text || ''"
              class="sd-short-input"
              :placeholder="currentQuestion.inputPlaceholder || 'Ketik jawaban singkatmu...'"
              :disabled="isQuestionExpired"
              @input="updateShortAnswer(currentQuestion.id, ($event.target as HTMLInputElement).value)"
            />
            <span v-if="currentQuestion.unitSuffix" class="sd-short-unit">{{ currentQuestion.unitSuffix }}</span>
          </div>
          <small class="sd-hint">Cukup tulis angka atau kata singkatnya dengan jelas.</small>
        </div>

        <!-- TIPE 5: URAIAN / ESAI -->
        <div v-else-if="currentQuestion.type === 'uraian'" class="sd-essay-wrap">
          <textarea
            :value="answers[currentQuestion.id]?.essay || ''"
            class="sd-essay-input"
            rows="4"
            :placeholder="currentQuestion.inputPlaceholder || 'Tuliskan jawaban lengkapmu dengan kalimat sendiri...'"
            :disabled="isQuestionExpired"
            @input="updateEssayAnswer(currentQuestion.id, ($event.target as HTMLTextAreaElement).value)"
          />
          <div class="sd-essay-meta">
            <span>{{ (answers[currentQuestion.id]?.essay || '').trim().length }} huruf ditulis</span>
            <span>Diperiksa langsung oleh Ibu/Bapak Guru</span>
          </div>
        </div>
      </section>
    </main>

    <footer v-if="currentQuestion" class="sd-bottom-dock">
      <div class="sd-dock-grid" :class="{ 'is-first': currentIdx === 0 }">
        <div class="sd-dock-left">
          <button
            v-if="currentIdx > 0"
            type="button"
            class="sd-btn-back"
            @click="currentIdx--"
          >
            ← Kembali
          </button>
        </div>

        <!-- Pemicu Peta Soal yang muat untuk 4 hingga 50+ soal di semua ukuran layar -->
        <button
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

        <div class="sd-dock-right">
          <button
            v-if="currentIdx < questions.length - 1"
            type="button"
            class="sd-cta-primary is-next"
            @click="currentIdx++"
          >
            Lanjut →
          </button>
          <button
            v-else
            type="button"
            class="sd-cta-primary is-submit"
            @click="showFinishModal = true"
          >
            Kirim Jawaban ✓
          </button>
        </div>
      </div>
    </footer>

    <!-- Modal Peta Semua Soal (5-kolom rapi untuk > 10 soal) -->
    <div v-if="showQuestionMap" class="sd-modal-bg" @click.self="showQuestionMap = false">
      <div class="sd-modal sd-map-modal">
        <div class="sd-map-head">
          <div>
            <h3 style="margin:0;font-size:18px">Peta Nomor Soal</h3>
            <small class="sd-hint">
              {{ answeredCount }} terjawab · {{ questions.length - answeredCount }} belum dijawab
            </small>
          </div>
          <button type="button" class="sd-map-close" aria-label="Tutup peta soal" @click="showQuestionMap = false">
            ✕
          </button>
        </div>

        <div class="sd-map-legend">
          <span class="sd-legend-item"><i class="dot is-cur" /> Dibuka</span>
          <span class="sd-legend-item"><i class="dot is-ok" /> Terjawab</span>
          <span class="sd-legend-item"><i class="dot is-pin" /> Cek lagi</span>
        </div>

        <div class="sd-map-grid">
          <button
            v-for="(q, idx) in questions"
            :key="q.id"
            type="button"
            class="sd-map-cell"
            :class="{
              'is-check': Boolean(checkLater[q.id]),
              'is-answered': !checkLater[q.id] && isQuestionAnswered(q),
              'is-current': idx === currentIdx,
            }"
            @click="goToQuestion(idx)"
          >
            <span>{{ idx + 1 }}</span>
            <small v-if="!checkLater[q.id] && formatMapPreview(q)" class="sd-cell-opt">{{ formatMapPreview(q) }}</small>
          </button>
        </div>
      </div>
    </div>

    <div v-if="showFinishModal" class="sd-modal-bg">
      <div class="sd-modal">
        <h3 style="margin:0;font-size:20px">Sudah Selesai Mengerjakan?</h3>
        <p class="sd-sub">
          Kamu sudah menjawab <strong>{{ answeredCount }}</strong> dari <strong>{{ questions.length }}</strong> soal.
          <span v-if="checkCount > 0">Masih ada <strong>{{ checkCount }}</strong> soal yang ditandai cek lagi.</span>
        </p>
        <div style="display:flex;justify-content:flex-end;gap:10px;flex-wrap:wrap">
          <button type="button" class="btn-big-secondary" @click="showFinishModal = false">Periksa Dulu</button>
          <button type="button" class="btn-big-primary" @click="finishExam">Ya, Kirim Jawaban</button>
        </div>
      </div>
    </div>
  </div>

  <!-- 3. LAYAR HASIL RAMAH ANAK -->
  <div v-else-if="phase === 'result' && activeExam && resultStats" class="sd-wrap">
    <section class="sd-login-card">
      <div class="sd-result-hero">
        <span class="sd-pill" data-tone="mint" style="margin:0 auto">UJIAN SELESAI!</span>
        <h2 style="margin:12px 0 4px;font-size:24px">Hebat, {{ form.studentName }}!</h2>
        <p class="sd-sub">{{ activeExam.title }} ({{ activeExam.gradeLabel }})</p>
        <div style="margin-top:10px;font-size:13px;font-weight:700;color:var(--ink-secondary)">Skor yang Diperoleh</div>
        <strong class="sd-big-score mono">{{ resultStats.score }}</strong>
        <p class="sd-sub">
          Jawaban Benar Otomatis: <strong>{{ resultStats.correct }}</strong> dari <strong>{{ resultStats.totalAuto }}</strong> soal
          <template v-if="resultStats.essayTotal > 0">
            · <strong>{{ resultStats.essayAnswered }}/{{ resultStats.essayTotal }}</strong> soal uraian menunggu koreksi guru
          </template>
        </p>
      </div>

      <!-- Status Penyimpanan Nilai: Relasi NISN vs Nilai Umum -->
      <div v-if="lastAttempt" class="sd-storage-box" :data-mode="lastAttempt.storageMode">
        <span
          class="sd-pill"
          :data-tone="lastAttempt.storageMode === 'relasi_nisn' ? 'mint' : 'peach'"
        >
          {{ lastAttempt.storageMode === 'relasi_nisn' ? `Terrelasi ke NISN: ${lastAttempt.nisn}` : 'Disimpan ke Nilai Umum' }}
        </span>
        <small class="sd-hint" style="margin-top:4px">
          <template v-if="lastAttempt.storageMode === 'relasi_nisn'">
            Skor <strong>{{ lastAttempt.score }}</strong> untuk token <strong class="mono">{{ lastAttempt.token }}</strong>
            otomatis direlasikan ke data siswa pemilik NISN <strong class="mono">{{ lastAttempt.nisn }}</strong>.
          </template>
          <template v-else>
            Karena NISN tidak diisi, skor <strong>{{ lastAttempt.score }}</strong> untuk token
            <strong class="mono">{{ lastAttempt.token }}</strong> disimpan dalam daftar <strong>Nilai Umum</strong> atas nama
            <strong>{{ lastAttempt.studentName }}</strong>.
          </template>
        </small>
      </div>

      <div style="display:flex;justify-content:center;gap:12px;flex-wrap:wrap">
        <button type="button" class="btn-big-secondary" @click="showAnswers = !showAnswers">
          {{ showAnswers ? 'Tutup Pembahasan' : 'Lihat Jawaban Benar' }}
        </button>
        <button type="button" class="btn-big-primary" @click="backToStart">Masukkan Token Lain</button>
      </div>

      <div v-if="showAnswers" style="display:grid;gap:10px">
        <div
          v-for="q in questions"
          :key="q.id"
          style="background:#fff;border:2px solid var(--border-soft);border-radius:16px;padding:14px 16px;display:grid;gap:6px"
        >
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap">
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
              <strong>Soal #{{ q.order }}</strong>
              <span class="sd-type-chip">{{ questionTypeLabels[q.type] }}</span>
            </div>
            <span class="sd-pill" :data-tone="evaluateQuestion(q).tone">
              {{ evaluateQuestion(q).badgeText }}
            </span>
          </div>
          <div style="font-size:14.5px;font-weight:600">{{ q.questionText }}</div>
          <div v-if="q.type === 'uraian'" class="sd-review-note">
            <div><strong>Jawabanmu:</strong> {{ answers[q.id]?.essay?.trim() || '(Belum diisi)' }}</div>
            <div v-if="q.rubricGuide" style="margin-top:4px;color:var(--ink-secondary)">{{ q.rubricGuide }}</div>
          </div>
          <div v-else-if="q.type === 'jawaban_singkat'" class="sd-review-note">
            <strong>Jawabanmu:</strong> {{ answers[q.id]?.text?.trim() || '(Belum diisi)' }}
          </div>
          <div v-else-if="q.type === 'benar_salah_stimulus'" class="sd-review-note">
            <div v-for="(it, idx) in q.stimulusItems || []" :key="it.id">
              {{ idx + 1 }}. {{ it.statement }} →
              <strong>Kamu: {{ answers[q.id]?.stimulus?.[it.id] || '-' }}</strong> (Kunci: {{ it.correct }})
            </div>
          </div>
          <small style="color:var(--ink-secondary);font-size:13.5px">{{ q.friendlyTip }}</small>
        </div>
      </div>
    </section>
  </div>
</template>
