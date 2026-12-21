<script setup lang="ts">
/** The messaging matrix: personas down, selling points across, the level and the message line in each cell. No rationale, no source. */
import { computed, onMounted, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import type { ClientViewApi } from '../api'
import { colorVar } from '../format'
import { useSectionData } from '../useSectionData'
import type { CvMatrix, CvSectioned } from '../types'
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
} = useSectionData<CvSectioned<CvMatrix>>(() => props.api.matrix(props.market), {
  onGone: () => emit('gone'),
  onUnauthorized: () => emit('unauthorized'),
})
const data = computed(() => sec.value?.data ?? null)
onMounted(load)
watch(() => props.market, load)

const cells = computed(() => {
  const m = new Map<string, { level: 'priority' | 'support' | 'low'; line: string | null }>()
  for (const c of data.value?.cells ?? [])
    m.set(`${c.persona}|${c.usp}`, { level: c.level, line: c.message_line })
  return m
})

function cellOf(persona: string, usp: string) {
  return cells.value.get(`${persona}|${usp}`)
}

/** An answer (or its Undo) changes this section and the step bar above it: read both again (staging walk B4). */
function onAnswered(): void {
  void load(true)
  emit('answered')
}
</script>

<template>
  <SectionFrame :state="state" @retry="load">
    <div class="cv-main" data-test="cv-matrix">
      <h2 class="cv-title" data-test="cv-heading">{{ t('cv.matrix.heading') }}</h2>
      <StatePanel
        v-if="(data?.personas.length ?? 0) === 0 || (data?.usps.length ?? 0) === 0"
        icon="mdi-table"
        :title="t('cv.matrix.none')"
      />
      <div v-else class="cv-grid">
        <table>
          <thead>
            <tr>
              <th scope="col">{{ t('cv.matrix.persona') }}</th>
              <th v-for="u in data?.usps ?? []" :key="u.id" scope="col">
                <span class="cv-chip" :style="{ '--cv-chip': colorVar(u.color_key) }"
                  ><span class="cv-chip__dot"></span>{{ u.title }}</span
                >
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="p in data?.personas ?? []" :key="p.id">
              <th scope="row">
                <span class="cv-badge">{{ p.code }}</span> {{ p.title }}
              </th>
              <td v-for="u in data?.usps ?? []" :key="u.id" data-test="cv-matrix-cell">
                <div
                  v-if="cellOf(p.id, u.id)"
                  class="cv-cell"
                  :class="'cv-cell--' + cellOf(p.id, u.id)?.level"
                >
                  <span class="cv-cell__level">{{
                    t('cv.matrix.' + cellOf(p.id, u.id)?.level)
                  }}</span>
                  <span v-if="cellOf(p.id, u.id)?.line">{{ cellOf(p.id, u.id)?.line }}</span>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <SectionAnswer
        v-if="sec"
        :api="api"
        section="matrix"
        :market="market"
        :facts="sec.meta"
        @changed="onAnswered"
        @gone="emit('gone')"
        @unauthorized="emit('unauthorized')"
      />
    </div>
  </SectionFrame>
</template>
