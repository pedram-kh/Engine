<script setup lang="ts">
/**
 * The onboarding questionnaire (frames P04a to P04j): the list of sections on the left, one section (or "Check your answers", or "Thanks") on
 * the right. The step is in the address, so Back works and a reload comes back to the same place. Nothing is sent while the brand has no
 * questionnaire: the page then shows the neutral "not available" note.
 */
import { registerClientViewMessages } from '@catalyst/client-view'
import { computed, onBeforeUnmount, onMounted, provide, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import '@/styles/questionnaire.css'
import PortalShell from '@/components/PortalShell.vue'
import ConflictDialog from '@/questionnaire/ConflictDialog.vue'
import Rail from '@/questionnaire/Rail.vue'
import ReviewView from '@/questionnaire/ReviewView.vue'
import SaveStatus from '@/questionnaire/SaveStatus.vue'
import SectionView from '@/questionnaire/SectionView.vue'
import ThanksView from '@/questionnaire/ThanksView.vue'
import { SECTIONS, type SectionKey } from '@/questionnaire/definition'
import { QUESTIONNAIRE_KEY, useQuestionnaire } from '@/questionnaire/useQuestionnaire'
import { session, setOnboarding } from '@/stores/session'
import { resetWaves } from '@/stores/waves'

const { t, locale, mergeLocaleMessage } = useI18n()
const route = useRoute()
const router = useRouter()
const key = String(route.params['key'])
const qn = useQuestionnaire()
provide(QUESTIONNAIRE_KEY, qn)

type Step = SectionKey | 'review' | 'thanks'
const step = computed<Step | null>(() => {
  const s = route.params['section']
  if (typeof s !== 'string' || s === '') return null
  return s === 'review' || s === 'thanks' || (SECTIONS as readonly string[]).includes(s)
    ? (s as Step)
    : null
})
const index = computed(() =>
  step.value !== null ? (SECTIONS as readonly string[]).indexOf(step.value) : -1,
)
const submitted = computed(() => qn.state?.state === 'submitted')

function go(next: Step, replace = false): void {
  void router[replace ? 'replace' : 'push']({
    name: 'questionnaire',
    params: { key, section: next },
  })
}
async function move(next: SectionKey | 'review' | 'team'): Promise<void> {
  await qn.flushAll()
  if (next === 'team') {
    await router.push({ name: 'team', params: { key } })
    return
  }
  go(next)
}
async function signedOut(): Promise<void> {
  session.person = null
  resetWaves()
  await router.replace({ name: 'sign-in', params: { key }, query: { ended: '1' } })
}

/** Without a step in the address: where the person left off (the first open section), "Thanks" when already submitted. */
function land(): void {
  if (step.value !== null || qn.state === null) return
  go(submitted.value ? 'thanks' : qn.firstOpenSection(), true)
}

const target = { global: { mergeLocaleMessage } }
onMounted(async () => {
  void registerClientViewMessages(target, locale.value)
  await qn.load()
  if (qn.missing) return
  // A questionnaire the server hands out means the onboarding features are on for this brand (Team tab, "Shared with your team" card).
  if (qn.state !== null) setOnboarding(true)
  land()
  window.addEventListener('beforeunload', onLeave)
})
function onLeave(): void {
  void qn.flushAll()
}
onBeforeUnmount(() => {
  window.removeEventListener('beforeunload', onLeave)
  void qn.flushAll().finally(() => qn.dispose())
})
watch(locale, (l) => void registerClientViewMessages(target, l))
watch(step, (s) => {
  if (s === null) land()
  if (typeof window !== 'undefined') window.scrollTo({ top: 0 })
})

const heading = computed(() =>
  step.value === 'review'
    ? t('q.review.title')
    : step.value === 'thanks'
      ? ''
      : step.value !== null
        ? t(`cv.q.section.${step.value}.title`)
        : '',
)
const intro = computed(() =>
  step.value === 'review'
    ? t('q.review.intro')
    : step.value !== null && step.value !== 'thanks'
      ? t(`cv.q.section.${step.value}.intro`)
      : '',
)
const others = computed(() => (index.value >= 0 ? qn.othersIn(SECTIONS[index.value]!) : []))
const nextStep = computed<SectionKey | 'review'>(() => SECTIONS[index.value + 1] ?? 'review')
const prevStep = computed<SectionKey | null>(() =>
  index.value > 0 ? SECTIONS[index.value - 1]! : null,
)
const nextName = computed(() =>
  nextStep.value === 'review' ? '' : t(`cv.q.section.${nextStep.value}.title`),
)
const showMore = computed(() => qn.state?.state === 'submitted' && step.value !== 'thanks')
</script>

<template>
  <PortalShell>
    <v-skeleton-loader v-if="qn.loading" type="article" data-test="q-loading" />
    <section v-else-if="qn.missing" class="qn-empty" data-test="q-unavailable">
      <p class="text-subtitle-1 mb-1">{{ t('q.unavailable') }}</p>
      <v-btn
        variant="text"
        data-test="q-home"
        @click="router.push({ name: 'home', params: { key } })"
        >{{ t('q.backHome') }}</v-btn
      >
    </section>
    <section v-else-if="qn.loadFailed" class="qn-empty" data-test="q-error">
      <p class="text-subtitle-1 mb-3">{{ t('cv.state.error') }}</p>
      <v-btn variant="outlined" data-test="q-retry" @click="qn.load()">{{
        t('cv.state.retry')
      }}</v-btn>
    </section>
    <div
      v-else-if="qn.state && step"
      class="qn-page"
      :class="{ 'qn-page--thanks': step === 'thanks' }"
      data-test="q-page"
    >
      <header v-if="step !== 'thanks'" class="qn-page__top" data-test="q-top">
        <h1 class="qn-page__heading" data-test="q-heading">
          {{ t('q.pageHeading', { brand: session.person?.brandName ?? '' }) }}
        </h1>
        <p class="qn-page__promise" data-test="q-promise">{{ t('q.promise') }}</p>
      </header>
      <aside v-if="step !== 'thanks'" class="qn-page__side">
        <div class="qn-page__rail">
          <Rail :active="step" @go="move" />
        </div>
        <div class="qn-page__shared" data-test="q-shared">
          <p class="qn-page__shared-title">{{ t('q.shared.title') }}</p>
          <p class="qn-page__shared-body">{{ t('q.shared.body') }}</p>
          <v-btn variant="outlined" size="small" data-test="q-shared-open" @click="move('team')">{{
            t('q.shared.open')
          }}</v-btn>
        </div>
      </aside>
      <div class="qn-page__main">
        <ThanksView
          v-if="step === 'thanks'"
          @edit="go('business')"
          @home="router.push({ name: 'home', params: { key } })"
        />
        <template v-else>
          <header class="qn-page__head">
            <div>
              <p v-if="index >= 0" class="qn-page__kicker">
                {{ t('q.step', { n: index + 1, total: SECTIONS.length }) }}
              </p>
              <h2 class="qn-page__title" data-test="q-title">{{ heading }}</h2>
              <p class="qn-page__intro">{{ intro }}</p>
              <p v-if="others.length" class="qn-hint" data-test="q-also">
                {{ t('q.also', { names: others.join(', ') }) }}
              </p>
            </div>
            <SaveStatus />
          </header>
          <p v-if="showMore" class="qn-page__banner" data-test="q-after-banner">
            {{ t('q.afterSubmit') }}
          </p>

          <ReviewView
            v-if="step === 'review'"
            @edit="move"
            @submitted="go('thanks')"
            @unauthorized="signedOut"
          />
          <template v-else>
            <SectionView :key="step" :section="step" @unauthorized="signedOut" />
            <footer class="qn-page__foot">
              <v-btn
                v-if="prevStep"
                variant="outlined"
                prepend-icon="mdi-arrow-left"
                data-test="q-back"
                @click="move(prevStep)"
                >{{ t('q.back') }}</v-btn
              >
              <v-btn
                color="primary"
                variant="flat"
                append-icon="mdi-arrow-right"
                data-test="q-next"
                @click="move(nextStep)"
                >{{
                  nextStep === 'review' ? t('q.toReview') : t('q.nextNamed', { name: nextName })
                }}</v-btn
              >
            </footer>
          </template>
        </template>
      </div>
    </div>
    <ConflictDialog />
  </PortalShell>
</template>

<style scoped>
.qn-empty {
  margin-top: 16px;
  padding: 32px 24px;
  border: 1px dashed rgb(var(--v-theme-outline));
  border-radius: var(--radius-xl, 10px);
}
.qn-page {
  display: grid;
  grid-template-columns: 280px minmax(0, 1fr);
  gap: 48px;
  align-items: start;
}
.qn-page__top {
  grid-column: 1 / -1;
}
.qn-page__heading {
  margin: 0;
  font-size: 28px;
  line-height: 36px;
}
.qn-page__promise {
  margin: 4px 0 0;
  color: rgb(var(--v-theme-on-surface-variant));
}
.qn-page--thanks {
  grid-template-columns: minmax(0, 1fr);
}
.qn-page__side {
  position: sticky;
  top: 16px;
  display: grid;
  gap: 16px;
}
.qn-page__shared {
  padding: 16px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 12px;
  background: rgb(var(--v-theme-surface));
}
.qn-page__shared-title {
  margin: 0 0 4px;
  font-size: 14px;
  font-weight: 600;
}
.qn-page__shared-body {
  margin: 0 0 12px;
  font-size: 13px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.qn-page__rail {
  /* The frames (P04a to P04i) draw the rail as a card of its own. */
  padding: 20px 16px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 12px;
  background: rgb(var(--v-theme-surface));
}
.qn-page__main {
  /* ... and the section as a card as wide as the page. */
  padding: 24px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 12px;
  background: rgb(var(--v-theme-surface));
}
.qn-page__head {
  display: flex;
  justify-content: space-between;
  gap: 16px;
  margin-bottom: 24px;
}
.qn-page__kicker {
  margin: 0 0 4px;
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: rgb(var(--v-theme-text-tertiary));
}
.qn-page__title {
  margin: 0;
  font-size: 24px;
  line-height: 32px;
}
.qn-page__intro {
  margin: 4px 0 0;
  color: rgb(var(--v-theme-on-surface-variant));
}
.qn-page__banner {
  margin: 0 0 16px;
  padding: 10px 12px;
  border: 1px solid rgb(var(--v-theme-outline));
  border-radius: 8px;
  font-size: 13px;
}
.qn-page__foot {
  display: flex;
  justify-content: flex-end;
  gap: 12px;
  margin-top: 32px;
  padding-top: 16px;
  border-top: 1px solid rgb(var(--v-theme-border-color));
}
@media (max-width: 900px) {
  .qn-page__main {
    padding: 16px;
  }
  .qn-page {
    /* minmax(0, ...): a plain 1fr is "auto" wide at least, so the rail's one long row of sections pushed the whole page wider than the phone. */
    grid-template-columns: minmax(0, 1fr);
    gap: 16px;
  }
  .qn-page__side {
    position: static;
    min-width: 0;
  }
  .qn-page__rail {
    min-width: 0;
  }
}
</style>
