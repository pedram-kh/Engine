<script setup lang="ts">
/**
 * PL-8 walk ruling R.6.15 (F15) — "Download N approved ads" on the batch, once its feedback is sent and while downloads are on (the
 * server's list says which ads). Nothing is drawn while the list is empty.
 */
import { useI18n } from 'vue-i18n'

import { adsApi } from '@/api/adsApi'
import { useDownloadQueue } from '@/ads/useDownloadQueue'

const props = defineProps<{ ads: readonly { id: string }[] }>()
const { t } = useI18n()
const { progress, running, failure, finished, run } = useDownloadQueue((id) => adsApi.download(id))
</script>

<template>
  <div v-if="props.ads.length > 0" class="approved" data-test="ads-approved">
    <v-btn
      variant="outlined"
      class="text-none"
      prepend-icon="mdi-download"
      :disabled="running"
      data-test="ads-approved-download"
      @click="run(props.ads.map((a) => a.id))"
      >{{ t('ads.sent.download', { count: props.ads.length }, props.ads.length) }}</v-btn
    >
    <p v-if="progress" class="approved__line" role="status" data-test="ads-approved-progress">
      {{
        finished
          ? t('ads.sent.downloaded', { count: progress.total }, progress.total)
          : t('ads.sent.downloading', { n: progress.done + 1, total: progress.total })
      }}
    </p>
    <p
      v-if="failure"
      class="text-error text-body-2 mb-0"
      role="alert"
      data-test="ads-approved-failure"
    >
      {{ t(failure) }}
    </p>
  </div>
</template>

<style scoped>
.approved {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 14px;
  margin: 0 0 20px;
}
.approved__line {
  margin: 0;
  font-size: 13px;
}
</style>
