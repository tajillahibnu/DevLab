<template>
  <RouterView v-if="$route.path === '/login'" />
  <div v-else class="monitor-shell">
    <aside>
      <div class="mark">M</div>
      <p class="label">OPERATIONAL<br />OBSERVABILITY</p>
      <div class="status"><i></i> ALL SYSTEMS NOMINAL</div>
    </aside>
    <main>
      <header>
        <div><small>SIMRS / MONITORING</small><h1>Operational watch</h1></div>
        <time>04 DEC 2026 · LIVE</time>
      </header>
      <RouterView />
    </main>
  </div>
</template>
