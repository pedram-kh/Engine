<script setup lang="ts">
/**
 * PL-9.1 — the AI drafts of one section, in a box of their own beside the real work (ruling Q3: nothing becomes a USP or a cell before a
 * person accepted it). It shows a run that is going, why a run gave nothing, and the drafts nobody has decided on: one by one or several
 * together. Accepting several is all or nothing, as on the server.
 *
 * The box draws nothing when there is nothing to say, and it is only mounted while `features.ai` is on.
 *
 * PL-9.2: a page with a draft of another shape (a concept, a script, a translation) gives its own card in the slot `draft`. A script and a
 * translation have one draft at a time, so there is nothing to choose among.
 */
import {
  ApiError,
  type AiDraft,
  type AiDraftContent,
  type StrategyLimits,
} from '@catalyst/api-client'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { aiErrorMessage, askedText, closedReason, offersToBegin, reasonText } from '../aiLogic'
import type { AiDrafts } from '../composables/useAiDrafts'
import AiDraftCard from './AiDraftCard.vue'
import AiDraftMatrix from './AiDraftMatrix.vue'
import AiRunning from './AiRunning.vue'

interface UspRef {
  id: string
  title: string
  color_key: string
}
interface PersonaRef {
  id: string
  code: string
  title: string
}

const props = defineProps<{
  ai: AiDrafts
  /** The USPs and the matrix: how long a text may be. The other cards bring their own. */
  limits?: StrategyLimits
  /** The matrix only: the rows and columns the drafts belong to. */
  usps?: UspRef[]
  personas?: PersonaRef[]
  /** The matrix only: nothing is filled in this market yet, so the box offers to begin (frame 13:1845). */
  offer?: string | null
}>()

const emit = defineEmits<{
  /** Something became real (`became` of each): the page reads its own data again. */
  accepted: [drafts: AiDraft[]]
  ask: []
  /** Accepting was refused because somebody wrote there meanwhile: the page reads its own data again, so that their text is seen. */
  stale: []
}>()

const { t, locale } = useI18n()
const ai = props.ai
const matrix = ai.kind === 'matrix'
/** One draft at a time, accepted or thrown away as a whole. */
const single = ai.kind === 'scripts' || ai.kind === 'translation'
const closed = computed(() => closedReason(ai))

const drafts = computed(() => ai.drafts.value)
const personaOf = computed(() => new Map((props.personas ?? []).map((p) => [p.id, p] as const)))

function placeOf(d: AiDraft): string | null {
  const p = d.persona === null ? undefined : personaOf.value.get(d.persona)
  return p === undefined ? null : `${p.code} · ${p.title}`
}

// Choosing several -------------------------------------------------------------------------------------------
const chosen = ref<string[]>([])
watch(drafts, (now) => {
  const ids = new Set(now.map((d) => d.id))
  chosen.value = chosen.value.filter((id) => ids.has(id))
})
const all = computed(() => drafts.value.length > 0 && chosen.value.length === drafts.value.length)
const anyChosen = (wrong: (d: AiDraft) => boolean): boolean =>
  drafts.value.some((d) => chosen.value.includes(d.id) && wrong(d))
const chosenTooLong = computed(() => anyChosen((d) => d.too_long.length > 0))
const chosenHasCode = computed(() => anyChosen((d) => d.has_code.length > 0))
function choose(id: string, on: boolean): void {
  chosen.value = on ? [...chosen.value, id] : chosen.value.filter((x) => x !== id)
}
function chooseAll(on: boolean): void {
  chosen.value = on ? drafts.value.map((d) => d.id) : []
}

// Deciding ---------------------------------------------------------------------------------------------------
const busy = ref(false)
const error = ref<string | null>(null)
const confirming = ref(false)

async function decide(what: 'accept' | 'throwAway', ids: string[]): Promise<void> {
  if (ids.length === 0 || busy.value) return
  busy.value = true
  error.value = null
  try {
    if (what === 'accept') emit('accepted', await ai.accept(ids))
    else await ai.throwAway(ids)
  } catch (err) {
    error.value = aiErrorMessage(err, t, locale.value, ai.kind)
    // Somebody else may have decided, or a cell was filled: show what stands now, under the reason.
    await ai.refresh()
    if (err instanceof ApiError && err.code === 'ai.place_taken') {
      emit('stale')
      // The draft names the places and says the same sentence: once is enough.
      if (drafts.value.some((d) => (d.place_taken ?? []).length > 0)) error.value = null
    }
  } finally {
    busy.value = false
  }
}
async function throwChosen(): Promise<void> {
  confirming.value = false
  await decide('throwAway', [...chosen.value])
}
/** What every card gets, in a list, in the table of the matrix and in the slot of a page. `approved`: nothing can be accepted here. */
function cardOf(d: AiDraft) {
  return {
    draft: d,
    place: placeOf(d),
    selected: chosen.value.includes(d.id),
    busy: busy.value,
    approved: closed.value !== null,
    save: saver(d.id),
    onSelect: (on: boolean) => choose(d.id, on),
    onAccept: () => void decide('accept', [d.id]),
    onThrowAway: () => void decide('throwAway', [d.id]),
  }
}
function saver(id: string): (body: AiDraftContent) => Promise<void> {
  return (body) => ai.edit(id, body)
}

const failure = computed(() =>
  ai.failure.value === null ? null : reasonText(ai.failure.value.reason, t, locale.value, ai.kind),
)
const changedTitle = computed(() => {
  if (ai.kind === 'usps') return t('app.strategy.ai.changed.usps')
  if (ai.kind === 'matrix') return t('app.strategy.ai.changed.matrix')
  if (ai.kind === 'concepts') return t('app.strategy.ai.changed.concepts')
  return ai.kind === 'scripts'
    ? t('app.strategy.ai.changed.scripts')
    : t('app.strategy.ai.changed.translation')
})
const asked = computed(() =>
  ai.run.value === null || ai.run.value.state !== 'done'
    ? null
    : askedText(ai.run.value, t, locale.value),
)
const changedHidden = ref(false)
watch(
  () => [ai.changedSince.value, ai.run.value?.id],
  () => {
    changedHidden.value = false
  },
)
const showOffer = computed(() => typeof props.offer === 'string' && offersToBegin(ai))
const visible = computed(
  () =>
    ai.failedLoad.value ||
    ai.going.value ||
    failure.value !== null ||
    error.value !== null ||
    drafts.value.length > 0 ||
    showOffer.value,
)
</script>

<template>
  <section
    v-if="visible"
    class="ai-box"
    :aria-label="t('app.strategy.ai.label')"
    data-test="ai-box"
  >
    <div v-if="ai.failedLoad.value" class="ai-line ai-line--error" data-test="ai-load-failed">
      <span class="ai-line__text">{{ t('app.strategy.ai.loadFailed') }}</span>
      <v-btn size="small" variant="outlined" data-test="ai-retry" @click="ai.refresh">
        {{ t('app.strategy.matrix.retry') }}
      </v-btn>
    </div>

    <AiRunning v-if="ai.going.value && ai.run.value" :run="ai.run.value" />

    <div v-if="failure" class="ai-line ai-line--warn" role="alert" data-test="ai-failure">
      <v-icon icon="mdi-alert-outline" size="18" aria-hidden="true" />
      <span class="ai-line__text">{{ failure }}</span>
      <v-btn size="small" variant="text" data-test="ai-failure-close" @click="ai.dismissFailure">
        {{ t('app.strategy.close') }}
      </v-btn>
    </div>

    <div v-if="showOffer" class="ai-offer" data-test="ai-offer">
      <span class="ai-offer__icon"
        ><v-icon icon="mdi-creation-outline" size="26" aria-hidden="true"
      /></span>
      <h3 class="ai-offer__title">{{ t('app.strategy.ai.offer.title') }}</h3>
      <p class="ai-offer__text">{{ t('app.strategy.ai.offer.body', { market: offer ?? '' }) }}</p>
      <v-btn
        color="primary"
        variant="flat"
        class="ai-offer__btn"
        prepend-icon="mdi-creation-outline"
        data-test="ai-offer-ask"
        @click="emit('ask')"
      >
        {{ t('app.strategy.ai.button') }}
      </v-btn>
      <p class="ai-offer__checks">
        <span
          ><v-icon icon="mdi-check" size="13" aria-hidden="true" />
          {{ t('app.strategy.ai.offer.usps') }}</span
        >
        <span
          ><v-icon icon="mdi-check" size="13" aria-hidden="true" />
          {{ t('app.strategy.ai.offer.personas') }}</span
        >
      </p>
    </div>

    <template v-if="drafts.length > 0">
      <header class="ai-box__head">
        <span class="ai-box__tile"
          ><v-icon icon="mdi-creation-outline" size="18" aria-hidden="true"
        /></span>
        <div class="ai-box__names">
          <h3 class="ai-box__title" data-test="ai-box-title">{{ t('app.strategy.ai.label') }}</h3>
          <p class="ai-box__sub" data-test="ai-box-sub">
            {{ t('app.strategy.ai.hidden') }} {{ asked }}
          </p>
        </div>
      </header>

      <div
        v-if="ai.changedSince.value && !changedHidden"
        class="ai-changed"
        data-test="ai-changed-since"
      >
        <v-icon icon="mdi-alert-outline" size="18" aria-hidden="true" />
        <div class="ai-changed__body">
          <p class="ai-changed__title">
            {{ changedTitle }}
          </p>
          <p class="ai-changed__text">{{ t('app.strategy.ai.changed.body') }}</p>
          <div class="ai-changed__actions">
            <v-btn
              size="small"
              color="primary"
              variant="flat"
              prepend-icon="mdi-refresh"
              :disabled="ai.going.value || closed !== null"
              data-test="ai-ask-again"
              @click="emit('ask')"
            >
              {{ t('app.strategy.ai.changed.again') }}
            </v-btn>
            <v-btn
              size="small"
              variant="outlined"
              data-test="ai-changed-close"
              @click="changedHidden = true"
            >
              {{ t('app.strategy.ai.changed.dismiss') }}
            </v-btn>
          </div>
        </div>
      </div>

      <p v-if="ai.approved.value" class="ai-note ai-note--warn" data-test="ai-approved">
        <v-icon icon="mdi-lock-outline" size="14" aria-hidden="true" />
        {{ reasonText('section_approved', t, locale) }}
      </p>
      <p v-else-if="closed !== null" class="ai-note ai-note--warn" data-test="ai-closed">
        <v-icon icon="mdi-lock-outline" size="14" aria-hidden="true" />
        {{ reasonText(closed, t, locale, ai.kind) }}
      </p>
      <p v-else-if="ai.clientSees.value" class="ai-note ai-note--warn" data-test="ai-client-sees">
        <v-icon icon="mdi-eye-outline" size="14" aria-hidden="true" />
        {{ t('app.strategy.ai.clientSees') }}
      </p>
      <p v-if="matrix" class="ai-note" data-test="ai-adds-angle">
        <v-icon icon="mdi-information-outline" size="14" aria-hidden="true" />
        {{ t('app.strategy.ai.addsAngle') }}
      </p>

      <div v-if="!single" class="ai-bulk" data-test="ai-bulk">
        <v-checkbox
          :model-value="all"
          :indeterminate="chosen.length > 0 && !all"
          :label="t('app.strategy.ai.bulk.all')"
          :disabled="busy"
          density="compact"
          color="primary"
          hide-details
          class="ai-bulk__all"
          data-test="ai-choose-all"
          @update:model-value="(v) => chooseAll(v === true)"
        />
        <span v-if="chosen.length > 0" class="ai-bulk__count" data-test="ai-chosen">{{
          t('app.strategy.ai.bulk.chosen', { count: chosen.length })
        }}</span>
        <span v-if="chosenTooLong" class="ai-bulk__long" data-test="ai-chosen-too-long">{{
          t('app.strategy.ai.bulk.tooLong')
        }}</span>
        <span v-if="chosenHasCode" class="ai-bulk__long" data-test="ai-chosen-has-code">{{
          t('app.strategy.ai.bulk.hasCode')
        }}</span>
        <span class="ai-bulk__space" />
        <v-btn
          size="small"
          variant="outlined"
          :disabled="chosen.length === 0 || busy"
          data-test="ai-throw-chosen"
          @click="confirming = true"
        >
          {{ t('app.strategy.ai.bulk.throwAway') }}
        </v-btn>
        <v-btn
          size="small"
          color="primary"
          variant="flat"
          :loading="busy"
          :disabled="chosen.length === 0 || chosenTooLong || chosenHasCode || closed !== null"
          data-test="ai-accept-chosen"
          @click="decide('accept', [...chosen])"
        >
          {{ t('app.strategy.ai.bulk.accept') }}
        </v-btn>
      </div>
    </template>

    <p v-if="error" class="ai-line ai-line--error" role="alert" data-test="ai-error">
      <span class="ai-line__text">{{ error }}</span>
    </p>

    <AiDraftMatrix
      v-if="matrix && limits && drafts.length > 0"
      v-slot="{ draft }"
      :usps="usps ?? []"
      :personas="personas ?? []"
      :drafts="drafts"
    >
      <AiDraftCard v-bind="cardOf(draft)" :limits="limits" compact />
    </AiDraftMatrix>
    <div
      v-else-if="drafts.length > 0"
      class="ai-grid"
      :class="{ 'ai-grid--wide': ai.kind === 'concepts', 'ai-grid--one': single }"
    >
      <slot v-for="d in drafts" :key="d.id" name="draft" :card="cardOf(d)">
        <AiDraftCard v-if="limits" v-bind="cardOf(d)" :limits="limits" />
      </slot>
    </div>

    <v-dialog v-model="confirming" max-width="440" data-test="ai-throw-dialog">
      <v-card>
        <v-card-title class="text-h6 text-wrap pt-4 px-6">{{
          t('app.strategy.ai.bulk.confirmTitle')
        }}</v-card-title>
        <v-card-text class="px-6">{{
          t('app.strategy.ai.bulk.confirmBody', { count: chosen.length })
        }}</v-card-text>
        <v-card-actions class="px-6 pb-4">
          <v-spacer />
          <v-btn variant="text" data-test="ai-throw-cancel" @click="confirming = false">{{
            t('app.strategy.cancel')
          }}</v-btn>
          <v-btn color="error" variant="flat" data-test="ai-throw-confirm" @click="throwChosen">{{
            t('app.strategy.ai.bulk.throwAway')
          }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </section>
</template>

<style scoped>
/*
 * The box is the agent bar of frame 13:1579 (violet border, radius 10, violet tint, a 32 tile with a spark of 18, title 14 / 600, line 12)
 * grown to hold the drafts. The offer is frame 13:1847 (dashed border, padding 40 / 20, gap 14, a tile with padding 12 and a spark of 26,
 * title 17 / 600, text 13 / 19 at most 320 wide, button 14 / 600, checks 12); the amber box is frame 13:1921 (padding 14, gap 12, radius
 * 10, amber 10 % fill and 40 % border, title 14 / 600, text 13 / 19).
 */
.ai-box {
  --ai: var(--agency-brand-violet);
  display: flex;
  flex-direction: column;
  gap: 16px;
  min-width: 0;
  padding: 18px;
  border: 1px solid color-mix(in srgb, var(--ai) 40%, transparent);
  border-radius: 10px;
  background: color-mix(in srgb, var(--ai) 7%, transparent);
}
.ai-box__head {
  display: flex;
  align-items: center;
  gap: 12px;
}
.ai-box__tile {
  display: inline-flex;
  flex: none;
  align-items: center;
  justify-content: center;
  width: 32px;
  height: 32px;
  border-radius: 8px;
  color: var(--ai);
  background: color-mix(in srgb, var(--ai) 20%, transparent);
}
.ai-box__names {
  min-width: 0;
}
.ai-box__title {
  margin: 0;
  font-size: 14px;
  font-weight: 600;
  line-height: normal;
  color: rgb(var(--v-theme-on-surface));
}
.ai-box__sub {
  margin: 2px 0 0;
  font-size: 12px;
  line-height: normal;
  color: rgb(var(--v-theme-on-surface-variant));
}
.ai-line {
  display: flex;
  align-items: center;
  gap: 12px;
  margin: 0;
  font-size: 13px;
  line-height: 19px;
  color: rgb(var(--v-theme-on-surface));
}
.ai-line__text {
  flex: 1 1 auto;
  min-width: 0;
}
.ai-line--warn .v-icon {
  color: var(--agency-brand-amber);
}
.ai-line--error .ai-line__text {
  color: rgb(var(--v-theme-error));
}
.ai-note {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: 13px;
  line-height: 19px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.ai-note--warn {
  font-weight: 600;
  color: rgb(var(--v-theme-on-surface));
}
.ai-note--warn .v-icon {
  color: var(--agency-brand-amber);
}
.ai-changed {
  --amber: var(--agency-brand-amber);
  display: flex;
  align-items: flex-start;
  gap: 12px;
  padding: 14px;
  border: 1px solid color-mix(in srgb, var(--amber) 40%, transparent);
  border-radius: 10px;
  background: color-mix(in srgb, var(--amber) 10%, transparent);
}
.ai-changed > .v-icon {
  color: var(--amber);
}
.ai-changed__body {
  display: flex;
  flex-direction: column;
  gap: 4px;
}
.ai-changed__title {
  margin: 0;
  font-size: 14px;
  font-weight: 600;
  line-height: normal;
  color: rgb(var(--v-theme-warning-text));
}
.ai-changed__text {
  margin: 0;
  font-size: 13px;
  line-height: 19px;
  color: rgb(var(--v-theme-on-surface));
}
.ai-changed__actions {
  display: flex;
  gap: 8px;
  padding-top: 6px;
}
.ai-offer {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 14px;
  padding: 28px 20px;
  border: 1px dashed rgb(var(--v-theme-border-color));
  border-radius: 10px;
  text-align: center;
}
.ai-offer__icon {
  display: inline-flex;
  padding: 12px;
  border-radius: 12px;
  color: var(--ai);
  background: color-mix(in srgb, var(--ai) 20%, transparent);
}
.ai-offer__title {
  margin: 0;
  font-size: 17px;
  font-weight: 600;
  line-height: normal;
  color: rgb(var(--v-theme-on-surface));
}
.ai-offer__text {
  max-width: 320px;
  margin: 0;
  font-size: 13px;
  line-height: 19px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.ai-offer__btn {
  font-size: 14px;
  font-weight: 600;
  letter-spacing: normal;
  text-transform: none;
}
.ai-offer__checks {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 6px 20px;
  margin: 0;
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.ai-offer__checks .v-icon {
  color: var(--agency-brand-green);
}
.ai-bulk {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 12px;
}
.ai-bulk__all {
  flex: none;
}
.ai-bulk__space {
  flex: 1 1 auto;
}
.ai-bulk__count,
.ai-bulk__long {
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.ai-bulk__long {
  color: rgb(var(--v-theme-warning-text));
}
.ai-box :deep(.v-btn) {
  text-transform: none;
  letter-spacing: normal;
}
.ai-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 290px), 1fr));
  gap: 16px;
  align-items: start;
}
/* Concepts are as wide as the real ones beside them (444 in frame 13:4598); a script or a translation takes the whole width. */
.ai-grid--wide {
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 400px), 1fr));
}
.ai-grid--one {
  grid-template-columns: minmax(0, 1fr);
}
</style>
