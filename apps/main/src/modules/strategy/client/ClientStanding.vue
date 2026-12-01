<script setup lang="ts">
/**
 * PL-5.1 2.1 — what the client answered, with WHO, on one agency item: the current answer in one line (status, date, the client
 * person's name or "Recorded on the client's behalf by <user>" with the reason and the optional name), and a "History" list that
 * keeps every answer, undone ones too. Every string is drawn as text.
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { whoLabel, type StandingRow } from './standing'

const props = defineProps<{
  /** The current answer (newest, not undone), or null when there is none. */
  current: StandingRow | null
  /** Reads every answer, newest first; called the first time History is opened. */
  loadHistory?: () => Promise<StandingRow[]>
  /** What the frozen copy is called here. */
  copyWord?: 'copy' | 'version'
}>()

const { t, locale } = useI18n()
const open = ref(false)
const loading = ref(false)
const failed = ref(false)
const rows = ref<StandingRow[] | null>(null)

const date = (iso: string): string =>
  new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium' }).format(new Date(iso))

function who(r: StandingRow): string {
  return whoLabel(r, t)
}

async function toggle(): Promise<void> {
  open.value = !open.value
  if (!open.value || props.loadHistory === undefined) return
  loading.value = true
  failed.value = false
  try {
    rows.value = await props.loadHistory()
  } catch {
    failed.value = true
  } finally {
    loading.value = false
  }
}
const shown = computed<StandingRow[]>(() => rows.value ?? (props.current ? [props.current] : []))
</script>

<template>
  <div class="standing" data-test="client-standing">
    <template v-if="current">
      <p class="standing__line" data-test="standing-line">
        <strong>{{ t(`app.strategy.standing.status.${current.status}`) }}</strong>
        · {{ date(current.at) }} · <span data-test="standing-who">{{ who(current) }}</span>
        <span v-if="current.copy !== null" class="standing__copy" data-test="standing-copy">{{
          t(`app.strategy.standing.${copyWord ?? 'copy'}`, { number: current.copy })
        }}</span>
      </p>
      <p v-if="current.by === 'agency' && current.behalfReason" class="standing__sub">
        {{ t('app.strategy.standing.reason', { reason: current.behalfReason }) }}
      </p>
      <p v-if="current.text" class="standing__text" data-test="standing-text">{{ current.text }}</p>
    </template>
    <p v-else class="standing__none" data-test="standing-none">
      {{ t('app.strategy.standing.none') }}
    </p>
    <button
      v-if="loadHistory"
      type="button"
      class="standing__toggle"
      :aria-expanded="open"
      data-test="standing-history-toggle"
      @click="toggle"
    >
      {{ open ? t('app.strategy.standing.hideHistory') : t('app.strategy.standing.history') }}
    </button>
    <div v-if="open" class="standing__history" data-test="standing-history">
      <p v-if="loading" role="status">{{ t('app.strategy.standing.loading') }}</p>
      <p v-else-if="failed" role="alert">{{ t('app.strategy.errors.loadFailed') }}</p>
      <ol v-else class="standing__list">
        <li v-for="r in shown" :key="r.id" data-test="standing-history-row">
          <strong>{{ t(`app.strategy.standing.status.${r.status}`) }}</strong>
          · {{ date(r.at) }} · {{ who(r) }}
          <span v-if="r.copy !== null" class="standing__copy">{{
            t(`app.strategy.standing.${copyWord ?? 'copy'}`, { number: r.copy })
          }}</span>
          <span v-if="r.by === 'agency' && r.behalfReason" class="standing__sub">
            {{ t('app.strategy.standing.reason', { reason: r.behalfReason }) }}</span
          >
          <span v-if="r.text" class="standing__text">{{ r.text }}</span>
        </li>
      </ol>
    </div>
  </div>
</template>

<style scoped>
.standing {
  display: flex;
  flex-direction: column;
  gap: 4px;
  font-size: 12px;
  line-height: 18px;
  min-width: 0;
}
.standing p {
  margin: 0;
  overflow-wrap: anywhere;
}
.standing__line {
  font-size: 13px;
}
.standing__sub,
.standing__none {
  color: rgb(var(--v-theme-on-surface-variant, var(--v-theme-on-surface)));
  opacity: 0.8;
}
.standing__text {
  white-space: pre-wrap;
  font-size: 13px;
}
.standing__copy {
  margin-left: 6px;
  padding: 0 6px;
  border-radius: 9999px;
  font-size: 11px;
  background: color-mix(in srgb, currentColor 10%, transparent);
}
.standing__toggle {
  align-self: flex-start;
  padding: 0;
  border: 0;
  background: none;
  color: rgb(var(--v-theme-primary));
  font: inherit;
  cursor: pointer;
  text-decoration: underline;
}
.standing__list {
  display: flex;
  flex-direction: column;
  gap: 6px;
  margin: 0;
  padding-left: 18px;
}
.standing__list li > span {
  display: block;
}
</style>
