<script setup lang="ts">
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { ArrowRight, GraduationCap, Lock, Mail } from 'lucide-vue-next';
import { AppButton, AppInput } from '@/components/ui';
import { apiFetch, clientState, type DynamicMenuItem, type SchoolUser } from '@/lib/api';
import { findFirstAllowedMenuPath, syncDynamicRoutes } from '@/router';

const router = useRouter();
const identity = ref('tu@sman1harapan.sch.id');
const password = ref('password');
const error = ref('');
const loading = ref(false);

const demoAccounts = [
  { label: 'Superadmin', email: 'superadmin@sman1harapan.sch.id', username: 'superadmin', password: 'password' },
  { label: 'Kepala Sekolah', email: 'kepsek@sman1harapan.sch.id', username: 'kepsek', password: 'password' },
  { label: 'Admin TU', email: 'tu@sman1harapan.sch.id', username: 'admin.tu', password: 'password' },
  { label: 'Guru', email: 'guru@sman1harapan.sch.id', username: 'guru', password: 'password' },
  { label: 'Wali Kelas', email: 'walikelas@sman1harapan.sch.id', username: 'walikelas', password: 'password' },
  { label: 'Bendahara', email: 'bendahara@sman1harapan.sch.id', username: 'bendahara', password: 'password' },
] as const;

function fillDemoAccount(account: (typeof demoAccounts)[number]) {
  identity.value = account.email;
  password.value = account.password;
  error.value = '';
}

async function submitLogin() {
  error.value = '';
  loading.value = true;
  try {
    const data = await apiFetch<{ user: SchoolUser; menus?: DynamicMenuItem[] }>('/api/login', {
      method: 'POST',
      body: JSON.stringify({ identity: identity.value, password: password.value }),
    });
    clientState.user = data.user;
    clientState.menus = data.menus || [];
    clientState.loaded = true;
    syncDynamicRoutes(clientState.menus);
    await router.push(findFirstAllowedMenuPath(clientState.menus) || '/antrian');
  } catch (err: any) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}
</script>

<template>
  <div class="login-wrap">
    <div class="login-grid">
      <section class="login-story">
        <div class="swatch-row" aria-hidden="true">
          <span class="swatch-dot" style="background:#BCE3FF"></span>
          <span class="swatch-dot" style="background:#C4F4E4"></span>
          <span class="swatch-dot" style="background:#D8D4FE"></span>
          <span class="swatch-dot" style="background:#FFD0E1"></span>
          <span class="swatch-dot" style="background:#F6F2A9"></span>
          <span class="swatch-dot" style="background:#FEE1C5"></span>
        </div>
        <span class="pill-badge" data-tone="blue"><GraduationCap :size="13" /> SISTEM INFORMASI SEKOLAH TERPADU</span>
        <h2>Tata kelola sekolah tenang, terstruktur, dan siap audit.</h2>
        <p>
          Kelola HRIS guru &amp; tendik, antrean TU &amp; PPDB, data siswa NISN, KBM, penilaian &amp; rapor, sarpras perpustakaan, hingga tagihan SPP dalam satu alur terpadu.
        </p>
      </section>

      <form class="login-box" @submit.prevent="submitLogin">
        <div class="login-mobile-brand">
          <span class="pill-badge" data-tone="blue"><GraduationCap :size="12" /> SEKOLAH CLIENT</span>
          <div class="swatch-row" aria-hidden="true">
            <span class="swatch-dot" style="background:#BCE3FF"></span>
            <span class="swatch-dot" style="background:#C4F4E4"></span>
            <span class="swatch-dot" style="background:#D8D4FE"></span>
            <span class="swatch-dot" style="background:#FFD0E1"></span>
            <span class="swatch-dot" style="background:#F6F2A9"></span>
            <span class="swatch-dot" style="background:#FEE1C5"></span>
          </div>
        </div>
        <h3>Masuk Staf Sekolah</h3>
        <p class="lead">Gunakan akun staf sesuai peran operasional sekolah Anda.</p>

        <AppInput
          v-model.trim="identity"
          variant="boxed"
          type="text"
          label="Email atau Username"
          placeholder="nama@sekolah.sch.id atau username"
          autocomplete="username"
          required
        >
          <template #prepend-inner><Mail :size="15" /></template>
        </AppInput>

        <AppInput
          v-model="password"
          variant="boxed"
          type="password"
          label="Kata Sandi"
          placeholder="Masukkan kata sandi"
          autocomplete="current-password"
          show-password-toggle
          :clearable="false"
          required
        >
          <template #prepend-inner><Lock :size="15" /></template>
        </AppInput>

        <p v-if="error" class="alert-err">{{ error }}</p>
        <AppButton type="submit" variant="primary" block :loading="loading">
          <span>{{ loading ? 'Memeriksa akses...' : 'Masuk ke Ruang Kerja Sekolah' }}</span>
          <ArrowRight :size="15" />
        </AppButton>

        <div class="demo-panel">
          <div class="demo-panel-head">
            <span>Akun demo cepat</span>
            <span class="demo-pass">sandi: <code>password</code></span>
          </div>
          <div class="demo-pills">
            <button
              v-for="acc in demoAccounts"
              :key="acc.email"
              type="button"
              class="demo-pill"
              :class="{ 'is-active': identity === acc.email || identity === acc.username }"
              :title="`Isi otomatis ${acc.email} (${acc.username})`"
              @click="fillDemoAccount(acc)"
            >
              {{ acc.label }}
            </button>
          </div>
        </div>
      </form>
    </div>
  </div>
</template>
