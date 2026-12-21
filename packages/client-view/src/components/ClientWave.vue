<script setup lang="ts">
/**
 * The page of one shared wave, drawn the same for the brand's people and for the agency's preview: breadcrumb, the six-section strip,
 * the market switcher and the section. It asks the host's `api` for everything and keeps nothing: the header is read again on every
 * navigation and whenever the window comes back into focus, so sharing switched off while the page is open shows "no longer shared"
 * on the next request, never an error page.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { ClientViewError, type ClientViewApi } from '../api'
import { languageName } from '../format'
import { keptText } from '../intent'
import { SECTIONS, type CvHeader, type CvHeaderSection, type SectionKey } from '../types'
import ConceptsView from './ConceptsView.vue'
import CreatorsView from './CreatorsView.vue'
import MarketSwitcher from './MarketSwitcher.vue'
import MatrixView from './MatrixView.vue'
import PersonasView from './PersonasView.vue'
import SectionSlot from './SectionSlot.vue'
import SectionStrip from './SectionStrip.vue'
import StatePanel from './StatePanel.vue'
import UspsView from './UspsView.vue'

export interface WaveSelection {
  section: SectionKey | null
  market: string | null
  creator: string | null
  script: string | null
}

const props = defineProps<{ api: ClientViewApi; modelValue: WaveSelection }>()
const emit = defineEmits<{
  'update:modelValue': [selection: WaveSelection]
  home: []
  unauthorized: []
}>()
const { t, locale } = useI18n()

const header = ref<CvHeader | null>(null)
const phase = ref<'loading' | 'ready' | 'gone' | 'error'>('loading')
const wentAway = ref<string | null>(null)

async function loadHeader(): Promise<void> {
  try {
    header.value = await props.api.header()
    phase.value = 'ready'
  } catch (e) {
    if (e instanceof ClientViewError && e.status === 404) phase.value = 'gone'
    else if (e instanceof ClientViewError && e.status === 401) {
      phase.value = 'error'
      emit('unauthorized')
    } else if (phase.value !== 'ready') phase.value = 'error'
  }
}
function onFocus(): void {
  if (phase.value === 'ready') void loadHeader()
}
onMounted(() => {
  void loadHeader()
  window.addEventListener('focus', onFocus)
})
onBeforeUnmount(() => window.removeEventListener('focus', onFocus))

const markets = computed(() => header.value?.markets ?? [])
const marketId = computed<string | null>(() => {
  const want = props.modelValue.market
  return markets.value.find((m) => m.id === want)?.id ?? markets.value[0]?.id ?? null
})
const market = computed(() => markets.value.find((m) => m.id === marketId.value) ?? null)

const sections = computed<Record<SectionKey, CvHeaderSection | undefined>>(() => {
  const out = {} as Record<SectionKey, CvHeaderSection | undefined>
  const h = header.value
  if (h !== null) {
    out.usps = { section: 'usps', ...h.usps }
    for (const s of market.value?.sections ?? []) out[s.section] = s
  }
  return out
})
const section = computed<SectionKey>(() => {
  const want = props.modelValue.section
  if (want !== null && (SECTIONS as readonly string[]).includes(want)) return want
  return SECTIONS.find((k) => sections.value[k]?.shared === true) ?? 'usps'
})
const shared = computed(() => sections.value[section.value]?.shared === true)
const sectionKey = computed(
  () => `${section.value}:${section.value === 'usps' ? '' : (marketId.value ?? '')}`,
)
const onCreatorsPage = computed(() => section.value === 'creators' || section.value === 'scripts')

/** The concept a script's "Concept: …" asked for: the Concepts section brings its card into view once, then forgets it. */
const wantedConcept = ref<string | null>(null)
function openConcept(id: string): void {
  go({ section: 'concepts' })
  wantedConcept.value = id
}
function go(patch: Partial<WaveSelection>): void {
  wentAway.value = null
  wantedConcept.value = null
  emit('update:modelValue', {
    section: section.value,
    market: marketId.value,
    creator: null,
    script: null,
    ...patch,
  })
  void loadHeader()
}
async function onGone(): Promise<void> {
  wentAway.value = sectionKey.value
  await loadHeader()
}

const languagesText = computed(() => {
  const list = shownId.value === null ? [] : (languagesBySlot.value[shownId.value] ?? [])
  return onCreatorsPage.value && list.length > 0
    ? list.map((l) => languageName(l, locale.value)).join(' + ')
    : ''
})
const crumb = computed(() => t(`cv.section.${section.value}`))

// PL-6.1 walk (A5): changing section never shows a blank frame or a placeholder. The section that is on screen stays until the next one
// has finished loading (it loads out of sight in a `staged` slot), then the two swap once. A section already opened in this visit is
// kept hidden and shows at once; it is read again out of sight, and swapped in when that read is done.
interface Slot {
  id: number
  key: string
  section: SectionKey
  market: string | null
  settled: boolean
}
const MAX_CACHED = 8
const STAGE_TIMEOUT_MS = 20000
const slots = ref<Slot[]>([])
const shownId = ref<number | null>(null)
const languagesBySlot = ref<Record<number, string[]>>({})
let nextId = 1
let targetId = 0
let stageTimer: ReturnType<typeof setTimeout> | null = null

const bodyVisible = computed(() => phase.value === 'ready' && header.value !== null && shared.value)

function dropSlots(keep: (s: Slot) => boolean): void {
  slots.value = slots.value.filter(keep)
  const alive = new Set(slots.value.map((s) => s.id))
  languagesBySlot.value = Object.fromEntries(
    Object.entries(languagesBySlot.value).filter(([id]) => alive.has(Number(id))),
  )
}
function clearStageTimer(): void {
  if (stageTimer !== null) clearTimeout(stageTimer)
  stageTimer = null
}
function swapIn(id: number): void {
  clearStageTimer()
  const slot = slots.value.find((s) => s.id === id)
  if (slot === undefined) return
  slot.settled = true
  shownId.value = id
  // The copy it replaces (same section) and anything still loading go; other opened sections stay as the cache.
  dropSlots((s) => s.id === id || (s.settled && s.key !== slot.key))
  const cached = slots.value.filter((s) => s.id !== id)
  if (cached.length > MAX_CACHED) {
    const drop = new Set(cached.slice(0, cached.length - MAX_CACHED).map((s) => s.id))
    dropSlots((s) => !drop.has(s.id))
  }
}
function onSettled(id: number): void {
  const slot = slots.value.find((s) => s.id === id)
  if (slot === undefined) return
  if (id === targetId) swapIn(id)
  else slot.settled = true
}
function navigate(): void {
  // Anything still loading out of sight is stale now; what is on screen stays.
  dropSlots((s) => s.settled || s.id === shownId.value)
  const key = sectionKey.value
  const cached = [...slots.value].reverse().find((s) => s.settled && s.key === key)
  if (cached !== undefined) shownId.value = cached.id
  const slot: Slot = {
    id: nextId++,
    key,
    section: section.value,
    market: marketId.value,
    settled: false,
  }
  targetId = slot.id
  slots.value = [...slots.value, slot]
  if (shownId.value === null) shownId.value = slot.id
  clearStageTimer()
  const mine = slot.id
  stageTimer = setTimeout(() => {
    if (targetId === mine) swapIn(mine)
  }, STAGE_TIMEOUT_MS)
}
watch(
  // Picking another creator or script is not a section switch: the creators view reads `creator` and `script` live and changes in place.
  () => [bodyVisible.value, sectionKey.value],
  () => {
    if (!bodyVisible.value) {
      clearStageTimer()
      slots.value = []
      shownId.value = null
      targetId = 0
      languagesBySlot.value = {}
      return
    }
    navigate()
  },
  { immediate: true },
)
onBeforeUnmount(clearStageTimer)
function modeOf(s: Slot): 'shown' | 'staged' | 'cached' {
  return s.id === shownId.value ? 'shown' : s.settled ? 'cached' : 'staged'
}
function setLanguages(id: number, list: string[]): void {
  languagesBySlot.value = { ...languagesBySlot.value, [id]: list }
}
</script>

<template>
  <div class="cv-root" data-test="cv-wave">
    <div
      v-if="phase === 'loading'"
      class="cv-skeleton"
      role="status"
      :aria-label="t('cv.state.loading')"
      data-test="cv-loading"
    ></div>
    <StatePanel
      v-else-if="phase === 'gone'"
      icon="mdi-eye-off-outline"
      :title="t('cv.state.waveGoneTitle')"
      :body="t('cv.state.waveGoneBody')"
      data-test="cv-wave-gone"
    />
    <StatePanel
      v-else-if="phase === 'error' || header === null"
      icon="mdi-alert-circle-outline"
      :title="t('cv.state.error')"
      retry
      data-test="cv-wave-error"
      @retry="loadHeader"
    />
    <template v-else>
      <nav class="cv-crumbs" aria-label="Breadcrumb" data-test="cv-crumbs">
        <button type="button" data-test="cv-crumb-root" @click="emit('home')">
          {{ t('cv.crumb.root') }}
        </button>
        <span aria-hidden="true">/</span>
        <span data-test="cv-crumb-wave">{{ header.name }}</span>
        <span aria-hidden="true">/</span>
        <span aria-current="page" data-test="cv-crumb-section">{{ crumb }}</span>
      </nav>
      <SectionStrip :active="section" :sections="sections" @select="(s) => go({ section: s })" />
      <MarketSwitcher
        v-if="markets.length > 0"
        :markets="markets"
        :selected="marketId"
        :languages="languagesText"
        @select="(m) => go({ market: m })"
      />
      <StatePanel
        v-if="!shared && wentAway === sectionKey"
        icon="mdi-eye-off-outline"
        :title="t('cv.state.goneTitle')"
        :body="
          keptText.any()
            ? `${t('cv.state.goneBody')} ${t('cv.state.keptNote')}`
            : t('cv.state.goneBody')
        "
        data-test="cv-gone"
      />
      <StatePanel
        v-else-if="!shared"
        icon="mdi-lock-outline"
        :title="t('cv.state.notSharedTitle')"
        :body="t('cv.state.notSharedBody')"
        data-test="cv-not-shared"
      />
      <div v-else class="cv-section-body cv-section-body--slots" data-test="cv-section-body">
        <SectionSlot
          v-for="slot in slots"
          :key="slot.id"
          :mode="modeOf(slot)"
          @settled="onSettled(slot.id)"
        >
          <UspsView
            v-if="slot.section === 'usps'"
            :api="api"
            @answered="loadHeader"
            @gone="onGone"
            @unauthorized="emit('unauthorized')"
          />
          <template v-else-if="slot.market === null">
            <StatePanel icon="mdi-earth" :title="t('cv.state.noMarket')" />
          </template>
          <PersonasView
            v-else-if="slot.section === 'personas'"
            :api="api"
            :market="slot.market"
            @answered="loadHeader"
            @gone="onGone"
            @unauthorized="emit('unauthorized')"
          />
          <MatrixView
            v-else-if="slot.section === 'matrix'"
            :api="api"
            :market="slot.market"
            @answered="loadHeader"
            @gone="onGone"
            @unauthorized="emit('unauthorized')"
          />
          <ConceptsView
            v-else-if="slot.section === 'concepts'"
            :api="api"
            :market="slot.market"
            :market-name="markets.find((m) => m.id === slot.market)?.name ?? ''"
            :open="wantedConcept"
            :active="modeOf(slot) === 'shown'"
            @opened="wantedConcept = null"
            @answered="loadHeader"
            @gone="onGone"
            @unauthorized="emit('unauthorized')"
          />
          <CreatorsView
            v-else
            :api="api"
            :market="slot.market"
            :focus="slot.section === 'scripts' ? 'scripts' : 'creators'"
            :active="modeOf(slot) === 'shown'"
            :scripts-shared="sections.scripts?.shared === true"
            :creator="modelValue.creator"
            :script="modelValue.script"
            @select="(s) => go({ creator: s.creator, script: s.script })"
            @languages="(l) => setLanguages(slot.id, l)"
            @concept="openConcept"
            @answered="loadHeader"
            @gone="onGone"
            @unauthorized="emit('unauthorized')"
          />
        </SectionSlot>
      </div>
    </template>
  </div>
</template>
