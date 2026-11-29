<script setup lang="ts">
/**
 * The signed-out frame: the platform's own sign-in look (shared `AuthShell`) with a "Client portal" label above
 * the card's content. Signed-out pages say nothing about any brand or agency.
 */
import { useI18n } from 'vue-i18n'

import AuthShell from '@catalyst/ui/AuthShell.vue'

import LanguageSwitch from './LanguageSwitch.vue'

const { t } = useI18n()
</script>

<template>
  <AuthShell product-name="Catalyst">
    <template #locale><LanguageSwitch /></template>
    <p class="portal-label text-overline" data-test="portal-label">
      {{ t('common.clientPortal') }}
    </p>
    <slot />
  </AuthShell>
</template>

<style scoped>
.portal-label {
  margin: 0 0 8px;
  color: rgb(var(--v-theme-text-tertiary));
}
</style>
