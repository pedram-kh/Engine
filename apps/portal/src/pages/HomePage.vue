<script setup lang="ts">
/**
 * Home: the waves shared with this person, each with the six-section strip of its first market (done, in progress, locked,
 * active) and its markets. Nothing shared: the plain empty state. Read-only; the strip's tabs open the wave at that section.
 */
import {
  SectionStrip,
  formatDate,
  safeHref,
  registerClientViewMessages,
  type CvHeader,
  type CvHeaderSection,
  type SectionKey,
} from '@catalyst/client-view'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import { adsApi } from '@/api/adsApi'
import { homeApi, portalViewApi, type PortalHome } from '@/api/portalApi'
import { questionnaireApi, type QState } from '@/api/questionnaireApi'
import PortalShell from '@/components/PortalShell.vue'
import { session } from '@/stores/session'
import { refreshWaves, resetWaves, waves } from '@/stores/waves'

const { t, locale, mergeLocaleMessage } = useI18n()
const route = useRoute()
const router = useRouter()
const key = String(route.params['key'])
const person = computed(() => session.person)

const headers = ref<Record<string, CvHeader | null>>({})
/** The onboarding questionnaire, when the agency sent one; nothing is drawn while there is none. */
const questionnaire = ref<QState | null>(null)
/** PL-6X.2: "what needs you", read only when the questionnaire read above showed the brand's onboarding features are on. Null: today's page. */
const home = ref<PortalHome | null>(null)
/** PL-8 Session B (l): batches waiting for this brand's review, read only when the waves read said `X-Portal-Ads: review`. */
const adNeeds = ref<{ id: string; name: string; count: number }[]>([])
let generation = 0

async function load(): Promise<void> {
  const mine = ++generation
  const [, qs] = await Promise.all([refreshWaves(), questionnaireApi.load().catch(() => null)])
  if (mine !== generation) return
  questionnaire.value = qs !== null && qs.state !== 'unsent' ? qs : null
  // PL-6X.2: the waves read has just said whether the onboarding features are on (a header; see the session store). Only then is Home asked
  // for what needs this person: with the flag off nothing more is requested and today's page is drawn.
  home.value = session.onboarding === true ? await homeApi.load().catch(() => null) : null
  if (mine !== generation) return
  // PL-8 Session B (l): with ad review off nothing more is requested and nothing is drawn.
  adNeeds.value = session.adReview ? await loadAdNeeds() : []
  if (mine !== generation) return
  if (waves.state === 'signedOut') {
    session.person = null
    resetWaves()
    await router.replace({ name: 'sign-in', params: { key }, query: { ended: '1' } })
    return
  }
  const entries = await Promise.all(
    waves.list.map(
      async (w) =>
        [
          w.id,
          await portalViewApi(w.id)
            .header()
            .catch(() => null),
        ] as const,
    ),
  )
  if (mine === generation) headers.value = Object.fromEntries(entries)
}

/** A batch needs the person while its current sending has ads and no Submit; after a Submit, nothing until a new sending. */
async function loadAdNeeds(): Promise<{ id: string; name: string; count: number }[]> {
  const rows = await adsApi
    .batches()
    .then((b) => b.batches)
    .catch(() => [])
  const overviews = await Promise.all(rows.map((b) => adsApi.overview(b.id).catch(() => null)))
  return overviews.flatMap((o) =>
    // A to-do, not a total (R.5.21): the ads of the current sending, which wait for a decision.
    o !== null && !o.submitted && o.counts.items - o.counts.earlier > 0
      ? [{ id: o.batch.id, name: o.batch.name, count: o.counts.items - o.counts.earlier }]
      : [],
  )
}

/** The strip of a wave's first market, keyed by section, as the wave page draws it. */
function sectionsOf(id: string): Record<SectionKey, CvHeaderSection | undefined> | null {
  const h = headers.value[id]
  const m = h?.markets[0]
  if (h === undefined || h === null || m === undefined) return null
  const out = { usps: { section: 'usps', ...h.usps } } as Record<
    SectionKey,
    CvHeaderSection | undefined
  >
  for (const s of m.sections) out[s.section] = s
  return out
}

interface Need {
  key: string
  title: string
  /** The sub-line; none for a task whose title already says it all (the wave task). */
  body: string | null
  action: string
  go: () => void
}
/** PL-8X walk ruling R.X.11 (D): the first three "Review N ads" cards, and a line that shows the rest. */
const ADS_FIRST = 3
const allAds = ref(false)
const adsShown = computed(() => (allAds.value ? adNeeds.value : adNeeds.value.slice(0, ADS_FIRST)))
const needs = computed<Need[]>(() => {
  const h = home.value
  const out: Need[] = adsShown.value.map((b) => ({
    key: `ads-${b.id}`,
    title: t('ads.home.review', { count: b.count, batch: b.name }, b.count),
    body: null,
    action: t('home.needs.review'),
    go: () => void router.push({ name: 'ads-batch', params: { key, batch: b.id } }),
  }))
  if (h === null) return out
  const q = h.questionnaire
  if (q.state === 'open') {
    const ready = q.total > 0 && q.answered >= q.total
    out.push({
      key: 'questionnaire',
      title: ready ? t('home.needs.qCheck') : t('home.needs.qOpen'),
      body: t('q.home.progress', { done: q.answered, total: q.total }),
      action: t('q.home.continue'),
      go: () => void router.push({ name: 'questionnaire', params: { key } }),
    })
  }
  for (const r of h.requests) {
    out.push({
      key: `request-${r.id}`,
      title: t('home.needs.request', { title: r.title }),
      body: t('home.needs.requestBody'),
      action: t('home.needs.upload'),
      go: () => void router.push({ name: 'files', params: { key }, query: { request: r.id } }),
    })
  }
  for (const w of h.waves) {
    if (w.awaiting > 0)
      out.push({
        key: `wave-${w.id}`,
        // A task, and it reads as one: "Approve 3 items in <wave>" (the wave's own card stays in "Shared with you").
        title: t('home.needs.wave', { count: w.awaiting, wave: w.name }, w.awaiting),
        body: null,
        action: t('home.needs.review'),
        go: () => open(w.id),
      })
  }
  return out
})
const kickoff = computed(() => {
  const url = home.value?.kickoff_url ?? null
  return url !== null && url.startsWith('https://') ? safeHref(url) : null
})

const cards = computed(() => waves.list.map((w) => ({ w, sections: sectionsOf(w.id) })))

function open(wave: string, patch: { section?: SectionKey; market?: string } = {}): void {
  void router.push({ name: 'wave', params: { key, wave }, query: patch })
}
function when(iso: string | null): string {
  return iso === null ? '' : formatDate(iso, locale.value)
}

const target = { global: { mergeLocaleMessage } }
function onFocus(): void {
  void load()
}
onMounted(() => {
  void registerClientViewMessages(target, locale.value)
  void load()
  window.addEventListener('focus', onFocus)
})
onBeforeUnmount(() => {
  generation++
  window.removeEventListener('focus', onFocus)
})
watch(locale, (l) => void registerClientViewMessages(target, l))
</script>

<template>
  <PortalShell>
    <div v-if="person">
      <h1 class="text-h5 mb-2" data-test="home-heading">
        {{ t('home.heading', { name: person.name }) }}
      </h1>

      <section v-if="home || adNeeds.length > 0" class="home-needs" data-test="home-needs">
        <h2 class="text-subtitle-1 font-weight-medium mb-3">{{ t('home.needs.title') }}</h2>
        <template v-for="(n, i) in needs" :key="n.key">
          <article class="portal-wave" :data-test="`home-need-${n.key}`">
            <header class="portal-wave__head portal-wave__head--flat">
              <div>
                <h3 class="portal-wave__name">{{ n.title }}</h3>
                <p v-if="n.body !== null" class="portal-wave__meta">{{ n.body }}</p>
              </div>
              <v-btn variant="flat" color="primary" data-test="home-need-open" @click="n.go">{{
                n.action
              }}</v-btn>
            </header>
          </article>
          <button
            v-if="i === adsShown.length - 1 && adNeeds.length > adsShown.length"
            type="button"
            class="home-needs__all"
            data-test="home-needs-all"
            @click="allAds = true"
          >
            {{ t('home.needs.showAll', { n: adNeeds.length }) }}
          </button>
        </template>
        <article v-if="kickoff" class="portal-wave" data-test="home-kickoff">
          <header class="portal-wave__head portal-wave__head--flat">
            <div>
              <h3 class="portal-wave__name">{{ t('home.needs.kickoff') }}</h3>
              <p class="portal-wave__meta">{{ t('home.needs.kickoffBody') }}</p>
            </div>
            <v-btn
              variant="flat"
              color="primary"
              :href="kickoff"
              target="_blank"
              rel="noopener noreferrer"
              data-test="home-kickoff-open"
              >{{ t('home.needs.kickoffOpen') }}</v-btn
            >
          </header>
        </article>
        <section
          v-if="needs.length === 0 && !kickoff"
          class="portal-empty"
          data-test="home-needs-empty"
        >
          <p class="text-subtitle-1 mb-1">{{ t('home.needs.nothing') }}</p>
          <p class="text-body-2 text-medium-emphasis ma-0">{{ t('home.needs.nothingBody') }}</p>
        </section>
      </section>

      <section
        v-if="questionnaire && (home === null || questionnaire.state === 'submitted')"
        class="portal-wave"
        data-test="home-questionnaire"
      >
        <header class="portal-wave__head">
          <div>
            <h3 class="portal-wave__name">{{ t('q.home.title') }}</h3>
            <p class="portal-wave__meta" data-test="home-questionnaire-state">
              {{
                questionnaire.state === 'submitted'
                  ? t('q.home.submitted')
                  : t('q.home.progress', {
                      done: questionnaire.progress.answered,
                      total: questionnaire.progress.total,
                    })
              }}
            </p>
          </div>
          <v-btn
            variant="flat"
            color="primary"
            data-test="home-questionnaire-open"
            @click="router.push({ name: 'questionnaire', params: { key } })"
            >{{
              questionnaire.state === 'submitted' ? t('q.home.edit') : t('q.home.continue')
            }}</v-btn
          >
        </header>
      </section>

      <v-skeleton-loader
        v-if="waves.state === 'loading' || waves.state === 'idle'"
        type="card"
        data-test="home-loading"
      />
      <section v-else-if="waves.state === 'error'" class="portal-empty" data-test="home-error">
        <p class="text-subtitle-1 mb-3">{{ t('cv.state.error') }}</p>
        <v-btn variant="outlined" data-test="home-retry" @click="load">{{
          t('cv.state.retry')
        }}</v-btn>
      </section>
      <section v-else-if="waves.list.length === 0" class="portal-empty" data-test="home-empty">
        <p class="text-subtitle-1 mb-1">{{ t('home.empty') }}</p>
        <p class="text-body-2 text-medium-emphasis ma-0">{{ t('home.emptyBody') }}</p>
      </section>
      <section v-else data-test="home-waves">
        <h2 class="text-subtitle-1 font-weight-medium mb-3">{{ t('home.waves') }}</h2>
        <article
          v-for="{ w, sections } in cards"
          :key="w.id"
          class="portal-wave"
          :data-test="`home-wave-${w.id}`"
        >
          <header class="portal-wave__head">
            <div>
              <h3 class="portal-wave__name" data-test="home-wave-name">{{ w.name }}</h3>
              <p v-if="w.sharedAt" class="portal-wave__meta">
                {{ t('home.sharedOn', { date: when(w.sharedAt) }) }}
              </p>
            </div>
            <v-btn variant="flat" color="primary" data-test="home-wave-open" @click="open(w.id)">{{
              t('home.open')
            }}</v-btn>
          </header>
          <!-- the strip is drawn by the shared views, whose colours live under .cv-root: the same strip, the same state colours -->
          <div v-if="sections" class="cv-root portal-wave__strip">
            <SectionStrip
              :active="null"
              :sections="sections"
              data-test="home-wave-strip"
              @select="(s) => open(w.id, { section: s })"
            />
          </div>
          <p v-if="w.markets.length" class="portal-wave__meta" data-test="home-wave-markets">
            {{ t('home.markets', { names: w.markets.map((m) => m.name).join(', ') }) }}
          </p>
        </article>
      </section>
    </div>
  </PortalShell>
</template>

<style scoped>
.portal-empty {
  margin-top: 16px;
  padding: 32px 24px;
  border: 1px dashed rgb(var(--v-theme-outline));
  border-radius: var(--radius-xl, 10px);
}
.home-needs__all {
  display: block;
  margin: -4px 0 16px;
  padding: 8px 0;
  border: 0;
  background: none;
  font: inherit;
  font-size: 14px;
  color: rgb(var(--v-theme-primary));
  cursor: pointer;
}
.portal-wave {
  margin-bottom: 16px;
  padding: 20px 24px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: var(--radius-xl, 10px);
  background: rgb(var(--v-theme-surface));
}
.portal-wave__head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 16px;
  margin-bottom: 12px;
}
.portal-wave__head--flat {
  margin-bottom: 0;
  align-items: center;
}
.home-needs {
  margin-bottom: 24px;
}
.portal-wave__name {
  margin: 0;
  font-size: 18px;
  font-weight: 600;
  overflow-wrap: anywhere;
}
.portal-wave__meta {
  margin: 4px 0 0;
  font-size: 13px;
  color: rgb(var(--v-theme-on-surface-variant));
  overflow-wrap: anywhere;
}
</style>
