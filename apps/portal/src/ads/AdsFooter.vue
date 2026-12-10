<script setup lang="ts">
/**
 * PL-8 Session B (frames 12, 14, 15, 16 footer) — the batch's progress and Submit: "<n> of <total> ads reviewed", the bar and its
 * percent, the counts, the line saying feedback goes in one go, and "Submit feedback to <agency>". Submit opens the dialog; it is open
 * only once every ad of the current sending has a decision (RQ7). After a Submit the footer says so and offers nothing.
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import type { AdOverview } from '@/api/adsApi'
import { percent, reviewedCount } from '@/ads/adFormat'
import SubmitDialog from '@/ads/SubmitDialog.vue'

const props = defineProps<{ overview: AdOverview; submitting: boolean; error: string | null }>()
const emit = defineEmits<{ submit: [] }>()
const { t } = useI18n()

const open = ref(false)
const c = computed(() => props.overview.counts)
const agency = computed(() => props.overview.batch.from.name ?? t('ads.yourAgency'))

function confirm(): void {
  emit('submit')
}
defineExpose({ close: () => (open.value = false) })
</script>

<template>
  <footer class="ads-footer" data-test="ads-footer">
    <div class="ads-footer__progress">
      <div class="ads-footer__line">
        <span data-test="ads-footer-reviewed">{{
          t('ads.footer.reviewed', { n: reviewedCount(c), total: c.items })
        }}</span>
        <span class="ads-footer__pct">{{ percent(c) }}%</span>
      </div>
      <div
        class="ads-footer__bar"
        role="progressbar"
        :aria-valuenow="percent(c)"
        aria-valuemin="0"
        aria-valuemax="100"
      >
        <span :style="{ width: `${percent(c)}%` }" />
      </div>
    </div>
    <div class="ads-footer__pills" data-test="ads-footer-counts">
      <span class="ads-pill ads-pill--ok">{{
        t('ads.count.approved', { count: c.approved }, c.approved)
      }}</span>
      <span class="ads-pill ads-pill--warn">{{
        t('ads.count.changes', { count: c.changes_requested }, c.changes_requested)
      }}</span>
      <span class="ads-pill">{{
        t('ads.count.notReviewed', { count: c.not_reviewed }, c.not_reviewed)
      }}</span>
    </div>
    <div class="ads-footer__act">
      <template v-if="overview.submitted">
        <span class="ads-footer__hint" data-test="ads-footer-sent">{{ t('ads.footer.sent') }}</span>
      </template>
      <template v-else>
        <span class="ads-footer__hint">{{ t('ads.footer.hint') }}</span>
        <v-btn
          color="primary"
          variant="flat"
          class="text-none"
          prepend-icon="mdi-send-outline"
          :disabled="!overview.can_submit"
          data-test="ads-submit-open"
          @click="open = true"
          >{{ t('ads.footer.submit', { agency }) }}</v-btn
        >
      </template>
    </div>
    <SubmitDialog
      v-model="open"
      :counts="c"
      :agency="agency"
      :sending="submitting"
      :error="error"
      @confirm="confirm"
    />
  </footer>
</template>

<style scoped>
.ads-footer {
  position: sticky;
  bottom: 0;
  z-index: 5;
  display: flex;
  align-items: center;
  gap: 16px;
  flex-wrap: wrap;
  margin-top: 24px;
  padding: 14px 20px;
  border-top: 1px solid rgb(var(--v-theme-border-color));
  background: rgb(var(--v-theme-surface-variant));
}
.ads-footer__progress {
  width: 240px;
}
.ads-footer__line {
  display: flex;
  justify-content: space-between;
  font-size: 13px;
}
.ads-footer__pct {
  font-size: 11px;
  color: rgb(var(--v-theme-text-tertiary));
}
.ads-footer__bar {
  display: block;
  height: 4px;
  margin-top: 6px;
  border-radius: 2px;
  background: rgba(var(--v-theme-on-surface), 0.12);
  overflow: hidden;
}
.ads-footer__bar span {
  display: block;
  height: 100%;
  background: rgb(var(--v-theme-primary));
}
.ads-footer__pills {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
}
.ads-footer__act {
  display: flex;
  align-items: center;
  gap: 16px;
  margin-left: auto;
}
.ads-footer__hint {
  max-width: 260px;
  text-align: right;
  font-size: 12px;
  color: rgb(var(--v-theme-text-tertiary));
}
@media (max-width: 760px) {
  .ads-footer {
    padding: 10px 12px;
    gap: 8px;
  }
  .ads-footer__progress {
    flex: 1 1 auto;
    width: auto;
  }
  .ads-footer__pills,
  .ads-footer__hint {
    display: none;
  }
  .ads-footer__act {
    margin-left: 0;
  }
}
</style>
