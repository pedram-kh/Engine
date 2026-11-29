<script setup lang="ts">
/**
 * PL-3.3 fix 1 — the client's answer on a version as a coloured badge: Approved (green), Changes requested (amber), or Waiting (grey,
 * the version was sent and nobody has recorded an answer). Plain text only.
 */
import type { ScriptStatus } from '@catalyst/api-client'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps<{
  kind: Extract<ScriptStatus, 'approved' | 'changes_requested'> | 'waiting'
}>()
const { t } = useI18n()
const label = computed(() =>
  props.kind === 'waiting'
    ? t('app.strategy.scripts.review.badge.waiting')
    : t(`app.strategy.scripts.review.status.${props.kind}`),
)
</script>

<template>
  <span class="dbadge" :class="`dbadge--${kind}`" :data-kind="kind">{{ label }}</span>
</template>

<style scoped>
.dbadge {
  display: inline-flex;
  align-items: center;
  padding: 1px 8px;
  border-radius: 9999px;
  font-size: 12px;
  font-weight: 600;
  line-height: 18px;
  background: rgba(var(--v-theme-on-surface-variant), 0.16);
  color: rgb(var(--v-theme-on-surface-variant));
}
.dbadge--approved {
  background: rgba(var(--v-theme-success), 0.16);
  color: rgb(var(--v-theme-success));
}
.dbadge--changes_requested {
  background: rgba(var(--v-theme-warning), 0.16);
  color: rgb(var(--v-theme-warning));
}
</style>
