<script setup lang="ts">
/**
 * The platform's signed-out page chrome, shared: the near-black surface with the aurora glow band and the
 * five-column grid lines, the Catalyst logo top-left, a quiet slot top-right (the language switch) and one
 * card with the aurora accent on its top edge. It mirrors the centred-card mode of the main app's `AuthLayout`
 * (apps/main is frozen for this work, so that file is not rewired to use this one) and reads the same
 * `--auth-*` and `--brand-aurora-gradient` tokens from `@catalyst/design-tokens/tokens.css`.
 */
import catalystLogo from '../../assets/brand/catalyst-logo.svg'

defineProps<{ productName: string }>()
</script>

<template>
  <div class="auth-shell" data-test="auth-shell">
    <div class="auth-shell__column">
      <header class="auth-shell__header">
        <div class="auth-shell__brand">
          <img :src="catalystLogo" alt="" class="auth-shell__logo" data-test="auth-shell-logo" />
          <span class="auth-shell__sr">{{ productName }}</span>
        </div>
        <div class="auth-shell__locale"><slot name="locale" /></div>
      </header>
      <main class="auth-shell__card" data-test="auth-card"><slot /></main>
    </div>
  </div>
</template>

<style scoped>
.auth-shell {
  position: relative;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  min-height: 100vh;
  padding: 24px;
  background-color: var(--auth-page-bg);
}
.auth-shell::before {
  content: '';
  position: absolute;
  top: 0;
  right: 0;
  left: 0;
  height: 450px;
  background: var(--auth-glow-gradient);
  opacity: 0.3;
  mask-image: linear-gradient(to bottom, black, transparent);
  -webkit-mask-image: linear-gradient(to bottom, black, transparent);
  pointer-events: none;
}
.auth-shell::after {
  content: '';
  position: absolute;
  top: 0;
  bottom: 0;
  left: 24px;
  right: 24px;
  background-image:
    linear-gradient(var(--auth-grid-line), var(--auth-grid-line)),
    linear-gradient(var(--auth-grid-line), var(--auth-grid-line)),
    linear-gradient(var(--auth-grid-line), var(--auth-grid-line)),
    linear-gradient(var(--auth-grid-line), var(--auth-grid-line));
  background-size: 1px 100%;
  background-repeat: no-repeat;
  background-position:
    20% 0,
    40% 0,
    60% 0,
    80% 0;
  border-right: 1px solid var(--auth-grid-line);
  border-left: 1px solid var(--auth-grid-line);
  pointer-events: none;
}
.auth-shell__column {
  position: relative;
  z-index: 1;
  width: 100%;
  max-width: 480px;
}
.auth-shell__header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  margin-bottom: 24px;
}
.auth-shell__brand {
  margin: 0;
  line-height: 0;
}
.auth-shell__logo {
  display: block;
  height: 28px;
}
.auth-shell__sr {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0 0 0 0);
  white-space: nowrap;
}
.auth-shell__card {
  position: relative;
  padding: 24px;
  border-radius: 4px;
  /* The platform sign-in's card colours (the global dark theme's surface); falls back to the app's surface. */
  background: rgb(var(--v-theme-auth-card, var(--v-theme-surface)));
  color: rgb(var(--v-theme-auth-card-text, var(--v-theme-on-surface)));
  box-shadow:
    0 3px 1px -2px rgba(0, 0, 0, 0.2),
    0 2px 2px 0 rgba(0, 0, 0, 0.14),
    0 1px 5px 0 rgba(0, 0, 0, 0.12);
}
.auth-shell__card::before {
  content: '';
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  height: 3px;
  background: var(--brand-aurora-gradient);
}
</style>
