<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';

const loading = ref(true);
const error = ref('');
const profile = ref<any>(null);

const ppdbForm = reactive({
  visitor_name: '',
  visitor_phone: '',
  reserved_date: new Date().toISOString().slice(0, 10),
  slot_time: '09:00',
  notes: '',
});
const submitting = ref(false);
const ppdbResult = ref<any>(null);
const ppdbError = ref('');

const pastelTones = ['#BCE3FF', '#C4F4E4', '#D8D4FE', '#FFD0E1', '#F6F2A9', '#FEE1C5'];

function initialsOf(name: string): string {
  return (name || 'GR')
    .split(/\s+/)
    .slice(0, 2)
    .map((p) => p[0]?.toUpperCase() || '')
    .join('');
}

async function loadProfile() {
  loading.value = true;
  error.value = '';
  try {
    const res = await fetch('/api/public/school-profile', { headers: { Accept: 'application/json' } });
    if (!res.ok) throw new Error('Gagal memuat data profil sekolah.');
    profile.value = await res.json();
  } catch (err: any) {
    error.value = err.message || 'Server sekolah tidak terjangkau.';
  } finally {
    loading.value = false;
  }
}

async function submitPpdb() {
  ppdbError.value = '';
  ppdbResult.value = null;
  submitting.value = true;
  try {
    const res = await fetch('/api/public/ppdb-inquiry', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify(ppdbForm),
    });
    const data = await res.json();
    if (!res.ok) {
      const firstErr = data?.errors ? Object.values(data.errors).flat()[0] : null;
      throw new Error(String(firstErr || data.message || 'Gagal mengirim pendaftaran.'));
    }
    ppdbResult.value = data.reservation;
    ppdbForm.visitor_name = '';
    ppdbForm.visitor_phone = '';
    ppdbForm.notes = '';
  } catch (err: any) {
    ppdbError.value = err.message;
  } finally {
    submitting.value = false;
  }
}

onMounted(loadProfile);
</script>

<template>
  <div>
    <header class="site-nav">
      <div class="site-nav-inner">
        <a href="#top" class="nav-brand">
          <span class="brand-badge">SC</span>
          <div>
            <strong>{{ profile?.school?.name || 'Website Profil Sekolah' }}</strong>
            <small v-if="profile?.school?.npsn">NPSN {{ profile.school.npsn }}</small>
          </div>
        </a>
        <nav class="nav-links" aria-label="Navigasi Profil Sekolah">
          <a href="#tentang">Visi &amp; Misi</a>
          <a href="#program">Jurusan &amp; Mapel</a>
          <a href="#guru">Guru &amp; Tendik</a>
          <a href="#fasilitas">Fasilitas &amp; Eskul</a>
          <a href="#ppdb">PPDB Online</a>
        </nav>
      </div>
    </header>

    <main id="top" class="page-wrap">
      <p v-if="error" class="alert-err">{{ error }}</p>
      <p v-else-if="loading" class="section-card">Memuat profil sekolah...</p>

      <template v-else-if="profile">
        <!-- HERO PROFIL SEKOLAH -->
        <section class="hero-card">
          <div>
            <div class="swatch-row" aria-hidden="true">
              <span v-for="c in pastelTones" :key="c" class="swatch-dot" :style="{ background: c }" />
            </div>
            <span class="pill" data-tone="blue">
              {{ profile.school.academic_year }} · SEMESTER {{ String(profile.school.semester || '').toUpperCase() }}
            </span>
            <h1>{{ profile.school.name }}</h1>
            <p>{{ profile.school.tagline }}. {{ profile.school.vision }}</p>
            <div class="hero-actions">
              <a href="#ppdb" class="btn-primary">Daftar Kunjungan &amp; PPDB</a>
              <a href="#program" class="btn-secondary">Lihat Program Sekolah</a>
            </div>
          </div>

          <div class="stats-grid">
            <div class="stat-tile">
              <small>SISWA AKTIF</small>
              <strong class="mono">{{ profile.stats.students_total }}</strong>
            </div>
            <div class="stat-tile">
              <small>GURU &amp; TENDIK</small>
              <strong class="mono">{{ profile.stats.teachers_total }}</strong>
            </div>
            <div class="stat-tile">
              <small>ROMBONGAN BELAJAR</small>
              <strong class="mono">{{ profile.stats.classrooms_total }}</strong>
            </div>
            <div class="stat-tile">
              <small>KOLEKSI &amp; SARPRAS</small>
              <strong class="mono">{{ profile.stats.library_items_total }}</strong>
            </div>
          </div>
        </section>

        <!-- VISI & MISI -->
        <section id="tentang" class="section-card">
          <div class="section-head">
            <h2>Visi &amp; Misi Sekolah</h2>
            <span class="pill" data-tone="mint">TERAKREDITASI &amp; TERINTEGRASI DIGITAL</span>
          </div>
          <p style="margin:0 0 14px;color:var(--ink-secondary);line-height:1.7">
            <strong>Visi:</strong> {{ profile.school.vision }}
          </p>
          <div class="card-grid-3">
            <div v-for="(m, idx) in profile.school.missions" :key="idx" class="item-box">
              <span class="pill" data-tone="blue" style="width:fit-content">MISI 0{{ idx + 1 }}</span>
              <small>{{ m }}</small>
            </div>
          </div>
        </section>

        <!-- JURUSAN / UNIT & KURIKULUM -->
        <section id="program" class="section-card">
          <div class="section-head">
            <h2>Program Keahlian, Jurusan &amp; Mata Pelajaran</h2>
            <span class="pill" data-tone="lavender">{{ profile.units.length }} UNIT · {{ profile.subjects.length }} MAPEL</span>
          </div>
          <div class="card-grid-3" style="margin-bottom:18px">
            <article v-for="u in profile.units" :key="u.id" class="item-box">
              <span class="pill mono" data-tone="lavender" style="width:fit-content">{{ u.code }}</span>
              <strong>{{ u.name }}</strong>
              <small>Tipe: {{ u.unit_type }} · Lokasi: {{ u.floor_label || 'Gedung Utama' }}</small>
            </article>
          </div>
          <div class="card-grid-3">
            <article v-for="sub in profile.subjects" :key="sub.id" class="item-box">
              <span class="pill mono" data-tone="blue" style="width:fit-content">{{ sub.code }}</span>
              <strong>{{ sub.name }}</strong>
              <small>Kategori: {{ sub.category }} · {{ sub.credit_hours }} JP · KKM {{ sub.kkm_score }}</small>
            </article>
          </div>
        </section>

        <!-- DIREKTORI GURU & TENAGA PENDIDIK -->
        <section id="guru" class="section-card">
          <div class="section-head">
            <h2>Direktori Guru &amp; Tenaga Kependidikan</h2>
            <span class="pill" data-tone="peach">{{ profile.teachers.length }} PENDIDIK &amp; STAF</span>
          </div>
          <div class="card-grid-3">
            <article v-for="(t, i) in profile.teachers" :key="t.id" class="item-box">
              <div class="teacher-row">
                <span class="avatar-dot" :style="{ background: pastelTones[i % pastelTones.length] }">
                  {{ initialsOf(t.name) }}
                </span>
                <div>
                  <strong>{{ t.name }}</strong>
                  <small style="display:block">{{ t.specialization || t.profession }}</small>
                  <small class="mono">{{ t.unit?.name || 'Sekolah' }}</small>
                </div>
              </div>
            </article>
          </div>
        </section>

        <!-- FASILITAS & EKSTRAKURIKULER -->
        <section id="fasilitas" class="section-card">
          <div class="section-head">
            <h2>Fasilitas Ruangan &amp; Layanan Ekstrakurikuler</h2>
            <span class="pill" data-tone="mint">{{ profile.rooms.length }} RUANGAN</span>
          </div>
          <div class="card-grid-3">
            <article v-for="r in profile.rooms" :key="r.id" class="item-box">
              <span class="pill mono" data-tone="mint" style="width:fit-content">{{ r.code }}</span>
              <strong>{{ r.name }}</strong>
              <small>{{ r.floor_label }} · Kapasitas {{ r.capacity }} orang</small>
            </article>
            <article v-for="srv in profile.services" :key="srv.id" class="item-box">
              <span class="pill" data-tone="yellow" style="width:fit-content">{{ srv.category }}</span>
              <strong>{{ srv.name }}</strong>
              <small>Layanan resmi sekolah tersedia melalui Tata Usaha.</small>
            </article>
          </div>
        </section>

        <!-- FORM KUNJUNGAN & PPDB ONLINE -->
        <section id="ppdb" class="section-card">
          <div class="section-head">
            <h2>Informasi &amp; Pendaftaran Kunjungan PPDB</h2>
            <span class="pill" data-tone="blue">TERHUBUNG KE ANTREAN TU</span>
          </div>
          <div class="ppdb-grid">
            <div>
              <p style="margin-top:0;color:var(--ink-secondary);line-height:1.7">
                Calon siswa dan orang tua/wali dapat menjadwalkan kunjungan informasi PPDB atau konsultasi akademik secara langsung. Kode reservasi otomatis tercatat pada sistem Tata Usaha sekolah.
              </p>
              <div v-if="ppdbResult" class="alert-ok">
                <strong>Pendaftaran Kunjungan Berhasil!</strong><br />
                Kode Reservasi: <strong class="mono">{{ ppdbResult.reservation_code }}</strong><br />
                Jadwal: {{ ppdbResult.reserved_date }} pukul {{ ppdbResult.slot_time }}
              </div>
              <div v-if="ppdbError" class="alert-err">{{ ppdbError }}</div>
            </div>

            <form class="form-grid" @submit.prevent="submitPpdb">
              <div class="field">
                <label>Nama Calon Siswa / Wali Murid *</label>
                <input v-model.trim="ppdbForm.visitor_name" required placeholder="Contoh: Ibu Kartini" />
              </div>
              <div class="field">
                <label>No. WhatsApp / Telepon *</label>
                <input v-model.trim="ppdbForm.visitor_phone" required placeholder="0812..." />
              </div>
              <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
                <div class="field">
                  <label>Tanggal Kunjungan *</label>
                  <input v-model="ppdbForm.reserved_date" type="date" required />
                </div>
                <div class="field">
                  <label>Jam Kunjungan</label>
                  <input v-model.trim="ppdbForm.slot_time" placeholder="09:00" />
                </div>
              </div>
              <div class="field">
                <label>Keperluan / Catatan</label>
                <textarea v-model.trim="ppdbForm.notes" rows="2" placeholder="Informasi PPDB, pindah sekolah, atau tur kampus" />
              </div>
              <button type="submit" class="btn-primary" :disabled="submitting">
                {{ submitting ? 'Mengirim...' : 'Kirim Jadwal Kunjungan PPDB' }}
              </button>
            </form>
          </div>
        </section>
      </template>
    </main>
  </div>
</template>
