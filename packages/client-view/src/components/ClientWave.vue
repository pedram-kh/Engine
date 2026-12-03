<script setup lang="ts">
/**
 * The page of one shared wave, drawn the same for the brand's people and for the agency's preview: breadcrumb, the six-section strip,
 * the market switcher and the section. It asks the host's `api` for everything and keeps nothing: the header is read again on every
 * navigation and whenever the window comes back into focus, so sharing switched off while the page is open shows "no longer shared"
 * on the next request, never an error page.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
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
const scriptLanguages = ref<string[]>([])
const reloadKey = ref(0)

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
const key = computed(
  () => `${section.value}:${section.value === 'usps' ? '' : (marketId.value ?? '')}`,
)
const onCreatorsPage = computed(() => section.value === 'creators' || section.value === 'scripts')

function go(patch: Partial<WaveSelection>): void {
  wentAway.value = null
  scriptLanguages.value = []
  reloadKey.value++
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
  wentAway.value = key.value
  await loadHeader()
}

const languagesText = computed(() =>
  onCreatorsPage.value && scriptLanguages.value.length > 0
    ? scriptLanguages.value.map((l) => languageName(l, locale.value)).join(' + ')
    : '',
)
watch(locale, () => (scriptLanguages.value = [...scriptLanguages.value]))
const crumb = computed(() => t(`cv.section.${section.value}`))

// PL-6.1 walk: changing section used to collapse the content and bring it back (the new section starts as a short skeleton). The
// box keeps the height of what was there until the new section has loaded, so nothing jumps. Not a PL-6.1 change in kind: this
// switch came with the shared view.
const body = ref<HTMLElement | null>(null)
const holdHeight = ref<number | null>(null)
let holdToken = 0
watch(
  () => [section.value, marketId.value, props.modelValue.creator, reloadKey.value],
  () => {
    const el = body.value
    if (el === null || el.offsetHeight === 0) return
    holdHeight.value = el.offsetHeight
    const mine = ++holdToken
    const started = Date.now()
    const check = (): void => {
      if (mine !== holdToken) return
      const loading = body.value?.querySelector('.cv-skeleton') ?? null
      if (loading === null && Date.now() - started > 150) {
        holdHeight.value = null
        return
      }
      if (Date.now() - started > 8000) {
        holdHeight.value = null
        return
      }
      requestAnimationFrame(check)
    }
    void nextTick(() => requestAnimationFrame(check))
  },
  { flush: 'pre' },
)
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
        v-if="!shared && wentAway === key"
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
      <div
        v-else
        ref="body"
        class="cv-section-body"
        :style="holdHeight === null ? undefined : { minHeight: `${holdHeight}px` }"
        data-test="cv-section-body"
      >
        <UspsView
          v-if="section === 'usps'"
          :key="`${key}:${reloadKey}`"
          :api="api"
          @gone="onGone"
          @unauthorized="emit('unauthorized')"
        />
        <template v-else-if="marketId === null">
          <StatePanel icon="mdi-earth" :title="t('cv.state.noMarket')" />
        </template>
        <PersonasView
          v-else-if="section === 'personas'"
          :key="`${key}:${reloadKey}`"
          :api="api"
          :market="marketId"
          @gone="onGone"
          @unauthorized="emit('unauthorized')"
        />
        <MatrixView
          v-else-if="section === 'matrix'"
          :key="`${key}:${reloadKey}`"
          :api="api"
          :market="marketId"
          @gone="onGone"
          @unauthorized="emit('unauthorized')"
        />
        <ConceptsView
          v-else-if="section === 'concepts'"
          :key="`${key}:${reloadKey}`"
          :api="api"
          :market="marketId"
          :market-name="market?.name ?? ''"
          @gone="onGone"
          @unauthorized="emit('unauthorized')"
        />
        <CreatorsView
          v-else
          :key="`creators:${marketId}:${reloadKey}`"
          :api="api"
          :market="marketId"
          :focus="section === 'scripts' ? 'scripts' : 'creators'"
          :scripts-shared="sections.scripts?.shared === true"
          :creator="modelValue.creator"
          :script="modelValue.script"
          @select="(s) => go({ creator: s.creator, script: s.script })"
          @languages="(l) => (scriptLanguages = l)"
          @gone="onGone"
          @unauthorized="emit('unauthorized')"
        />
      </div>
    </template>
  </div>
</template>
