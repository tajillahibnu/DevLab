<template>
  <main class="login-page">
    <div class="login-backdrop" aria-hidden="true">
      <span class="orbit orbit-one"></span><span class="orbit orbit-two"></span><span class="soft-orb"></span>
      <span class="accent-shape accent-mint"></span><span class="accent-shape accent-lavender"></span><span class="accent-shape accent-pink"></span>
      <span class="accent-dot accent-yellow"></span><span class="accent-dot accent-peach"></span>
    </div>
    <section class="login-layout" aria-label="Masuk ke Monitoring SIMRS">
      <div class="login-story">
        <header class="brand-lockup"><div class="brand-mark">M</div><div><span class="brand-kicker">ID-GROW HEALTH SYSTEMS</span><strong>Monitoring SIMRS</strong></div></header>
        <div class="story-content">
          <span class="story-label"><i></i> AUTHORIZED PERSONNEL ACCESS</span>
          <h1>Jaga layanan rumah sakit tetap <em>terpantau.</em></h1>
          <p>Pusat kendali untuk memantau kesehatan sistem, konektivitas instalasi, dan layanan digital rumah sakit dengan lebih tenang.</p>
          <div class="trust-points"><div><span class="trust-icon">01</span><strong>Terpantau</strong><small>Status layanan</small></div><div><span class="trust-icon">02</span><strong>Terkendali</strong><small>Akses operator</small></div><div><span class="trust-icon">03</span><strong>Terlindungi</strong><small>Sesi terenkripsi</small></div></div>
        </div>
        <footer class="story-footer"><span>© 2026 ID-Grow Health Systems</span><span>Operational platform · v0.1.0</span></footer>
      </div>
      <div class="login-access">
        <div class="access-card">
          <div class="access-emblem"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 5 6v5c0 4.5 2.8 8.2 7 10 4.2-1.8 7-5.5 7-10V6l-7-3Z"/><path d="M12 8v8M8 12h8"/></svg></div>
          <div class="access-heading"><span class="eyebrow">SECURE DIGITAL ACCESS</span><h2>Selamat datang</h2><p>Masuk untuk membuka ruang monitoring.</p></div>
          <form class="login-form" novalidate @submit.prevent="submitLogin">
            <div class="field-group" :class="{ invalid: errors.email }"><label for="identity">Email atau Username</label><div class="input-wrap" :class="{ focused: focusedField === 'email' }"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5.5h16v13H4z"/><path d="m4 7 8 6 8-6"/></svg><input id="identity" v-model.trim="identity" type="text" autocomplete="username" placeholder="nama@organisasi.id atau username" :aria-invalid="Boolean(errors.email)" aria-describedby="email-error" required @focus="focusedField = 'email'" @blur="focusedField = ''" /></div><span v-if="errors.email" id="email-error" class="field-error">{{ errors.email }}</span></div>
            <div class="password-label"><label for="password">Kata sandi</label><a href="#" @click.prevent="forgotPassword">Lupa kata sandi?</a></div>
            <div class="field-group" :class="{ invalid: errors.password || errors.form }"><div class="input-wrap" :class="{ focused: focusedField === 'password' }"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="10" width="14" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg><input id="password" v-model="password" :type="showPassword ? 'text' : 'password'" autocomplete="current-password" placeholder="Masukkan kata sandi" :aria-invalid="Boolean(errors.password || errors.form)" aria-describedby="password-error form-error" required @focus="focusedField = 'password'" @blur="focusedField = ''" /><button class="visibility-button" type="button" :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'" @click="showPassword = !showPassword"><svg v-if="showPassword" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3l18 18"/><path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"/></svg><svg v-else viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.2-7 9.5-7 9.5 7 9.5 7-3.2 7-9.5 7-9.5-7-9.5-7Z"/><circle cx="12" cy="12" r="2.5"/></svg></button></div><span v-if="errors.password" id="password-error" class="field-error">{{ errors.password }}</span></div>
            <label class="remember-row"><input v-model="remember" type="checkbox"/><span class="checkmark"></span><span>Ingat perangkat ini selama 30 hari</span></label>
            <p v-if="errors.form" id="form-error" class="form-message error" role="alert">{{ errors.form }}</p>
            <button class="submit-button" type="submit" :disabled="loading"><span>{{ loading ? 'Memeriksa akses...' : 'Masuk dengan aman' }}</span><svg v-if="!loading" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h13M13 6l6 6-6 6"/></svg><span v-else class="spinner" aria-hidden="true"></span></button>
          </form>
          <div class="demo-panel">
            <div class="demo-panel-head">
              <span>Akun demo cepat</span>
              <span>sandi: <code>password</code></span>
            </div>
            <div class="demo-pills">
              <button
                v-for="acc in demoAccounts"
                :key="acc.email"
                type="button"
                class="demo-pill"
                :class="{ 'is-active': identity === acc.email || identity === acc.username }"
                @click="fillDemo(acc)"
              >
                {{ acc.label }}
              </button>
            </div>
          </div>
          <div class="access-assurance"><span><i></i> Secure session</span><span>256-bit encryption</span></div>
        </div>
        <p class="access-terms">Dengan masuk, Anda menyetujui kebijakan keamanan operasional.</p>
      </div>
    </section>
    <p class="login-copyright-mobile">© 2026 ID-Grow Health Systems · Bantuan: support@id-grow.id</p>
  </main>
</template>

<script setup lang="ts">
import { reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
const router = useRouter();
const identity = ref('superadmin@id-grow.id'); const password = ref('password'); const remember = ref(false); const showPassword = ref(false); const focusedField = ref(''); const loading = ref(false);
const demoAccounts = [
  { label: 'Superadmin Dev', email: 'superadmin@id-grow.id', username: 'superadmin', password: 'password' },
  { label: 'Finance', email: 'finance@id-grow.id', username: 'finance', password: 'password' },
  { label: 'Client RS', email: 'client@rsharapansehat.id', username: 'client', password: 'password' },
] as const;
function fillDemo(acc: (typeof demoAccounts)[number]) {
  identity.value = acc.email;
  password.value = acc.password;
  clearErrors();
}
const errors = reactive<{ email?: string; password?: string; form?: string }>({});
function clearErrors() { errors.email = undefined; errors.password = undefined; errors.form = undefined; }
async function submitLogin() {
  clearErrors();
  if (!identity.value) errors.email = 'Email atau username wajib diisi.';
  if (!password.value) errors.password = 'Kata sandi wajib diisi.';
  if (errors.email || errors.password) return;
  loading.value = true;
  try {
    const csrfResponse = await fetch('/api/csrf-token', { credentials: 'include', headers: { Accept: 'application/json' } });
    if (!csrfResponse.ok) throw new Error('CSRF initialization failed');
    const { csrf_token: csrfToken } = await csrfResponse.json();
    const response = await fetch('/api/login', { method: 'POST', credentials: 'include', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken }, body: JSON.stringify({ identity: identity.value, password: password.value, remember: remember.value }) });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) { errors.form = data.message || data.errors?.identity?.[0] || data.errors?.email?.[0] || 'Kredensial tidak valid.'; return; }
    await router.push('/overview');
  } catch { errors.form = 'Layanan login tidak dapat dihubungi. Coba lagi.'; } finally { loading.value = false; }
}
function forgotPassword() { errors.form = 'Hubungi administrator organisasi untuk mengatur ulang kata sandi.'; }
</script>
