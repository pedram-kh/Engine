<script setup lang="ts">
/**
 * PL-5.1 2.4 — the client's comments on one script, in the agency's own panel (blue, "Visible to the client"; the amber notes panel is
 * the internal one). It also reads every thread of the script once, so the hooks and lines that have open client comments can show a
 * mark (see `clientMarks.ts`), and lists those marks here as links to the block.
 */
import { CommentsBox, type CvThread } from '@catalyst/client-view'
import { useClientViewStrings } from '../client/useClientViewStrings'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import type { WaveScope } from '../api/strategy.api'
import { agencyCommentsApi } from '../client/agencyComments'
import { marksOf } from '../client/clientMarks'

const props = defineProps<{
  scope: WaveScope
  market: string
  creator: string
  script: string
  /** Block ref → label ("Hook A", "Line 3"), for the list of marks. */
  labels: Record<string, string>
}>()
const emit = defineEmits<{ marks: [marks: Record<string, number>] }>()

const { t } = useI18n()
useClientViewStrings()
const api = computed(() => agencyCommentsApi(props.scope))
const anchor = computed(() => ({
  kind: 'script' as const,
  market: props.market,
  creator: props.creator,
  script: props.script,
}))
const threads = ref<CvThread[]>([])
const counts = ref({ open: 0, resolved: 0 })

async function load(): Promise<void> {
  const a = api.value.actions
  if (a === undefined) return
  try {
    const out = await a.threads(anchor.value)
    threads.value = out.threads
    counts.value = out.counts
    emit('marks', marksOf(out.threads))
  } catch {
    // The marks are a help; without them the box itself still works.
  }
}
onMounted(load)

const marked = computed(() =>
  Object.entries(marksOf(threads.value)).map(([ref, n]) => ({
    ref,
    n,
    label: props.labels[ref] ?? t('app.strategy.client.markUnknown'),
  })),
)
function jump(ref: string): void {
  const el = document.querySelector<HTMLElement>(`[data-block-ref="${CSS.escape(ref)}"]`)
  el?.scrollIntoView({ block: 'center' })
  el?.focus({ preventScroll: true })
}
</script>

<template>
  <section class="scp" data-test="script-client-panel">
    <CommentsBox
      variant="agency"
      :api="api"
      :anchor="anchor"
      :counts="counts"
      copy-word="version"
      @changed="load"
    />
    <ul v-if="marked.length > 0" class="scp__marks" data-test="script-client-marks">
      <li v-for="m in marked" :key="m.ref">
        <button type="button" class="scp__mark" @click="jump(m.ref)">
          {{ t('app.strategy.client.markOpen', { label: m.label, count: m.n }, m.n) }}
        </button>
      </li>
    </ul>
  </section>
</template>

<style scoped>
.scp {
  display: flex;
  flex-direction: column;
  gap: 6px;
  margin: 0 0 12px;
}
.scp :deep(.cv-comments) {
  padding: 8px 12px;
  border-radius: 10px;
  border-width: 1px 1px 1px 4px;
  border-style: solid;
}
.scp__marks {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}
.scp__mark {
  padding: 2px 10px;
  border: 1px solid rgb(var(--v-theme-info));
  border-radius: 9999px;
  background: rgba(var(--v-theme-info), 0.18);
  color: rgb(var(--v-theme-info));
  font-size: 12px;
  cursor: pointer;
}
</style>
