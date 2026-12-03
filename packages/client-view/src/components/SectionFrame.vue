<script setup lang="ts">
/** The four states every section shares: loading, a retryable error, "no longer shared" (a 404 on a page that was open), and the content. */
import { inject, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { keptText } from '../intent'
import type { LoadState } from '../useSectionData'
import { CV_SETTLE } from './slotKey'
import StatePanel from './StatePanel.vue'

const props = defineProps<{ state: LoadState }>()
const emit = defineEmits<{ retry: [] }>()
const { t } = useI18n()
// Tells the section slot it holds when the section has stopped loading, so the host can swap it in once.
const settle = inject(CV_SETTLE, null)
watch(
  () => props.state,
  (state) => {
    if (state !== 'loading') settle?.()
  },
  { immediate: true },
)
</script>

<template>
  <div
    v-if="state === 'loading'"
    class="cv-skeleton"
    role="status"
    :aria-label="t('cv.state.loading')"
    data-test="cv-loading"
  ></div>
  <StatePanel
    v-else-if="state === 'error'"
    icon="mdi-alert-circle-outline"
    :title="t('cv.state.error')"
    retry
    data-test="cv-error"
    @retry="emit('retry')"
  />
  <StatePanel
    v-else-if="state === 'gone'"
    icon="mdi-eye-off-outline"
    :title="t('cv.state.goneTitle')"
    :body="
      keptText.any()
        ? `${t('cv.state.goneBody')} ${t('cv.state.keptNote')}`
        : t('cv.state.goneBody')
    "
    data-test="cv-gone"
  />
  <slot v-else />
</template>
