<script setup lang="ts">
/** The status of a concept as the pill of its card (frame 13:4412): 11 / 500, a 6 px dot, the colour at 15 %. */
import type { ConceptStatus } from '@catalyst/api-client'
import { useI18n } from 'vue-i18n'

defineProps<{ status: ConceptStatus }>()
const { t } = useI18n()
</script>

<template>
  <span class="cpill" :class="`cpill--${status}`" :data-status="status">
    <span class="cpill__dot" aria-hidden="true" />{{ t(`app.strategy.concepts.status.${status}`) }}
  </span>
</template>

<style scoped>
.cpill {
  --pill: var(--agency-brand-amber);
  display: inline-flex;
  align-items: center;
  flex: none;
  gap: 6px;
  padding: 3px 9px;
  border-radius: 9999px;
  background: color-mix(in srgb, var(--pill) 15%, transparent);
  font-size: 11px;
  font-weight: 500;
  line-height: normal;
  white-space: nowrap;
  color: var(--pill);
}
.cpill--approved {
  --pill: var(--agency-brand-green);
}
.cpill--changes_requested {
  --pill: var(--agency-brand-red);
}
.cpill__dot {
  width: 6px;
  height: 6px;
  border-radius: 9999px;
  background: var(--pill);
}
</style>
