<script setup lang="ts">
/**
 * PL-9.1 — one AI draft: a USP, or a cell of the matrix. It can be changed in place, accepted or thrown away. Every text comes from a
 * model and is drawn with `{{ }}` interpolation, never as HTML.
 *
 * A draft that came too long says so and cannot be accepted until it was shortened. What a person types must fit; another field that came
 * too long may wait (the server has the same rule). The same holds for a text with a code of ours in it ("U2 leads", PL-9.1 walk F6).
 *
 * `compact`: in the matrix (walk F7) the row and the column already say the USP and the persona, so the card is as low as it can be.
 */
import type { AiDraft, AiDraftContent, StrategyLimits } from '@catalyst/api-client'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { aiErrorMessage } from '../aiLogic'
import { MENU_PROPS } from '../constants'

const props = defineProps<{
  draft: AiDraft
  limits: StrategyLimits
  /** The persona of a matrix cell (code and title); null for a USP. */
  place: string | null
  selected: boolean
  compact?: boolean
  /** A decision of this box is on its way. */
  busy: boolean
  /** The client approved the section: nothing can be accepted. */
  approved: boolean
  save: (body: AiDraftContent) => Promise<void>
}>()

const emit = defineEmits<{
  select: [on: boolean]
  accept: []
  throwAway: []
}>()

const { t, locale } = useI18n()

type TextField =
  | 'title'
  | 'explainer'
  | 'creative_angle'
  | 'copy_seed'
  | 'message_line'
  | 'rationale'
interface FieldDef {
  key: TextField
  label: string
  max: number
  rows: number
}

const fields = computed<FieldDef[]>(() =>
  props.draft.kind === 'usps'
    ? [
        {
          key: 'title',
          label: t('app.strategy.usp.dialog.title'),
          max: props.limits.usp_title,
          rows: 1,
        },
        {
          key: 'explainer',
          label: t('app.strategy.usp.explainer'),
          max: props.limits.usp_explainer,
          rows: 3,
        },
        {
          key: 'creative_angle',
          label: t('app.strategy.usp.creativeAngle'),
          max: props.limits.usp_creative_angle,
          rows: 2,
        },
        {
          key: 'copy_seed',
          label: t('app.strategy.usp.copySeed'),
          max: props.limits.usp_copy_seed,
          rows: 2,
        },
      ]
    : [
        {
          key: 'message_line',
          label: t('app.strategy.matrix.editor.messageLine'),
          max: props.limits.matrix_line,
          rows: 2,
        },
        {
          key: 'rationale',
          label: t('app.strategy.matrix.editor.rationale'),
          max: props.limits.matrix_line,
          rows: 2,
        },
      ],
)

const content = computed<AiDraftContent>(() => props.draft.content ?? {})
const heading = computed(() =>
  props.draft.kind === 'usps' ? (content.value.title ?? '') : (props.place ?? ''),
)
const level = computed(() => content.value.level ?? null)
/** What the card reads out: the title is the heading, the rest one after the other. */
const shown = computed(() =>
  fields.value
    .filter((f) => f.key !== 'title')
    .map((f) => ({ ...f, text: content.value[f.key] ?? '' }))
    .filter((f) => f.text !== ''),
)
const tooLong = computed(() => props.draft.too_long.length > 0)
const hasCode = computed(() => props.draft.has_code.length > 0)
const acceptOff = computed(() => props.busy || props.approved || tooLong.value || hasCode.value)

// Changing it ------------------------------------------------------------------------------------------------
const editing = ref(false)
const saving = ref(false)
const tried = ref(false)
const error = ref<string | null>(null)
const texts = ref<Record<TextField, string>>(empty())
const newLevel = ref<'priority' | 'support' | 'low'>('priority')

function empty(): Record<TextField, string> {
  return {
    title: '',
    explainer: '',
    creative_angle: '',
    copy_seed: '',
    message_line: '',
    rationale: '',
  }
}
const levels = computed(() =>
  (['priority', 'support', 'low'] as const).map((v) => ({
    value: v,
    title: t(`app.strategy.matrix.level.${v}`),
  })),
)

function open(): void {
  const next = empty()
  for (const f of fields.value) next[f.key] = content.value[f.key] ?? ''
  texts.value = next
  newLevel.value = level.value ?? 'priority'
  tried.value = false
  error.value = null
  editing.value = true
}

const length = (s: string): number => Array.from(s.trim()).length
const changed = (key: TextField): boolean =>
  texts.value[key].trim() !== (content.value[key] ?? '').trim()

function problem(f: FieldDef): string | null {
  const text = texts.value[f.key].trim()
  if (f.key === 'title' && text === '') return t('app.strategy.usp.validation.titleRequired')
  if (f.key === 'message_line' && text === '' && newLevel.value !== 'low')
    return t('app.strategy.matrix.editor.lineRequired')
  // A field that came too long and was not touched may wait for its own turn.
  if (length(text) > f.max && (changed(f.key) || !props.draft.too_long.includes(f.key)))
    return t('app.strategy.validation.tooLong', { max: f.max })
  return null
}
/** A text that is too long says so, and how long it may be, from the moment the form opens. */
function errorsOf(f: FieldDef): string[] {
  if (length(texts.value[f.key]) > f.max)
    return [t('app.strategy.validation.tooLong', { max: f.max })]
  // A code is pointed out where it stands; it stops the accepting, not the saving.
  if (props.draft.has_code.includes(f.key) && !changed(f.key))
    return [t('app.strategy.ai.draft.hasCode')]
  const p = tried.value ? problem(f) : null
  return p === null ? [] : [p]
}

async function submit(): Promise<void> {
  tried.value = true
  error.value = null
  if (fields.value.some((f) => problem(f) !== null)) return
  const body: AiDraftContent = {}
  for (const f of fields.value) {
    if (!changed(f.key)) continue
    const text = texts.value[f.key].trim()
    if (f.key === 'title') body.title = text
    else body[f.key] = text === '' ? null : text
  }
  if (props.draft.kind === 'matrix' && newLevel.value !== level.value) body.level = newLevel.value
  if (Object.keys(body).length === 0) {
    editing.value = false
    return
  }
  saving.value = true
  try {
    await props.save(body)
    editing.value = false
  } catch (err) {
    error.value = aiErrorMessage(err, t, locale.value)
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <article
    class="ai-card"
    :class="{ 'ai-card--chosen': selected, 'ai-card--compact': compact }"
    data-test="ai-draft"
    :data-draft-id="draft.id"
  >
    <header class="ai-card__head">
      <v-checkbox-btn
        :model-value="selected"
        density="compact"
        color="primary"
        class="ai-card__check"
        :disabled="busy || editing"
        :aria-label="t('app.strategy.ai.draft.choose', { title: heading })"
        data-test="ai-draft-choose"
        @update:model-value="(v: boolean) => emit('select', v)"
      />
      <h4 class="ai-card__title" :class="{ 'd-sr-only': compact }" data-test="ai-draft-title">
        {{ heading }}
      </h4>
      <span
        v-if="compact && level && !editing"
        class="ai-card__level"
        :class="`ai-card__level--${level}`"
        data-test="ai-draft-level"
        >{{ t(`app.strategy.matrix.level.${level}`) }}</span
      >
      <span v-if="compact" class="ai-card__space" />
      <span class="ai-card__tag" data-test="ai-draft-tag">
        <v-icon icon="mdi-creation-outline" size="12" aria-hidden="true" />
        {{ t('app.strategy.ai.label') }}
      </span>
    </header>

    <div v-if="draft.edited || tooLong || hasCode" class="ai-card__marks">
      <span v-if="draft.edited" class="ai-card__mark" data-test="ai-draft-edited">
        <v-icon icon="mdi-pencil-outline" size="11" aria-hidden="true" />
        {{ t('app.strategy.ai.draft.edited') }}
      </span>
      <span v-if="tooLong" class="ai-card__mark ai-card__mark--long" data-test="ai-draft-too-long">
        <v-icon icon="mdi-alert-outline" size="12" aria-hidden="true" />
        {{ t('app.strategy.ai.draft.tooLong') }}
      </span>
      <span v-if="hasCode" class="ai-card__mark ai-card__mark--long" data-test="ai-draft-has-code">
        <v-icon icon="mdi-alert-outline" size="12" aria-hidden="true" />
        {{ t('app.strategy.ai.draft.hasCode') }}
      </span>
    </div>

    <form v-if="editing" class="ai-card__form" data-test="ai-draft-form" @submit.prevent="submit">
      <v-select
        v-if="draft.kind === 'matrix'"
        v-model="newLevel"
        :items="levels"
        item-title="title"
        item-value="value"
        :label="t('app.strategy.matrix.editor.level')"
        variant="outlined"
        density="compact"
        hide-details
        :menu-props="MENU_PROPS"
        data-test="ai-field-level"
      />
      <v-textarea
        v-for="f in fields"
        :key="f.key"
        v-model="texts[f.key]"
        :label="f.label"
        variant="outlined"
        density="compact"
        :rows="f.rows"
        auto-grow
        :counter="f.max"
        hide-details="auto"
        :error-messages="errorsOf(f)"
        :data-test="`ai-field-${f.key}`"
      />
      <p v-if="error" class="ai-card__error" role="alert" data-test="ai-draft-error">{{ error }}</p>
      <div class="ai-card__actions">
        <v-btn
          size="small"
          variant="text"
          :disabled="saving"
          data-test="ai-draft-cancel"
          @click="editing = false"
        >
          {{ t('app.strategy.cancel') }}
        </v-btn>
        <v-btn
          size="small"
          variant="flat"
          color="primary"
          type="submit"
          :loading="saving"
          data-test="ai-draft-save"
        >
          {{ t('app.strategy.save') }}
        </v-btn>
      </div>
    </form>
    <template v-else>
      <span
        v-if="level && !compact"
        class="ai-card__level"
        :class="`ai-card__level--${level}`"
        data-test="ai-draft-level"
        >{{ t(`app.strategy.matrix.level.${level}`) }}</span
      >
      <div v-for="f in shown" :key="f.key" class="ai-card__block">
        <p class="ai-card__label" :class="{ 'd-sr-only': compact }">{{ f.label }}</p>
        <p
          class="ai-card__text"
          :class="{
            'ai-card__text--long': draft.too_long.includes(f.key) || draft.has_code.includes(f.key),
            'ai-card__text--lead': compact && f.key === 'message_line',
          }"
          :data-test="`ai-draft-${f.key}`"
        >
          {{ f.text }}
        </p>
      </div>
      <div class="ai-card__actions ai-card__actions--foot">
        <v-btn
          size="small"
          variant="text"
          :disabled="busy"
          data-test="ai-draft-throw-away"
          @click="emit('throwAway')"
        >
          {{ t('app.strategy.ai.draft.throwAway') }}
        </v-btn>
        <v-btn
          size="small"
          variant="outlined"
          :disabled="busy"
          data-test="ai-draft-edit"
          @click="open"
        >
          {{ t('app.strategy.usp.edit') }}
        </v-btn>
        <v-btn
          size="small"
          variant="flat"
          color="primary"
          :disabled="acceptOff"
          data-test="ai-draft-accept"
          @click="emit('accept')"
        >
          {{ t('app.strategy.ai.draft.accept') }}
        </v-btn>
      </div>
    </template>
  </article>
</template>

<style scoped>
/*
 * No frame draws a draft that waits (the design writes AI text straight into the page; ruled otherwise, plan 5.2). The card is the USP
 * card of frame 13:428 (padding 18, radius 10, labels 10 / 600, text 13 / 19) with a dashed violet border, so that it never looks like
 * a real one; the violet is the agent's in frames 13:1375 and 13:1842.
 */
.ai-card {
  --ai: var(--agency-brand-violet);
  display: flex;
  flex-direction: column;
  gap: 12px;
  min-width: 0;
  padding: 16px;
  border: 1px dashed color-mix(in srgb, var(--ai) 55%, transparent);
  border-radius: 10px;
  background: rgb(var(--v-theme-surface));
}
.ai-card--chosen {
  border-style: solid;
  border-color: var(--ai);
}
.ai-card__head {
  display: flex;
  align-items: flex-start;
  gap: 8px;
}
.ai-card__check {
  flex: none;
  margin: -6px 0 0 -8px;
}
.ai-card__title {
  flex: 1 1 auto;
  min-width: 0;
  margin: 0;
  font-size: 15px;
  font-weight: 600;
  line-height: normal;
  color: rgb(var(--v-theme-on-surface));
  overflow-wrap: anywhere;
}
.ai-card__tag {
  display: inline-flex;
  flex: none;
  align-items: center;
  gap: 4px;
  font-size: 11px;
  line-height: 18px;
  color: var(--ai);
  white-space: nowrap;
}
.ai-card__marks {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}
.ai-card__mark {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 2px 8px;
  border-radius: 9999px;
  font-size: 11px;
  line-height: normal;
  color: rgb(var(--v-theme-on-surface-variant));
  background: color-mix(in srgb, rgb(var(--v-theme-on-surface)) 8%, transparent);
}
.ai-card__mark--long {
  color: rgb(var(--v-theme-warning-text));
  background: color-mix(in srgb, var(--agency-brand-amber) 14%, transparent);
}
.ai-card__block {
  display: flex;
  flex-direction: column;
  gap: 5px;
}
.ai-card__label {
  margin: 0;
  font-size: 10px;
  font-weight: 600;
  line-height: normal;
  letter-spacing: 0.6px;
  text-transform: uppercase;
  color: rgb(var(--v-theme-text-tertiary));
}
.ai-card__text {
  margin: 0;
  font-size: 13px;
  line-height: 19px;
  color: rgb(var(--v-theme-on-surface-variant));
  white-space: pre-line;
  overflow-wrap: anywhere;
}
.ai-card__text--long {
  padding-left: 8px;
  border-left: 2px solid var(--agency-brand-amber);
}
.ai-card__level {
  align-self: flex-start;
  padding: 4px 10px;
  border-radius: 6px;
  font-size: 11px;
  font-weight: 700;
  line-height: normal;
  letter-spacing: 0.6px;
  text-transform: uppercase;
  color: rgb(var(--v-theme-on-surface-variant));
  background: var(--mx-low-fill);
}
.ai-card__level--priority {
  color: var(--mx-priority);
  background: var(--mx-priority-fill);
}
.ai-card__level--support {
  color: var(--mx-support);
  background: var(--mx-support-fill);
}
.ai-card__text--lead {
  font-weight: 600;
  color: rgb(var(--v-theme-on-surface));
}
.ai-card__space {
  flex: 1 1 auto;
}
.ai-card--compact {
  gap: 8px;
  padding: 10px;
}
.ai-card--compact .ai-card__head {
  align-items: center;
  gap: 6px;
}
.ai-card--compact .ai-card__check {
  margin: -4px 0 -4px -6px;
}
.ai-card--compact .ai-card__level {
  align-self: center;
  padding: 3px 8px;
  font-size: 10px;
}
.ai-card--compact .ai-card__text {
  line-height: 18px;
}
.ai-card--compact .ai-card__actions {
  gap: 4px;
}
.ai-card--compact .ai-card__actions--foot {
  padding-top: 8px;
}
.ai-card--compact .ai-card__actions :deep(.v-btn) {
  padding-inline: 10px;
}
.ai-card__form {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.ai-card__error {
  margin: 0;
  font-size: 13px;
  color: rgb(var(--v-theme-error));
}
.ai-card__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 8px;
}
.ai-card__actions--foot {
  margin-top: auto;
  padding-top: 10px;
  border-top: 1px solid rgb(var(--v-theme-border-color));
}
.ai-card__actions :deep(.v-btn) {
  text-transform: none;
  letter-spacing: normal;
}
</style>
