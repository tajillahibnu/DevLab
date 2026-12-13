<script setup lang="ts">
import { computed, onUnmounted, reactive, ref } from 'vue';
import {
  DUMMY_EXAMS,
  type DummyExamPackage,
  type OptionKey,
} from './data/dummyExams';

type Phase = 'login' | 'briefing' | 'exam' | 'result';

const phase = ref<Phase>('login');

const loginForm = reactive({
  studentName: 'Ahmad Fauzan',
  studentId: '0091234561',
  studentClass: 'VIII-A',
  token: 'MTKSMP',
});

const loginError = ref('');
const activeExam = ref<DummyExamPackage | null>(null);

const answers = ref<Record<number, OptionKey>>({});
const doubts = ref<Record<number, boolean>>({});
const currentIdx = ref(0);
const remainingSeconds = ref(0);
const showConfirmModal = ref(false);
const showReview = ref(false);
const submittedAt = ref<string>('');

let timer: number | undefined;

const pastelTones = ['#BCE3FF', '#C4F4E4', '#D8D4FE', '#FFD0E1', '#F6F2A9', '#FEE1C5'];

const questions = computed(() => activeExam.value?.questions || []);
const currentQuestion = computed(() => questions.value[currentIdx.value] || null);

const answeredCount = computed(() => Object.keys(answers.value).length);
const doubtCount = computed(() => Object.values(doubts.value).filter(Boolean).length);
const unansweredCount = computed(() => Math.max(0, questions.value.length - answeredCount.value));
const progressPercent = computed(() =>
  questions.value.length ? Math.round((answeredCount.value / questions.value.length) * 100) : 0,
);

const formattedTimer = computed(() => {
  const sec = Math.max(0, remainingSeconds.value);
  const m = Math.floor(sec / 60);
  const s = sec % 60;
  return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
});

const examResult = computed(() => {
  if (!activeExam.value) return null;
  let totalPoints = 0;
  let earnedPoints = 0;
  let correct = 0;
  let wrong = 0;

  for (const q of activeExam.value.questions) {
    totalPoints += q.points;
    const chosen = answers.value[q.id];
    if (!chosen) continue;
    if (chosen === q.correctOption) {
      earnedPoints += q.points;
      correct++;
    } else {
      wrong++;
    }
  }

  const score = totalPoints > 0 ? Math.round((earnedPoints / totalPoints) * 100) : 0;
  return {
    score,
    correct,
    wrong,
    unanswered: activeExam.value.questions.length - correct - wrong,
    passed: score >= activeExam.value.kkm,
  };
});

function selectExamCard(exam: DummyExamPackage) {
  loginForm.token = exam.token;
  loginError.value = '';
}

function fillQuickStudent(name: string, id: string, cls: string, token: string) {
  loginForm.studentName = name;
  loginForm.studentId = id;
  loginForm.studentClass = cls;
  loginForm.token = token;
  loginError.value = '';
}

function handleLogin() {
  loginError.value = '';
  const nameOrId = loginForm.studentName.trim() || loginForm.studentId.trim();
  if (!nameOrId) {
    loginError.value = 'Nama siswa atau NISN wajib diisi.';
    return;
  }

  const normalizedToken = loginForm.token.trim().toUpperCase();
  if (!normalizedToken) {
    loginError.value = 'Token ujian wajib diisi.';
    return;
  }

  const found = DUMMY_EXAMS.find((e) => e.token.toUpperCase() === normalizedToken);
  if (!found) {
    loginError.value = `Token "${normalizedToken}" tidak ditemukan. Pilih salah satu token demo (${DUMMY_EXAMS.map((e) => e.token).join(', ')}).`;
    return;
  }

  activeExam.value = found;
  answers.value = {};
  doubts.value = {};
  currentIdx.value = 0;
  showReview.value = false;
  phase.value = 'briefing';
}

function startExam() {
  if (!activeExam.value) return;
  remainingSeconds.value = activeExam.value.durationMinutes * 60;
  phase.value = 'exam';
  if (timer) window.clearInterval(timer);
  timer = window.setInterval(() => {
    if (remainingSeconds.value > 0) {
      remainingSeconds.value--;
    } else {
      submitExam();
    }
  }, 1000);
}

function chooseOption(questionId: number, option: OptionKey) {
  answers.value = { ...answers.value, [questionId]: option };
}

function toggleDoubt(questionId: number) {
  doubts.value = { ...doubts.value, [questionId]: !doubts.value[questionId] };
}

function submitExam() {
  if (timer) window.clearInterval(timer);
  showConfirmModal.value = false;
  submittedAt.value = new Date().toLocaleTimeString('id-ID', {
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
  });
  phase.value = 'result';
}

function resetToLogin() {
  if (timer) window.clearInterval(timer);
  phase.value = 'login';
  activeExam.value = null;
  answers.value = {};
  doubts.value = {};
  currentIdx.value = 0;
  showConfirmModal.value = false;
  showReview.value = false;
  loginError.value = '';
}

onUnmounted(() => {
  if (timer) window.clearInterval(timer);
});
</script>

<template>
  <!-- FASE 1: LOGIN PESERTA UJIAN (INPUT NAMA/IDENTITAS & TOKEN) -->
  <div v-if="phase === 'login'" class="login-wrap">
    <div class="login-grid">
      <section class="story">
        <div class="swatch-row" aria-hidden="true">
          <span v-for="c in pastelTones" :key="c" class="swatch-dot" :style="{ background: c }" />
        </div>
        <span class="pill" data-tone="blue">SMP / MTs TUNAS CENDEKIA · UJIAN ONLINE CBT</span>
        <h1>Portal Ujian Siswa SMP / MTs</h1>
        <p>
          Masukkan nama atau identitas siswa beserta token ujian yang diberikan pengawas. Pilih paket ujian di bawah untuk mencoba tampilan soal dan navigasi CBT.
        </p>

        <div class="exam-list">
          <button
            v-for="exam in DUMMY_EXAMS"
            :key="exam.code"
            type="button"
            class="exam-preview-card"
            :class="{ 'is-selected': loginForm.token.toUpperCase() === exam.token }"
            @click="selectExamCard(exam)"
          >
            <div class="exam-preview-top">
              <span class="pill mono" :data-tone="exam.tone">{{ exam.code }} · TOKEN: {{ exam.token }}</span>
              <span class="pill mono" data-tone="yellow">{{ exam.questions.length }} Soal · {{ exam.durationMinutes }} Menit</span>
            </div>
            <strong>{{ exam.title }}</strong>
            <small>{{ exam.subject }} · {{ exam.classroom }} · KKM {{ exam.kkm }}</small>
          </button>
        </div>
      </section>

      <form class="login-box" @submit.prevent="handleLogin">
        <div>
          <span class="pill" data-tone="lavender">PREVIEW DATA DUMMY</span>
          <h2 style="margin-top:10px">Login Peserta Ujian</h2>
        </div>
        <p class="lead">Cukup isi identitas siswa dan token ujian untuk mulai mengerjakan.</p>

        <div class="field">
          <label>Nama Lengkap Siswa *</label>
          <div class="input-wrap">
            <span class="input-icon">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2" />
                <circle cx="12" cy="7" r="4" />
              </svg>
            </span>
            <input
              v-model.trim="loginForm.studentName"
              class="has-icon"
              placeholder="Contoh: Ahmad Fauzan"
              required
            />
          </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
          <div class="field">
            <label>NISN / No. Peserta</label>
            <input v-model.trim="loginForm.studentId" class="mono" placeholder="0091234561" />
          </div>
          <div class="field">
            <label>Kelas / Rombel</label>
            <input v-model.trim="loginForm.studentClass" placeholder="X-A MIPA" />
          </div>
        </div>

        <div class="field">
          <label>Token Ujian *</label>
          <div class="input-wrap">
            <span class="input-icon">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="7.5" cy="15.5" r="5.5" />
                <path d="m21 2-9.6 9.6" />
                <path d="m15.5 7.5 3 3L22 7l-3-3" />
              </svg>
            </span>
            <input
              v-model.trim="loginForm.token"
              class="has-icon mono"
              style="text-transform:uppercase;letter-spacing:.08em;font-weight:700"
              placeholder="MTKSMP"
              required
            />
          </div>
        </div>

        <p v-if="loginError" class="alert-err">{{ loginError }}</p>

        <button type="submit" class="btn-primary">
          <span>Masuk ke Ruang Ujian</span>
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
            <path d="M5 12h14" />
            <path d="m12 5 7 7-7 7" />
          </svg>
        </button>

        <div class="demo-panel">
          <small style="color:var(--ink-muted);font-weight:600">Preset cepat peserta dummy:</small>
          <div class="demo-pills">
            <button
              type="button"
              class="demo-pill"
              :class="{ 'is-active': loginForm.token.toUpperCase() === 'MTKSMP' }"
              @click="fillQuickStudent('Ahmad Fauzan', '0091234561', 'VIII-A', 'MTKSMP')"
            >
              Ahmad · MTKSMP
            </button>
            <button
              type="button"
              class="demo-pill"
              :class="{ 'is-active': loginForm.token.toUpperCase() === 'INFSMP' }"
              @click="fillQuickStudent('Nadia Putri Lestari', '0091234562', 'VIII-A', 'INFSMP')"
            >
              Nadia · INFSMP
            </button>
            <button
              type="button"
              class="demo-pill"
              :class="{ 'is-active': loginForm.token.toUpperCase() === 'BINSMP' }"
              @click="fillQuickStudent('Raka Pratama', '0091234563', 'VII-B', 'BINSMP')"
            >
              Raka · BINSMP
            </button>
          </div>
        </div>
      </form>
    </div>
  </div>

  <!-- FASE 2: KONFIRMASI DATA PESERTA & TATA TERTIB -->
  <div v-else-if="phase === 'briefing' && activeExam" class="briefing-wrap">
    <section class="briefing-card">
      <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap">
        <span class="pill" :data-tone="activeExam.tone">{{ activeExam.code }} · {{ activeExam.subject }}</span>
        <span class="pill mono" data-tone="yellow">TOKEN: {{ activeExam.token }}</span>
      </div>

      <div>
        <h2 style="margin:0 0 6px;font-size:24px">{{ activeExam.title }}</h2>
        <p style="margin:0;color:var(--ink-secondary);font-size:13.5px">{{ activeExam.notes }}</p>
      </div>

      <div class="info-grid">
        <div class="info-tile">
          <small>Nama Peserta</small>
          <strong>{{ loginForm.studentName }}</strong>
        </div>
        <div class="info-tile">
          <small>NISN / Kelas</small>
          <strong class="mono">{{ loginForm.studentId || '—' }} · {{ loginForm.studentClass || 'Umum' }}</strong>
        </div>
        <div class="info-tile">
          <small>Guru Pengampu</small>
          <strong>{{ activeExam.teacher }}</strong>
        </div>
        <div class="info-tile">
          <small>Durasi &amp; Jumlah Soal</small>
          <strong class="mono">{{ activeExam.durationMinutes }} Menit · {{ activeExam.questions.length }} Soal (KKM {{ activeExam.kkm }})</strong>
        </div>
      </div>

      <div class="rules-box">
        <strong style="font-size:13.5px">Petunjuk Pengerjaan Ujian:</strong>
        <ul>
          <li>Waktu berjalan otomatis setelah tombol <strong>Mulai Kerjakan Ujian</strong> ditekan.</li>
          <li>Gunakan panel nomor di kanan untuk berpindah antar soal secara langsung.</li>
          <li>Gunakan tombol <strong>Tandai Ragu-ragu</strong> (kuning) jika ingin meninjau ulang soal sebelum dikumpulkan.</li>
        </ul>
      </div>

      <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap">
        <button type="button" class="btn-secondary" @click="resetToLogin">← Ganti Peserta / Token</button>
        <button type="button" class="btn-primary" @click="startExam">Mulai Kerjakan Ujian →</button>
      </div>
    </section>
  </div>

  <!-- FASE 3: WORKSPACE PENGERJAAN SOAL CBT -->
  <div v-else-if="phase === 'exam' && activeExam" class="exam-shell">
    <header class="exam-topbar">
      <div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
          <span class="pill" :data-tone="activeExam.tone">{{ activeExam.subject }}</span>
          <span class="pill mono" data-tone="lavender">{{ loginForm.studentName }} · {{ loginForm.studentClass || 'Siswa' }}</span>
        </div>
        <strong style="display:block;margin-top:6px;font-size:16.5px">{{ activeExam.title }}</strong>
      </div>

      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
        <span class="timer-box" :class="{ 'is-urgent': remainingSeconds <= 300 }">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
            <circle cx="12" cy="12" r="10" />
            <polyline points="12 6 12 12 16 14" />
          </svg>
          {{ formattedTimer }}
        </span>
        <button type="button" class="btn-mint" @click="showConfirmModal = true">Kumpulkan Ujian</button>
      </div>

      <div class="progress-strip" :title="`Progres terjawab ${progressPercent}%`">
        <div class="progress-fill" :style="{ width: `${progressPercent}%` }" />
      </div>
    </header>

    <div class="exam-workspace">
      <section v-if="currentQuestion" class="question-card">
        <div class="question-head">
          <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
            <span class="pill mono" data-tone="blue">SOAL {{ String(currentIdx + 1).padStart(2, '0') }} / {{ String(questions.length).padStart(2, '0') }}</span>
            <span class="pill" data-tone="peach">{{ currentQuestion.topic }}</span>
          </div>
          <span v-if="doubts[currentQuestion.id]" class="pill" data-tone="yellow">Ditandai Ragu-ragu</span>
          <span v-else-if="answers[currentQuestion.id]" class="pill" data-tone="mint">Sudah Dijawab ({{ answers[currentQuestion.id] }})</span>
          <span v-else class="pill" data-tone="pink">Belum Dijawab</span>
        </div>

        <p class="question-text">{{ currentQuestion.questionText }}</p>

        <!-- Ilustrasi SVG Dummy untuk Soal Bergambar -->
        <div v-if="currentQuestion.svgDiagram === 'triangle'" class="diagram-box">
          <svg width="260" height="150" viewBox="0 0 260 150" aria-label="Segitiga siku-siku ABC">
            <polygon points="50,25 50,120 205,120" fill="#E2F2FF" stroke="#18384F" stroke-width="2.5" />
            <polyline points="50,104 66,104 66,120" fill="none" stroke="#18384F" stroke-width="2" />
            <text x="34" y="25" font-size="13" font-weight="700" fill="#18384F">A</text>
            <text x="34" y="128" font-size="13" font-weight="700" fill="#18384F">B</text>
            <text x="212" y="128" font-size="13" font-weight="700" fill="#18384F">C</text>
            <text x="14" y="76" font-size="12" font-family="IBM Plex Mono" fill="#356F92">6 cm</text>
            <text x="112" y="140" font-size="12" font-family="IBM Plex Mono" fill="#356F92">8 cm</text>
            <text x="134" y="65" font-size="12" font-family="IBM Plex Mono" font-weight="700" fill="#BE2B55">AC = ?</text>
          </svg>
        </div>

        <div v-else-if="currentQuestion.svgDiagram === 'coordinate'" class="diagram-box">
          <svg width="260" height="160" viewBox="0 0 260 160" aria-label="Bidang koordinat garis lurus">
            <line x1="40" y1="130" x2="230" y2="130" stroke="#7A94A6" stroke-width="1.5" />
            <line x1="65" y1="15" x2="65" y2="145" stroke="#7A94A6" stroke-width="1.5" />
            <line x1="45" y1="125" x2="195" y2="25" stroke="#356F92" stroke-width="2.5" />
            <circle cx="65" cy="112" r="4.5" fill="#18384F" />
            <circle cx="155" cy="52" r="4.5" fill="#18384F" />
            <text x="72" y="116" font-size="11" font-family="IBM Plex Mono" fill="#18384F">(0, 2)</text>
            <text x="163" y="54" font-size="11" font-family="IBM Plex Mono" fill="#18384F">(2, 6)</text>
          </svg>
        </div>

        <div v-else-if="currentQuestion.svgDiagram === 'stack'" class="diagram-box">
          <svg width="260" height="145" viewBox="0 0 260 145" aria-label="Ilustrasi Stack LIFO">
            <polyline points="75,20 75,125 185,125 185,20" fill="none" stroke="#18384F" stroke-width="2.5" />
            <rect x="85" y="92" width="90" height="26" rx="6" fill="#BCE3FF" stroke="#356F92" />
            <text x="130" y="109" text-anchor="middle" font-size="12" font-family="IBM Plex Mono" font-weight="700" fill="#18384F">10</text>
            <rect x="85" y="60" width="90" height="26" rx="6" fill="#C4F4E4" stroke="#14533C" />
            <text x="130" y="77" text-anchor="middle" font-size="12" font-family="IBM Plex Mono" font-weight="700" fill="#14533C">20</text>
            <text x="130" y="42" text-anchor="middle" font-size="11" font-family="IBM Plex Mono" fill="#4E6B80">Push(30) → Push(40) → Pop()</text>
          </svg>
        </div>

        <div class="options-list">
          <button
            v-for="opt in (['A', 'B', 'C', 'D'] as OptionKey[])"
            :key="opt"
            type="button"
            class="option-btn"
            :class="{ 'is-selected': answers[currentQuestion.id] === opt }"
            @click="chooseOption(currentQuestion.id, opt)"
          >
            <span class="option-key">{{ opt }}</span>
            <span>{{ currentQuestion.options[opt] }}</span>
          </button>
        </div>

        <div class="question-foot">
          <button type="button" class="btn-secondary" :disabled="currentIdx === 0" @click="currentIdx--">
            ← Sebelumnya
          </button>

          <button type="button" class="btn-yellow" @click="toggleDoubt(currentQuestion.id)">
            {{ doubts[currentQuestion.id] ? 'Hapus Ragu-ragu' : 'Tandai Ragu-ragu' }}
          </button>

          <button
            v-if="currentIdx < questions.length - 1"
            type="button"
            class="btn-primary"
            @click="currentIdx++"
          >
            Selanjutnya →
          </button>
          <button v-else type="button" class="btn-mint" @click="showConfirmModal = true">
            Selesai &amp; Kumpulkan
          </button>
        </div>
      </section>

      <aside class="nav-card">
        <strong style="font-size:14.5px">Navigasi Nomor Soal</strong>
        <small style="display:block;color:var(--ink-secondary);margin-top:4px">
          {{ answeredCount }} terjawab · {{ doubtCount }} ragu · {{ unansweredCount }} kosong
        </small>

        <div class="num-grid">
          <button
            v-for="(q, i) in questions"
            :key="q.id"
            type="button"
            class="num-btn"
            :class="{
              'is-doubt': Boolean(doubts[q.id]),
              'is-answered': !doubts[q.id] && Boolean(answers[q.id]),
              'is-current': i === currentIdx,
            }"
            @click="currentIdx = i"
          >
            {{ i + 1 }}
          </button>
        </div>

        <div class="legend-list">
          <span class="legend-item"><span class="legend-dot" style="background:#c4f4e4" /> Terjawab</span>
          <span class="legend-item"><span class="legend-dot" style="background:#f6f2a9" /> Ragu-ragu</span>
          <span class="legend-item"><span class="legend-dot" style="background:#fff" /> Kosong</span>
          <span class="legend-item"><span class="legend-dot" style="border:2px solid #18384f;background:#fff" /> Aktif</span>
        </div>

        <button type="button" class="btn-primary" style="width:100%" @click="showConfirmModal = true">
          Kumpulkan Ujian
        </button>
      </aside>
    </div>

    <!-- Modal Konfirmasi Pengumpulan -->
    <div v-if="showConfirmModal" class="modal-backdrop">
      <div class="modal-box">
        <h3 style="margin:0;font-size:18px">Konfirmasi Kumpulkan Ujian</h3>
        <p style="margin:0;color:var(--ink-secondary);font-size:13.5px;line-height:1.6">
          Ringkasan pengerjaan atas nama <strong>{{ loginForm.studentName }}</strong>:
        </p>
        <div class="info-grid">
          <div class="info-tile"><small>Terjawab</small><strong class="mono">{{ answeredCount }} / {{ questions.length }}</strong></div>
          <div class="info-tile"><small>Ragu / Kosong</small><strong class="mono">{{ doubtCount }} / {{ unansweredCount }}</strong></div>
        </div>
        <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:4px">
          <button type="button" class="btn-secondary" @click="showConfirmModal = false">Periksa Lagi</button>
          <button type="button" class="btn-primary" @click="submitExam">Ya, Kumpulkan</button>
        </div>
      </div>
    </div>
  </div>

  <!-- FASE 4: HASIL & PEMBAHASAN -->
  <div v-else-if="phase === 'result' && activeExam && examResult" class="exam-shell">
    <header class="exam-topbar">
      <div>
        <strong>{{ activeExam.title }}</strong>
        <div style="font-size:13px;color:var(--ink-secondary)">
          {{ loginForm.studentName }} · <span class="mono">{{ loginForm.studentId || '—' }}</span> · {{ loginForm.studentClass }}
        </div>
      </div>
      <span class="pill mono" data-tone="lavender">Selesai pukul {{ submittedAt }}</span>
    </header>

    <section class="result-card">
      <div class="score-hero">
        <span class="pill" :data-tone="examResult.passed ? 'mint' : 'pink'">
          {{ examResult.passed ? 'LULUS / TUNTAS KKM' : 'BELUM TUNTAS (REMEDIAL)' }}
        </span>
        <strong class="big-score mono">{{ examResult.score }}</strong>
        <small style="color:var(--ink-secondary)">Kriteria Ketuntasan Minimal (KKM): {{ activeExam.kkm }}</small>
      </div>

      <div class="result-stats">
        <div class="info-tile"><small>Jawaban Benar</small><strong class="mono">{{ examResult.correct }} Soal</strong></div>
        <div class="info-tile"><small>Jawaban Salah</small><strong class="mono">{{ examResult.wrong }} Soal</strong></div>
        <div class="info-tile"><small>Tidak Dijawab</small><strong class="mono">{{ examResult.unanswered }} Soal</strong></div>
      </div>

      <div style="margin-top:20px;display:flex;justify-content:center;gap:10px;flex-wrap:wrap">
        <button type="button" class="btn-secondary" @click="showReview = !showReview">
          {{ showReview ? 'Tutup Pembahasan' : 'Lihat Pembahasan Dummy' }}
        </button>
        <button type="button" class="btn-primary" @click="resetToLogin">Kembali ke Login Ujian</button>
      </div>

      <div v-if="showReview" class="review-list">
        <article v-for="q in questions" :key="q.id" class="review-item">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px">
            <strong class="mono">Soal #{{ q.order }} · {{ q.topic }}</strong>
            <span
              class="pill"
              :data-tone="answers[q.id] === q.correctOption ? 'mint' : 'pink'"
            >
              {{ answers[q.id] === q.correctOption ? 'Benar' : `Salah (Anda: ${answers[q.id] || 'Kosong'} · Kunci: ${q.correctOption})` }}
            </span>
          </div>
          <div style="font-size:14px">{{ q.questionText }}</div>
          <small style="color:var(--ink-secondary);line-height:1.6">
            <strong>Kunci {{ q.correctOption }} ({{ q.options[q.correctOption] }}):</strong> {{ q.explanation }}
          </small>
        </article>
      </div>
    </section>
  </div>
</template>
