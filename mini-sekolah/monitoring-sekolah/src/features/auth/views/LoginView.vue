<script setup lang="ts">
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { ArrowRight, GraduationCap, Lock, Mail } from 'lucide-vue-next';
import { AppButton, AppInput } from '@/components/ui';
import { apiFetch, authState, type AuthUser, type DynamicMenuItem } from '@/lib/api';
import { findFirstAllowedMenuPath, syncDynamicRoutes } from '@/router';

const router = useRouter();
const identity = ref('superadmin@id-grow.id');
const password = ref('password');
const error = ref('');
const loading = ref(false);

const demoAccounts = [
  { label: 'Superadmin Dev', email: 'superadmin@id-grow.id', username: 'superadmin', password: 'password' },
  { label: 'Finance', email: 'finance@id-grow.id', username: 'finance', password: 'password' },
  { label: 'Client Sekolah', email: 'client@sman1harapan.sch.id', username: 'client', password: 'password' },
] as const;

function fillDemoAccount(account: (typeof demoAccounts)[number]) {
  identity.value = account.email;
  password.value = account.password;
  error.value = '';
}

async function submitLogin() {
  error.value = '';
  if (!identity.value || !password.value) {
    error.value = 'Email/username dan kata sandi wajib diisi.';
    return;
  }

  loading.value = true;
  try {
    const data = await apiFetch<{ user: AuthUser; menus?: DynamicMenuItem[] }>('/api/login', {
      method: 'POST',
      body: JSON.stringify({
        identity: identity.value,
        password: password.value,
      }),
    });
    authState.user = data.user;
    authState.menus = data.menus || [];
    authState.loaded = true;
    syncDynamicRoutes(authState.menus);
    await router.push(findFirstAllowedMenuPath(authState.menus) || '/overview');
  } catch (err: any) {
    error.value = err?.message || 'Layanan login tidak dapat dihubungi. Coba lagi.';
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
        <span class="pill-badge" data-tone="blue"><GraduationCap :size="13" /> ID-GROW EDU SYSTEMS · MONITORING SEKOLAH</span>
        <h2>Jaga sistem sekolah tetap terpantau dan siap audit.</h2>
        <p>
          Pusat kendali untuk mengelola yayasan &amp; sekolah (SD/SMP/SMA/SMK), instalasi lokal, verifikasi order paket, penerbitan lisensi kriptografis, serta pemantauan saldo secara terpadu.
        </p>
      </section>

      <form class="login-box" @submit.prevent="submitLogin">
        <div class="login-mobile-brand">
          <span class="pill-badge" data-tone="blue"><GraduationCap :size="12" /> MONITORING SEKOLAH</span>
          <div class="swatch-row" aria-hidden="true">
            <span class="swatch-dot" style="background:#BCE3FF"></span>
            <span class="swatch-dot" style="background:#C4F4E4"></span>
            <span class="swatch-dot" style="background:#D8D4FE"></span>
            <span class="swatch-dot" style="background:#FFD0E1"></span>
            <span class="swatch-dot" style="background:#F6F2A9"></span>
            <span class="swatch-dot" style="background:#FEE1C5"></span>
          </div>
        </div>
        <h3>Masuk Monitoring Sekolah</h3>
        <p class="lead">Gunakan akun operator atau admin sekolah sesuai peran Anda.</p>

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

        <p v-if="error" class="alert-err" role="alert">{{ error }}</p>
        <AppButton type="submit" variant="primary" block :loading="loading">
          <span>{{ loading ? 'Memeriksa akses...' : 'Masuk ke Ruang Monitoring' }}</span>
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
