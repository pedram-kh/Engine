<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import type { ClientViewApi } from '../api'
import { useSectionData } from '../useSectionData'
import type { CvConcepts } from '../types'
import ConceptCard from './ConceptCard.vue'
import SectionFrame from './SectionFrame.vue'
import StatePanel from './StatePanel.vue'

const props = withDefaults(
  defineProps<{
    api: ClientViewApi
    market: string
    marketName: string
    /** The concept to bring into view (a script's "Concept: …"); null for none. */
    open?: string | null
    /** False while the section loads out of sight: nothing is scrolled to until it is on screen. */
    active?: boolean
  }>(),
  { open: null, active: true },
)
const emit = defineEmits<{ gone: []; unauthorized: []; answered: []; opened: [] }>()
const { t } = useI18n()

const { state, data, load } = useSectionData<CvConcepts>(() => props.api.concepts(props.market), {
  onGone: () => emit('gone'),
  onUnauthorized: () => emit('unauthorized'),
})
onMounted(load)
watch(() => props.market, load)

/**
 * Two columns that stack on their own (no gap under a short card). The cards are dealt 1 left, 2 right, 3 left, 4 right…, so the reading
 * order stays 1, 2, 3 left to right and top to bottom as far as the heights allow; below ~860 px of room it is one column in order.
 */
const grid = ref<HTMLElement | null>(null)
const wide = ref(true)
let watcher: ResizeObserver | null = null
onMounted(() => {
  if (typeof ResizeObserver === 'undefined') return
  watcher = new ResizeObserver((entries) => {
    const w = entries[0]?.contentRect.width ?? 0
    if (w > 0) wide.value = w >= 860
  })
  if (grid.value !== null) watcher.observe(grid.value)
})
watch(grid, (el, old) => {
  if (old) watcher?.unobserve(old)
  if (el) watcher?.observe(el)
})
onBeforeUnmount(() => watcher?.disconnect())
const columns = computed(() => {
  const all = data.value?.data ?? []
  return wide.value ? [all.filter((_, i) => i % 2 === 0), all.filter((_, i) => i % 2 === 1)] : [all]
})

/** The panel's row jumps to the card (comments are on each card, not in a side list). */
function jump(id: string): void {
  const card = document.querySelector<HTMLElement>(`[data-concept="${CSS.escape(id)}"]`)
  if (card === null) return
  card.scrollIntoView?.({ block: 'start', behavior: 'smooth' })
  card.focus({ preventScroll: true })
}

watch(
  [state, () => props.open, () => props.active],
  async ([s, id, on]) => {
    if (s !== 'ready' || id === null || !on) return
    await nextTick()
    jump(id)
    emit('opened')
  },
  { immediate: true },
)

/** An answer (or its Undo) changes this section and the step bar above it: read both again (staging walk B4). */
function onAnswered(): void {
  void load(true)
  emit('answered')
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
        <div v-else ref="grid" class="cv-concepts" data-test="cv-concepts-grid">
          <div v-for="(col, n) in columns" :key="n" class="cv-concepts__col">
            <ConceptCard
              v-for="c in col"
              :key="c.id"
              :api="api"
              :market="market"
              :concept="c"
              @unauthorized="emit('unauthorized')"
              @gone="emit('gone')"
              @changed="onAnswered"
            />
          </div>
        </div>
      </div>
      <aside v-if="(data?.data.length ?? 0) > 0" class="cv-aside cv-aside--summary">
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
          <p class="cv-muted" data-test="cv-overview-summary">
            {{
              t('cv.concepts.approvedSummary', {
                approved: data?.meta.approved ?? 0,
                count: data?.meta.total ?? 0,
              })
            }}
          </p>
          <ol class="cv-rows">
            <li v-for="c in data?.data ?? []" :key="c.id" class="cv-rows__item">
              <button
                type="button"
                class="cv-rows__name"
                :title="`${c.number}. ${c.title}`"
                data-test="cv-overview-jump"
                @click="jump(c.id)"
              >
                {{ c.number }}. {{ c.title }}
              </button>
              <span
                class="cv-rows__comments"
                :class="{ 'cv-rows__comments--has': c.comments.open > 0 }"
                :title="t('cv.comments.open', { count: c.comments.open })"
                data-test="cv-overview-open"
                ><span class="mdi mdi-comment-outline" aria-hidden="true"></span
                >{{ c.comments.open }}</span
              >
              <span
                class="cv-status cv-rows__status"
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
