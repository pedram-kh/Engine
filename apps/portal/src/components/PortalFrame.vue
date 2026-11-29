<script setup lang="ts">
/** The signed-out frame: a narrow centred card on the page background, the Catalyst mark above it, the language switch below. */
import LanguageSwitch from './LanguageSwitch.vue'
</script>

<template>
  <div class="portal-frame">
    <div class="portal-frame__mark" aria-hidden="true">
      <span class="portal-frame__logo">C</span>
      <span class="portal-frame__name">Catalyst</span>
    </div>
    <main class="portal-frame__card"><slot /></main>
    <LanguageSwitch />
  </div>
</template>

<style scoped>
.portal-frame {
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 24px;
  padding: 24px 16px;
}
.portal-frame__mark {
  display: flex;
  align-items: center;
  gap: 10px;
  font-size: 20px;
  font-weight: 600;
}
.portal-frame__logo {
  display: grid;
  place-items: center;
  width: 28px;
  height: 28px;
  border: 2px solid currentColor;
  border-radius: 8px;
  font-size: 15px;
}
.portal-frame__card {
  width: 100%;
  max-width: 420px;
  padding: 28px 24px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: var(--radius-lg, 12px);
  background: rgb(var(--v-theme-surface));
}
</style>
