<script setup lang="ts">
/** PL-8 Session B (k, frame 16) — "Send your feedback?" with the counts; Send sends every decision and comment at once. */
import { useI18n } from 'vue-i18n'

import type { AdCounts } from '@/api/adsApi'

defineProps<{ counts: AdCounts; agency: string; sending: boolean; error: string | null }>()
const open = defineModel<boolean>({ required: true })
const emit = defineEmits<{ confirm: [] }>()
const { t } = useI18n()
</script>

<template>
  <v-dialog v-model="open" max-width="480">
    <v-card data-test="ads-submit-dialog">
      <v-card-title class="text-h6 pa-4 pb-1">{{ t('ads.submit.title') }}</v-card-title>
      <v-card-text class="pa-4">
        <p class="mb-3">{{ t('ads.submit.body', { agency }) }}</p>
        <div class="d-flex flex-wrap ga-2" data-test="ads-submit-counts">
          <span class="ads-pill ads-pill--ok">{{
            t('ads.count.approved', { count: counts.approved }, counts.approved)
          }}</span>
          <span class="ads-pill ads-pill--warn">{{
            t('ads.count.changes', { count: counts.changes_requested }, counts.changes_requested)
          }}</span>
        </div>
        <p
          v-if="error"
          class="text-error text-body-2 mt-3 mb-0"
          role="alert"
          data-test="ads-submit-error"
        >
          {{ t(error) }}
        </p>
      </v-card-text>
      <v-card-actions class="pa-4 pt-0">
        <v-spacer />
        <v-btn
          variant="text"
          class="text-none"
          data-test="ads-submit-cancel"
          @click="open = false"
          >{{ t('ads.cancel') }}</v-btn
        >
        <v-btn
          color="primary"
          variant="flat"
          class="text-none"
          :loading="sending"
          data-test="ads-submit-send"
          @click="emit('confirm')"
          >{{ t('ads.submit.send') }}</v-btn
        >
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
