<script setup lang="ts">
/** Selling points: the audience title, then a card per point. Built from the portal's look and the agency page's structure with every internal part removed (no frame exists). */
import { onMounted } from 'vue'
import { useI18n } from 'vue-i18n'

import type { ClientViewApi } from '../api'
import { colorVar } from '../format'
import { useSectionData } from '../useSectionData'
import type { CvUsps } from '../types'
import SectionFrame from './SectionFrame.vue'
import StatePanel from './StatePanel.vue'

const props = defineProps<{ api: ClientViewApi }>()
const emit = defineEmits<{ gone: []; unauthorized: [] }>()
const { t } = useI18n()
const { state, data, load } = useSectionData<CvUsps>(() => props.api.usps(), {
  onGone: () => emit('gone'),
  onUnauthorized: () => emit('unauthorized'),
})
onMounted(load)
</script>

<template>
  <SectionFrame :state="state" @retry="load">
    <div class="cv-main" data-test="cv-usps">
      <h2 class="cv-title" data-test="cv-heading">{{ t('cv.usps.heading') }}</h2>
      <p v-if="data?.audience_title" class="cv-muted" data-test="cv-audience">
        {{ t('cv.usps.audience') }}: {{ data.audience_title }}
      </p>
      <StatePanel
        v-if="(data?.usps.length ?? 0) === 0"
        icon="mdi-star-outline"
        :title="t('cv.usps.none')"
      />
      <ul v-else class="cv-cards">
        <li
          v-for="u in data?.usps ?? []"
          :key="u.id"
          class="cv-card"
          :style="{ '--cv-chip': colorVar(u.color_key) }"
          data-test="cv-usp"
        >
          <h3 class="cv-card__title">{{ u.title }}</h3>
          <p v-if="u.explainer" class="cv-muted">{{ u.explainer }}</p>
        </li>
      </ul>
    </div>
  </SectionFrame>
</template>
