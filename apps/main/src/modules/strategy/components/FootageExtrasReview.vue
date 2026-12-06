<script setup lang="ts">
/**
 * PL-6X.1 — "Extra files" in the agency's footage review, one group per script. Read and download only: no approve, no re-film.
 * Files can be opened once the creator has submitted (the server refuses before that, so the page says so instead of offering a button).
 */
import type { FootageExtraScript } from '@catalyst/api-client'
import { useI18n } from 'vue-i18n'

import type { WaveScope } from '../api/strategy.api'
import FootageExtraReviewItem from './FootageExtraReviewItem.vue'

defineProps<{
  scope: WaveScope
  slotId: string
  groups: FootageExtraScript[]
  submitted: boolean
}>()
const { t } = useI18n()
</script>

<template>
  <section class="fer" data-test="footage-extras">
    <h3 class="fer__title">{{ t('app.strategy.footage.extras.title') }}</h3>
    <p v-if="!submitted" class="fer__wait" data-test="footage-extras-wait">
      {{ t('app.strategy.footage.extras.afterSubmit') }}
    </p>
    <div
      v-for="g in groups"
      :key="g.id"
      class="fer__group"
      :data-test="`footage-extras-script-${g.script}`"
    >
      <h4 class="fer__script">
        {{ t('app.strategy.footage.extras.forScript', { n: g.script, count: g.extras.length }) }}
      </h4>
      <ul v-if="submitted" class="fer__list">
        <FootageExtraReviewItem
          v-for="(e, i) in g.extras"
          :key="e.id"
          :scope="scope"
          :slot-id="slotId"
          :item="e"
          :index="i + 1"
        />
      </ul>
    </div>
  </section>
</template>

<style scoped>
.fer {
  display: flex;
  flex-direction: column;
  gap: 10px;
  padding-top: 8px;
}
.fer__title {
  margin: 0;
  font-size: 16px;
  font-weight: 700;
}
.fer__script {
  margin: 0 0 6px;
  font-size: 14px;
  font-weight: 600;
}
.fer__wait {
  margin: 0;
  font-size: 13px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.fer__list {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin: 0;
  padding: 0;
}
</style>
