<script setup lang="ts">
/** Selling points: the audience title, then a card per point. Built from the portal's look and the agency page's structure with every internal part removed (no frame exists). */
import { computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'

import type { ClientViewApi } from '../api'
import { colorVar } from '../format'
import { useSectionData } from '../useSectionData'
import type { CvSectioned, CvUsps } from '../types'
import SectionAnswer from './SectionAnswer.vue'
import SectionFrame from './SectionFrame.vue'
import StatePanel from './StatePanel.vue'

const props = defineProps<{ api: ClientViewApi }>()
const emit = defineEmits<{ gone: []; unauthorized: []; answered: [] }>()
const { t } = useI18n()
const {
  state,
  data: sec,
  load,
} = useSectionData<CvSectioned<CvUsps>>(() => props.api.usps(), {
  onGone: () => emit('gone'),
  onUnauthorized: () => emit('unauthorized'),
})
const data = computed(() => sec.value?.data ?? null)
onMounted(load)

/** An answer (or its Undo) changes this section and the step bar above it: read both again (staging walk B4). */
function onAnswered(): void {
  void load(true)
  emit('answered')
}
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
      <SectionAnswer
        v-if="sec"
        :api="api"
        section="usps"
        :market="null"
        :facts="sec.meta"
        @changed="onAnswered"
        @gone="emit('gone')"
        @unauthorized="emit('unauthorized')"
      />
    </div>
  </SectionFrame>
</template>
