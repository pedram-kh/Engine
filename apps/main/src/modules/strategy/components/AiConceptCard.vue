<script setup lang="ts">
/**
 * PL-9.2 — one AI draft of a concept, in the shape of a concept card (frame 13:4598): the persona it is for by name, the funnel stage and
 * the USPs, then the fields with their labels and the three yellow boxes. Every field can be changed but the persona and the USPs.
 * Every text comes from a model and is drawn with interpolation, never as HTML.
 */
import type {
  AiDraft,
  AiDraftContent,
  FunnelStage,
  StrategyLimits,
  UspColorKey,
} from '@catalyst/api-client'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { brandColorVar } from '@/modules/agency/composables/brandColor'
import { aiErrorMessage } from '../aiLogic'
import { FUNNEL_STAGES } from '../conceptsLogic'
import { MENU_PROPS } from '../constants'
import '../matrixColors.css'
import AiCardShell from './AiCardShell.vue'
import ListField from './ListField.vue'

const props = defineProps<{
  draft: AiDraft
  limits: StrategyLimits
  /** Null when the persona was deleted since. */
  persona: { code: string; title: string; color_key: UspColorKey } | null
  usps: { id: string; title: string; color_key: UspColorKey }[]
  selected: boolean
  busy: boolean
  approved: boolean
  save: (body: AiDraftContent) => Promise<void>
}>()
const emit = defineEmits<{ select: [on: boolean]; accept: []; throwAway: [] }>()
const { t, locale } = useI18n()

const TEXTS = [
  'title',
  'product',
  'angle',
  'primary_message',
  'hypothesis',
  'hook',
  'format_visual',
  'payoff',
  'cta',
] as const
type TextField = (typeof TEXTS)[number]
const BOXED: readonly string[] = ['hook', 'payoff', 'cta']
/** The order of the card: the key points stand before the payoff. */
const ROWS = [
  'product',
  'angle',
  'primary_message',
  'hypothesis',
  'hook',
  'format_visual',
  'key_points',
  'payoff',
  'cta',
] as const

const content = computed<AiDraftContent>(() => props.draft.content ?? {})
const heading = computed(() => content.value.title ?? '')
const stage = computed(() => content.value.funnel_stage ?? null)
const points = computed(() => content.value.key_points ?? [])
const chips = computed(() => props.usps.filter((u) => (content.value.usps ?? []).includes(u.id)))
const rows = computed(() =>
  ROWS.filter((key) =>
    key === 'key_points' ? points.value.length > 0 : (content.value[key] ?? '') !== '',
  ).map((key) => ({
    key,
    label: t(`app.strategy.concepts.field.${key}`),
    value: key === 'key_points' ? '' : (content.value[key] ?? ''),
    boxed: BOXED.includes(key),
    marked: props.draft.too_long.includes(key) || props.draft.has_code.includes(key),
  })),
)

function maxOf(key: TextField): number {
  return props.limits[`concept_${key}`]
}
function labelOf(key: TextField): string {
  return key === 'title'
    ? t('app.strategy.concepts.dialog.title')
    : t(`app.strategy.concepts.field.${key}`)
}

// Changing it ------------------------------------------------------------------------------------------------
const editing = ref(false)
const saving = ref(false)
const tried = ref(false)
const error = ref<string | null>(null)
const texts = ref<Record<TextField, string>>(read())
const newStage = ref<FunnelStage | 'none'>('none')
const newPoints = ref<string[]>([])

function read(): Record<TextField, string> {
  return Object.fromEntries(TEXTS.map((key) => [key, props.draft.content?.[key] ?? ''])) as Record<
    TextField,
    string
  >
}
const stages = computed(() =>
  [...FUNNEL_STAGES, 'none' as const].map((s) => ({
    value: s,
    title: t(`app.strategy.concepts.stage.${s}`),
  })),
)
function open(): void {
  texts.value = read()
  newStage.value = stage.value ?? 'none'
  newPoints.value = [...points.value]
  tried.value = false
  error.value = null
  editing.value = true
}
const length = (s: string): number => Array.from(s.trim()).length
const changed = (key: TextField): boolean =>
  texts.value[key].trim() !== (content.value[key] ?? '').trim()
const pointsNow = computed(() => newPoints.value.map((p) => p.trim()).filter((p) => p !== ''))
const pointsChanged = computed(
  () => JSON.stringify(pointsNow.value) !== JSON.stringify(points.value),
)

/** As for a USP's draft: what is typed must fit; a field that came too long and was not touched may wait for its own turn. */
function stops(key: TextField): boolean {
  if (key === 'title' && texts.value.title.trim() === '') return true
  return (
    length(texts.value[key]) > maxOf(key) && (changed(key) || !props.draft.too_long.includes(key))
  )
}
const pointsStop = computed(
  () =>
    (pointsChanged.value || !props.draft.too_long.includes('key_points')) &&
    (pointsNow.value.length > props.limits.concept_key_points ||
      pointsNow.value.some((p) => length(p) > props.limits.concept_key_point)),
)
function errorsOf(key: TextField): string[] {
  if (length(texts.value[key]) > maxOf(key))
    return [t('app.strategy.validation.tooLong', { max: maxOf(key) })]
  if (props.draft.has_code.includes(key) && !changed(key))
    return [t('app.strategy.ai.draft.hasCode')]
  if (tried.value && key === 'title' && texts.value.title.trim() === '')
    return [t('app.strategy.usp.validation.titleRequired')]
  return []
}

async function submit(): Promise<void> {
  tried.value = true
  error.value = null
  if (TEXTS.some(stops) || pointsStop.value) return
  const body: AiDraftContent = {}
  for (const key of TEXTS) {
    if (!changed(key)) continue
    const text = texts.value[key].trim()
    if (key === 'title') body.title = text
    else body[key] = text === '' ? null : text
  }
  const wanted = newStage.value === 'none' ? null : newStage.value
  if (wanted !== stage.value) body.funnel_stage = wanted
  if (pointsChanged.value) body.key_points = pointsNow.value
  if (Object.keys(body).length === 0) {
    editing.value = false
    return
  }
  saving.value = true
  try {
    await props.save(body)
    editing.value = false
  } catch (err) {
    error.value = aiErrorMessage(err, t, locale.value, 'concepts')
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <AiCardShell
    :draft="draft"
    :heading="heading"
    choosable
    :selected="selected"
    :busy="busy"
    :approved="approved"
    :editing="editing"
    :saving="saving"
    :error="error"
    @select="(v) => emit('select', v)"
    @accept="emit('accept')"
    @throw-away="emit('throwAway')"
    @edit="open"
    @cancel="editing = false"
    @submit="submit"
  >
    <template #chips>
      <div class="ai-concept__chips">
        <span
          v-if="persona"
          class="ai-concept__persona"
          :style="{ '--persona-color': brandColorVar(persona.color_key) }"
          data-test="ai-draft-persona"
        >
          <b>{{ persona.code }}</b
          >{{ persona.title }}
        </span>
        <span v-if="stage && !editing" class="ai-concept__stage" data-test="ai-draft-stage">{{
          stage.toUpperCase()
        }}</span>
        <span
          v-for="u in chips"
          :key="u.id"
          class="ai-concept__usp"
          :style="{ '--usp-color': brandColorVar(u.color_key) }"
          data-test="ai-draft-usp"
          ><i aria-hidden="true" />{{ u.title }}</span
        >
      </div>
    </template>

    <div class="ai-concept__rows">
      <div v-for="row in rows" :key="row.key" class="ai-concept__row">
        <span class="ai-concept__label">{{ row.label }}</span>
        <ul
          v-if="row.key === 'key_points'"
          class="ai-concept__points"
          :class="{ 'ai-concept--marked': row.marked }"
          data-test="ai-draft-key_points"
        >
          <li v-for="(p, i) in points" :key="i">{{ p }}</li>
        </ul>
        <span
          v-else
          class="ai-concept__value"
          :class="{ 'ai-concept__value--box': row.boxed, 'ai-concept--marked': row.marked }"
          :data-test="`ai-draft-${row.key}`"
          >{{ row.value }}</span
        >
      </div>
    </div>

    <template #form>
      <v-select
        v-model="newStage"
        :items="stages"
        item-title="title"
        item-value="value"
        :label="t('app.strategy.concepts.dialog.stage')"
        variant="outlined"
        density="compact"
        hide-details
        :menu-props="MENU_PROPS"
        data-test="ai-field-funnel_stage"
      />
      <template v-for="key in TEXTS" :key="key">
        <ListField
          v-if="key === 'payoff'"
          v-model="newPoints"
          :label="t('app.strategy.concepts.field.key_points')"
          :max="limits.concept_key_points"
          :max-length="limits.concept_key_point"
          test-id="ai-field-key_points"
          :submitted="tried"
        />
        <v-textarea
          v-model="texts[key]"
          :label="labelOf(key)"
          variant="outlined"
          density="compact"
          :rows="key === 'title' || key === 'product' ? 1 : 2"
          auto-grow
          :counter="maxOf(key)"
          hide-details="auto"
          :error-messages="errorsOf(key)"
          :data-test="`ai-field-${key}`"
        />
      </template>
    </template>
  </AiCardShell>
</template>

<style scoped>
/* From frame 13:4598, the card: chips 12 with padding 3 / 9; label column 108 (12 / 500, tertiary); value 13 / 19; the yellow box. */
.ai-concept__chips {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}
.ai-concept__persona,
.ai-concept__stage,
.ai-concept__usp {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  max-width: 100%;
  padding: 3px 9px;
  border-radius: 9999px;
  font-size: 12px;
  font-weight: 500;
  line-height: normal;
  overflow-wrap: anywhere;
}
.ai-concept__persona {
  border: 1px solid color-mix(in srgb, var(--persona-color) 60%, transparent);
  color: rgb(var(--v-theme-on-surface));
}
.ai-concept__persona b {
  font-size: 10px;
  font-weight: 700;
  color: var(--persona-color);
}
.ai-concept__stage {
  color: rgb(var(--v-theme-on-surface-variant));
  background: rgb(var(--v-theme-surface-bright));
}
.ai-concept__usp {
  color: var(--usp-color);
  background: color-mix(in srgb, var(--usp-color) 14%, transparent);
}
.ai-concept__usp i {
  flex: none;
  width: 6px;
  height: 6px;
  border-radius: 9999px;
  background: var(--usp-color);
}
.ai-concept__rows {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.ai-concept__row {
  display: flex;
  gap: 12px;
  min-width: 0;
}
.ai-concept__label {
  flex: 0 0 108px;
  font-size: 12px;
  font-weight: 500;
  line-height: 19px;
  color: rgb(var(--v-theme-text-tertiary));
}
.ai-concept__value,
.ai-concept__points {
  flex: 1 1 0;
  min-width: 0;
  margin: 0;
  font-size: 13px;
  line-height: 19px;
  color: rgb(var(--v-theme-on-surface));
  overflow-wrap: anywhere;
}
.ai-concept__value {
  white-space: pre-line;
}
.ai-concept__value--box {
  padding: 7px 10px;
  border: 1px solid var(--agency-matrix-line-concept);
  border-radius: 6px;
  background: var(--agency-matrix-line-fill);
  font-style: italic;
}
.ai-concept__points {
  padding-left: 16px;
}
.ai-concept--marked {
  box-shadow: -8px 0 0 -6px var(--agency-brand-amber);
}
</style>
