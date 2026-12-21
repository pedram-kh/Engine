<script setup lang="ts">
/** Personas: a card per persona in its colour, the lists as sections, the angles as chips with their explanation. No frame exists. */
import { computed, onMounted, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import type { ClientViewApi } from '../api'
import { colorVar } from '../format'
import { useSectionData } from '../useSectionData'
import type { CvSectioned, CvPersona } from '../types'
import SectionAnswer from './SectionAnswer.vue'
import SectionFrame from './SectionFrame.vue'
import StatePanel from './StatePanel.vue'

const props = defineProps<{ api: ClientViewApi; market: string }>()
const emit = defineEmits<{ gone: []; unauthorized: []; answered: [] }>()
const { t } = useI18n()
const {
  state,
  data: sec,
  load,
} = useSectionData<CvSectioned<CvPersona[]>>(() => props.api.personas(props.market), {
  onGone: () => emit('gone'),
  onUnauthorized: () => emit('unauthorized'),
})
const data = computed(() => sec.value?.data ?? null)
onMounted(load)
watch(() => props.market, load)

const LISTS = ['drivers', 'goals', 'self_talk', 'barriers'] as const
const LABEL = {
  drivers: 'drivers',
  goals: 'goals',
  self_talk: 'selfTalk',
  barriers: 'barriers',
} as const

/** An answer (or its Undo) changes this section and the step bar above it: read both again (staging walk B4). */
function onAnswered(): void {
  void load(true)
  emit('answered')
}
</script>

<template>
  <SectionFrame :state="state" @retry="load">
    <div class="cv-main" data-test="cv-personas">
      <h2 class="cv-title" data-test="cv-heading">{{ t('cv.personas.heading') }}</h2>
      <StatePanel
        v-if="(data?.length ?? 0) === 0"
        icon="mdi-account-group-outline"
        :title="t('cv.personas.none')"
      />
      <article
        v-for="p in data ?? []"
        :key="p.id"
        class="cv-persona"
        :style="{ '--cv-chip': colorVar(p.color_key) }"
        data-test="cv-persona"
      >
        <header class="cv-main">
          <div class="cv-chips">
            <span class="cv-badge">{{ p.code }}</span>
          </div>
          <h3 class="cv-card__title">{{ p.title }}</h3>
          <p class="cv-muted">{{ p.name }}</p>
          <p v-if="p.summary">{{ p.summary }}</p>
        </header>
        <div v-if="p.core_job" class="cv-field">
          <span class="cv-field__label">{{ t('cv.personas.coreJob') }}</span>
          <p>{{ p.core_job }}</p>
        </div>
        <div v-if="p.need" class="cv-field">
          <span class="cv-field__label">{{ t('cv.personas.need') }}</span>
          <p>{{ p.need }}</p>
        </div>
        <div class="cv-persona__lists">
          <template v-for="key in LISTS" :key="key">
            <div v-if="p[key].length > 0" class="cv-persona__list" :data-list="key">
              <h4>{{ t(`cv.personas.${LABEL[key]}`) }}</h4>
              <ul>
                <li v-for="(item, i) in p[key]" :key="i">{{ item }}</li>
              </ul>
            </div>
          </template>
        </div>
        <div v-if="p.angles.length > 0" class="cv-field" data-test="cv-persona-angles">
          <span class="cv-field__label">{{ t('cv.personas.angles') }}</span>
          <ul class="cv-main">
            <li v-for="(a, i) in p.angles" :key="i" class="cv-angle">
              <span class="cv-chips"
                ><span class="cv-chip" :style="{ '--cv-chip': colorVar(a.color_key) }"
                  ><span class="cv-chip__dot"></span>{{ a.usp_title }}</span
                ></span
              >
              <p v-if="a.explanation" class="cv-muted">{{ a.explanation }}</p>
            </li>
          </ul>
        </div>
      </article>
      <SectionAnswer
        v-if="sec"
        :api="api"
        section="personas"
        :market="market"
        :facts="sec.meta"
        @changed="onAnswered"
        @gone="emit('gone')"
        @unauthorized="emit('unauthorized')"
      />
    </div>
  </SectionFrame>
</template>
