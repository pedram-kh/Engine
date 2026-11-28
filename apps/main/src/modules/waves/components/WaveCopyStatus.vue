<script setup lang="ts">
/**
 * PL-3.3 — "Copied from <wave>" and the state of the picture copy, on the new wave's strategy page.
 *
 * The wave is usable throughout: this is a line above the work, never a lock. While the pictures copy the line says how far it is and is
 * read again every few seconds; when some pictures failed it says how many and offers Retry, which re-queues only those.
 *
 * The server reports the copy as counts (total, done, failed), not per picture, so the pending and failed pictures are shown as
 * counts here, not as a mark on each tile (reported to Pedram as a server gap).
 */
import type { WaveCopyProgress } from '@catalyst/api-client'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { strategyApi } from '@/modules/strategy/api/strategy.api'

const props = defineProps<{
  agencyId: string
  brandId: string
  waveId: string
  /** The name of the wave this one was copied from. */
  from: string
  /** Seconds between reads while pictures are still copying. */
  pollMs?: number
}>()

const emit = defineEmits<{
  /** Fired when the number of finished pictures changes, so a page showing concepts can read them again. */
  progressed: []
}>()

const { t } = useI18n()
const progress = ref<WaveCopyProgress | null>(null)
const retrying = ref(false)
const failedLoad = ref(false)
let timer: ReturnType<typeof setTimeout> | null = null
let gone = false

const scope = computed(() => ({
  agencyId: props.agencyId,
  brandId: props.brandId,
  waveId: props.waveId,
}))
const copying = computed(
  () => progress.value !== null && ['queued', 'running'].includes(progress.value.state),
)
// Zero-or-one lists: the lines are drawn from these, never a `v-if`.
const copyingItems = computed(() => (copying.value ? [1] : []))
const failedItems = computed(() =>
  progress.value !== null && !copying.value && progress.value.images_failed > 0 ? [1] : [],
)

function apply(next: WaveCopyProgress | null): void {
  if (progress.value?.images_done !== next?.images_done) emit('progressed')
  progress.value = next
}

async function read(): Promise<void> {
  try {
    apply((await strategyApi.copyProgress(scope.value)).data)
    failedLoad.value = false
  } catch {
    failedLoad.value = true
  }
  if (!gone && copying.value) timer = setTimeout(read, props.pollMs ?? 3000)
}

async function retry(): Promise<void> {
  retrying.value = true
  try {
    apply((await strategyApi.copyRetry(scope.value)).data)
  } catch {
    failedLoad.value = true
  } finally {
    retrying.value = false
  }
  if (timer !== null) clearTimeout(timer)
  if (!gone && copying.value) timer = setTimeout(read, props.pollMs ?? 3000)
}

onMounted(read)
onBeforeUnmount(() => {
  gone = true
  if (timer !== null) clearTimeout(timer)
})
</script>

<template>
  <div class="copied" data-test="wave-copied">
    <span class="copied__from" data-test="wave-copied-from">
      <v-icon icon="mdi-content-copy" size="14" aria-hidden="true" />
      {{ t('app.waves.copy.copiedFrom', { name: from }) }}
    </span>
    <span
      v-for="n in copyingItems"
      :key="`c${n}`"
      class="copied__state"
      role="status"
      data-test="wave-copy-progress"
    >
      <v-progress-circular indeterminate size="14" width="2" aria-hidden="true" />
      {{
        t('app.waves.copy.status.copying', {
          done: progress?.images_done ?? 0,
          total: progress?.images_total ?? 0,
        })
      }}
    </span>
    <span
      v-for="n in failedItems"
      :key="`f${n}`"
      class="copied__state copied__state--failed"
      data-test="wave-copy-failed-line"
    >
      <v-icon icon="mdi-alert-outline" size="14" aria-hidden="true" />
      {{ t('app.waves.copy.status.failed', { count: progress?.images_failed ?? 0 }) }}
      <v-btn
        size="x-small"
        variant="outlined"
        :loading="retrying"
        data-test="wave-copy-retry"
        @click="retry"
      >
        {{ t('app.waves.copy.status.retry') }}
      </v-btn>
    </span>
  </div>
</template>

<style scoped>
.copied {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px 16px;
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.copied__from,
.copied__state {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}
.copied__state--failed {
  color: rgb(var(--v-theme-warning));
}
</style>
