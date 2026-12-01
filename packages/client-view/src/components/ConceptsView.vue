<script setup lang="ts">
import { onMounted, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import type { ClientViewApi } from '../api'
import { useSectionData } from '../useSectionData'
import type { CvConcepts } from '../types'
import ConceptCard from './ConceptCard.vue'
import SectionFrame from './SectionFrame.vue'
import StatePanel from './StatePanel.vue'

const props = defineProps<{ api: ClientViewApi; market: string; marketName: string }>()
const emit = defineEmits<{ gone: []; unauthorized: [] }>()
const { t } = useI18n()

const { state, data, load } = useSectionData<CvConcepts>(() => props.api.concepts(props.market), {
  onGone: () => emit('gone'),
  onUnauthorized: () => emit('unauthorized'),
})
onMounted(load)
watch(() => props.market, load)

/** The panel's row jumps to the card (comments are on each card, not in a side list). */
function jump(id: string): void {
  const card = document.querySelector<HTMLElement>(`[data-concept="${CSS.escape(id)}"]`)
  if (card === null) return
  card.scrollIntoView({ block: 'start', behavior: 'smooth' })
  card.focus({ preventScroll: true })
}
</script>

<template>
  <SectionFrame :state="state" @retry="load">
    <div class="cv-page cv-page--aside" data-test="cv-concepts">
      <div class="cv-main">
        <h2 class="cv-title" data-test="cv-heading">{{ t('cv.concepts.heading') }}</h2>
        <p class="cv-muted" data-test="cv-subtitle">
          {{ t('cv.concepts.subtitle', { market: marketName, count: data?.data.length ?? 0 }) }}
        </p>
        <StatePanel
          v-if="(data?.data.length ?? 0) === 0"
          icon="mdi-lightbulb-outline"
          :title="t('cv.concepts.none')"
        />
        <div v-else class="cv-concepts">
          <ConceptCard
            v-for="c in data?.data ?? []"
            :key="c.id"
            :api="api"
            :market="market"
            :concept="c"
            @unauthorized="emit('unauthorized')"
            @gone="emit('gone')"
            @changed="load(true)"
          />
        </div>
      </div>
      <aside v-if="(data?.data.length ?? 0) > 0" class="cv-aside">
        <section class="cv-panel" data-test="cv-overview">
          <h3 class="cv-panel__title">{{ t('cv.concepts.overview') }}</h3>
          <div class="cv-bar" aria-hidden="true">
            <span
              v-for="c in data?.data ?? []"
              :key="c.id"
              class="cv-bar__seg"
              :class="`cv-bar__seg--${c.status}`"
            ></span>
          </div>
          <p data-test="cv-overview-summary">
            {{
              t('cv.concepts.approvedSummary', {
                approved: data?.meta.approved ?? 0,
                count: data?.meta.total ?? 0,
              })
            }}
          </p>
          <ol class="cv-list">
            <li v-for="c in data?.data ?? []" :key="c.id" class="cv-list__item">
              <button
                type="button"
                class="cv-link-btn cv-list__name"
                data-test="cv-overview-jump"
                @click="jump(c.id)"
              >
                {{ c.number }}. {{ c.title }}
              </button>
              <span
                v-if="c.comments.open > 0"
                class="cv-pill cv-pill--amber"
                data-test="cv-overview-open"
                >{{ t('cv.comments.open', { count: c.comments.open }) }}</span
              >
              <span
                class="cv-status"
                :class="{
                  'cv-status--approved': c.status === 'approved',
                  'cv-status--changes': c.status === 'changes_requested',
                  'cv-status--awaiting': c.status === 'awaiting',
                }"
                >{{
                  c.status === 'approved'
                    ? t('cv.concepts.approved')
                    : c.status === 'changes_requested'
                      ? t('cv.concepts.changes')
                      : t('cv.concepts.awaiting')
                }}</span
              >
            </li>
          </ol>
        </section>
      </aside>
    </div>
  </SectionFrame>
</template>
