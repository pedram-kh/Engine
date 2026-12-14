<script setup lang="ts">
/**
 * PL-9.2 — the AI draft of a translation beside the English, field by field (the two columns of frame 13:3457: the language code 10 / 700,
 * the second column behind a left border). What to look at stands as a plain sentence under the text it concerns: a number is missing,
 * check the on-screen line, accepting replaces AI text that is there. "The speaker's gender was not given" concerns every text, so it
 * stands once, on top. None of these stops the accepting (ruling D6). Nothing here says that a native speaker read it (ruling T5).
 */
import type { AiDraft, AiDraftContent, WaveScript } from '@catalyst/api-client'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { aiErrorMessage } from '../aiLogic'
import { charCount, translationPairs, type DraftPair } from '../scriptDraftLogic'
import AiCardShell from './AiCardShell.vue'

const props = defineProps<{
  draft: AiDraft
  heading: string
  language: string
  script: Pick<WaveScript, 'hooks' | 'lines'>
  busy: boolean
  approved: boolean
  save: (body: AiDraftContent) => Promise<void>
}>()
const emit = defineEmits<{ accept: []; throwAway: [] }>()
const { t, locale } = useI18n()

const pairs = computed(() => translationPairs(props.draft.content, props.script))
const has = (list: string[] | undefined, p: DraftPair): boolean => (list ?? []).includes(p.field)

function nameOf(p: DraftPair): string {
  if (p.what === 'line')
    return p.number === 0
      ? t('app.strategy.scripts.lines.script')
      : t('app.strategy.scripts.lines.line', { n: p.number })
  const what =
    p.what === 'audio'
      ? t('app.strategy.scripts.hooks.audio')
      : t('app.strategy.scripts.hooks.overlay')
  return p.letter === ''
    ? what
    : `${t('app.strategy.scripts.hooks.hook', { letter: p.letter })} · ${what}`
}
/** What there is to see about one text, as sentences. The first two stop the accepting. */
function marksOf(p: DraftPair): { key: string; text: string; stop: boolean }[] {
  const d = props.draft
  return [
    { key: 'place-taken', on: has(d.place_taken, p), text: t('app.strategy.ai.draft.placeTaken') },
    {
      key: 'too-long',
      on: has(d.too_long, p),
      text: t('app.strategy.validation.tooLong', { max: p.max }),
    },
    { key: 'has-code', on: has(d.has_code, p), text: t('app.strategy.ai.draft.hasCode') },
    {
      key: 'number-missing',
      on: has(d.number_missing, p),
      text: t('app.strategy.ai.draft.numberMissing'),
    },
    {
      key: 'check-on-screen',
      on: has(d.check_on_screen, p),
      text: t('app.strategy.ai.draft.checkOnScreen'),
    },
    {
      key: 'replaces',
      on: has(d.replaces, p) && p.text !== '',
      text: t('app.strategy.ai.draft.replaces'),
    },
  ]
    .filter((m) => m.on)
    .map(({ key, text }) => ({
      key,
      text,
      stop: key === 'place-taken' || key === 'too-long' || key === 'has-code',
    }))
}

// Changing it ------------------------------------------------------------------------------------------------
const editing = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)
const texts = ref<Record<string, string>>({})
function open(): void {
  texts.value = Object.fromEntries(pairs.value.map((p) => [p.field, p.text]))
  error.value = null
  editing.value = true
}
const now = (p: DraftPair): string => (texts.value[p.field] ?? '').trim()
const stops = (p: DraftPair): boolean =>
  charCount(now(p)) > p.max && (now(p) !== p.text || !has(props.draft.too_long, p))
function errorsOf(p: DraftPair): string[] {
  if (charCount(now(p)) > p.max) return [t('app.strategy.validation.tooLong', { max: p.max })]
  return has(props.draft.has_code, p) && now(p) === p.text
    ? [t('app.strategy.ai.draft.hasCode')]
    : []
}
async function send(body: AiDraftContent): Promise<void> {
  if (saving.value) return
  if (Object.keys(body).length === 0) {
    editing.value = false
    return
  }
  saving.value = true
  error.value = null
  try {
    await props.save(body)
    editing.value = false
  } catch (err) {
    error.value = aiErrorMessage(err, t, locale.value, 'translation')
  } finally {
    saving.value = false
  }
}
async function submit(): Promise<void> {
  if (pairs.value.some(stops)) return
  const body: AiDraftContent = {}
  for (const p of pairs.value) if (now(p) !== p.text) body[p.field] = now(p) === '' ? null : now(p)
  await send(body)
}
async function leaveOut(p: DraftPair): Promise<void> {
  await send({ [p.field]: null })
}
</script>

<template>
  <AiCardShell
    :draft="draft"
    :heading="heading"
    :busy="busy || saving"
    :approved="approved"
    :editing="editing"
    :saving="saving"
    :error="error"
    @accept="emit('accept')"
    @throw-away="emit('throwAway')"
    @edit="open"
    @cancel="editing = false"
    @submit="submit"
  >
    <template #chips>
      <p
        v-if="draft.speaker_not_said"
        class="ai-tr__mark ai-tr__mark--top"
        data-test="ai-speaker-not-said"
      >
        <v-icon icon="mdi-information-outline" size="14" aria-hidden="true" />
        {{ t('app.strategy.ai.draft.speakerNotSaid') }}
      </p>
    </template>

    <p class="ai-tr__hint">{{ t('app.strategy.ai.draft.partHint') }}</p>
    <div
      v-for="p in pairs"
      :key="p.field"
      class="ai-tr__row"
      data-test="ai-pair"
      :data-field="p.field"
    >
      <span class="ai-tr__name" data-test="ai-pair-name">{{ nameOf(p) }}</span>
      <div class="ai-tr__cols">
        <div class="ai-tr__col" lang="en">
          <span class="ai-tr__code">EN</span>
          <p class="ai-tr__text" data-test="ai-pair-english">{{ p.english }}</p>
        </div>
        <div class="ai-tr__col ai-tr__col--second">
          <span class="ai-tr__code">{{ language.toUpperCase() }}</span>
          <p v-if="p.text !== ''" class="ai-tr__text" :lang="language" data-test="ai-pair-text">
            {{ p.text }}
          </p>
          <p v-else class="ai-tr__text ai-tr__text--out" data-test="ai-pair-left-out">
            {{ t('app.strategy.ai.draft.leftOut') }}
          </p>
          <p
            v-for="m in marksOf(p)"
            :key="m.key"
            class="ai-tr__mark"
            :class="{ 'ai-tr__mark--stop': m.stop }"
            :data-test="`ai-mark-${m.key}`"
          >
            <v-icon
              :icon="m.key === 'replaces' ? 'mdi-swap-horizontal' : 'mdi-alert-outline'"
              size="14"
              aria-hidden="true"
            />
            {{ m.text }}
          </p>
          <v-btn
            v-if="has(draft.place_taken, p)"
            size="x-small"
            variant="outlined"
            class="ai-tr__out"
            :disabled="busy || saving"
            data-test="ai-pair-leave-out"
            @click="leaveOut(p)"
            >{{ t('app.strategy.ai.draft.clear') }}</v-btn
          >
        </div>
      </div>
    </div>

    <template #form>
      <div v-for="p in pairs" :key="p.field" class="ai-tr__row">
        <span class="ai-tr__name">{{ nameOf(p) }}</span>
        <div class="ai-tr__cols">
          <div class="ai-tr__col" lang="en">
            <span class="ai-tr__code">EN</span>
            <p class="ai-tr__text">{{ p.english }}</p>
          </div>
          <div class="ai-tr__col ai-tr__col--second">
            <v-textarea
              v-model="texts[p.field]"
              :label="language.toUpperCase()"
              :aria-label="`${nameOf(p)} (${language.toUpperCase()})`"
              :lang="language"
              variant="outlined"
              density="compact"
              rows="1"
              auto-grow
              :counter="p.max"
              hide-details="auto"
              :error-messages="errorsOf(p)"
              :data-test="`ai-field-${p.field}`"
            />
          </div>
        </div>
      </div>
    </template>
  </AiCardShell>
</template>

<style scoped>
.ai-tr__hint {
  margin: 0;
  font-size: 12px;
  line-height: 17px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.ai-tr__row {
  display: flex;
  gap: 12px;
  min-width: 0;
  padding-top: 12px;
  border-top: 1px solid rgb(var(--v-theme-border-color));
}
.ai-tr__name {
  flex: 0 0 112px;
  font-size: 12px;
  font-weight: 500;
  line-height: 19px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.ai-tr__cols {
  display: flex;
  flex: 1 1 0;
  gap: 10px;
  min-width: 0;
}
.ai-tr__col {
  display: flex;
  flex: 1 1 0;
  flex-direction: column;
  gap: 3px;
  min-width: 0;
}
.ai-tr__col--second {
  padding-left: 10px;
  border-left: 1px solid rgb(var(--v-theme-border-color));
}
.ai-tr__code {
  font-size: 10px;
  font-weight: 700;
  line-height: normal;
  color: rgb(var(--v-theme-text-tertiary));
}
.ai-tr__text {
  margin: 0;
  font-size: 13px;
  line-height: 19px;
  color: rgb(var(--v-theme-on-surface));
  white-space: pre-line;
  overflow-wrap: anywhere;
}
.ai-tr__text--out {
  color: rgb(var(--v-theme-text-tertiary));
}
.ai-tr__mark {
  display: flex;
  align-items: flex-start;
  gap: 6px;
  margin: 2px 0 0;
  font-size: 12px;
  line-height: 17px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.ai-tr__mark .v-icon {
  flex: none;
  margin-top: 1px;
  color: var(--agency-brand-amber);
}
.ai-tr__mark--stop {
  font-weight: 600;
  color: rgb(var(--v-theme-warning-text));
}
.ai-tr__mark--top {
  margin: 0;
  font-size: 13px;
}
.ai-tr__out {
  align-self: flex-start;
  margin-top: 4px;
  text-transform: none;
  letter-spacing: normal;
}
/* A laptop: the two languages keep their width, the name stands above them. */
@container (max-width: 420px) {
  .ai-tr__row {
    flex-direction: column;
    gap: 6px;
  }
  .ai-tr__name,
  .ai-tr__cols {
    flex: none;
  }
}
</style>
