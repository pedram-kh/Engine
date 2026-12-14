<script setup lang="ts">
/**
 * PL-9.2 — the AI draft of a script in the script's own shape: the hooks, then the lines, each with its label column as in the editor
 * (frame 13:3457), inside the dashed violet card, so that it is never taken for the real script. Every field can be changed. It is
 * accepted as a whole; a hook or a line without words is left out.
 *
 * "Place taken": somebody wrote in the script since. The parts are marked, and each can be left out with one press.
 */
import {
  SHOT_TYPES,
  type AiDraft,
  type AiDraftContent,
  type ScriptLine,
} from '@catalyst/api-client'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { aiErrorMessage } from '../aiLogic'
import { MENU_PROPS } from '../constants'
import {
  charCount,
  hasWords,
  scriptBlocks,
  type DraftBlock,
  type DraftText,
} from '../scriptDraftLogic'
import AiCardShell from './AiCardShell.vue'

const props = defineProps<{
  draft: AiDraft
  heading: string
  /** The lines of the script that is open; none for a new script. */
  lines?: ScriptLine[]
  busy: boolean
  approved: boolean
  save: (body: AiDraftContent) => Promise<void>
}>()
const emit = defineEmits<{ accept: []; throwAway: [] }>()
const { t, locale } = useI18n()

const blocks = computed(() => scriptBlocks(props.draft.content, props.lines))
const groups = computed(() =>
  [
    {
      key: 'hooks',
      title: t('app.strategy.scripts.hooks.title'),
      blocks: blocks.value.filter((b) => b.kind === 'hook'),
    },
    {
      key: 'lines',
      title: t('app.strategy.scripts.lines.title'),
      blocks: blocks.value.filter((b) => b.kind === 'line'),
    },
  ].filter((g) => g.blocks.length > 0),
)
const takenOf = (b: DraftBlock): string[] =>
  (props.draft.place_taken ?? []).filter((f) => f.startsWith(`${b.key}_`))

function nameOf(b: DraftBlock): string {
  if (b.kind === 'hook') return t('app.strategy.scripts.hooks.hook', { letter: b.letter })
  return b.number === 0
    ? t('app.strategy.scripts.lines.script')
    : t('app.strategy.scripts.lines.line', { n: b.number })
}
function labelOf(x: DraftText): string {
  if (x.what === 'audio') return t('app.strategy.scripts.hooks.audio')
  if (x.what === 'overlay') return t('app.strategy.scripts.hooks.overlay')
  if (x.what === 'visual') return t('app.strategy.scripts.hooks.visual')
  return x.what === 'line'
    ? t('app.strategy.scripts.lines.script')
    : t('app.strategy.scripts.lines.visual')
}
const isPicture = (x: DraftText): boolean => x.what === 'visual' || x.what === 'lineVisual'
/** A row for every text, and for a shot type without a description. */
const rowsOf = (b: DraftBlock): DraftText[] =>
  b.texts.filter((x) => x.text !== '' || (isPicture(x) && b.shot !== null))
const marked = (x: DraftText): boolean =>
  props.draft.too_long.includes(x.field) || props.draft.has_code.includes(x.field)

// Changing it ------------------------------------------------------------------------------------------------
const editing = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)
const texts = ref<Record<string, string>>({})
const shots = ref<Record<string, string>>({})
const ctas = ref<Record<string, boolean>>({})

const shotItems = computed(() => [
  { value: '', title: t('app.strategy.scripts.hooks.noShot') },
  ...SHOT_TYPES.map((s) => ({ value: s as string, title: t(`app.strategy.scripts.shot.${s}`) })),
])
function open(): void {
  texts.value = Object.fromEntries(
    blocks.value.flatMap((b) => b.texts).map((x) => [x.field, x.text]),
  )
  shots.value = Object.fromEntries(blocks.value.map((b) => [b.shotField, b.shot ?? '']))
  ctas.value = Object.fromEntries(blocks.value.map((b) => [b.key, b.cta]))
  error.value = null
  editing.value = true
}
const now = (x: DraftText): string => (texts.value[x.field] ?? '').trim()
/** What is typed must fit; a field that came too long and was not touched may wait for its own turn. */
const stops = (x: DraftText): boolean =>
  charCount(now(x)) > x.max && (now(x) !== x.text || !props.draft.too_long.includes(x.field))
function errorsOf(x: DraftText): string[] {
  if (charCount(now(x)) > x.max) return [t('app.strategy.validation.tooLong', { max: x.max })]
  return props.draft.has_code.includes(x.field) && now(x) === x.text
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
    error.value = aiErrorMessage(err, t, locale.value, 'scripts')
  } finally {
    saving.value = false
  }
}
async function submit(): Promise<void> {
  const all = blocks.value.flatMap((b) => b.texts)
  if (all.some(stops)) return
  const body: AiDraftContent = {}
  for (const x of all) if (now(x) !== x.text) body[x.field] = now(x) === '' ? null : now(x)
  for (const b of blocks.value) {
    const shot = shots.value[b.shotField] ?? ''
    if (shot !== (b.shot ?? '')) body[b.shotField] = shot === '' ? null : shot
    if (b.ctaField !== null && ctas.value[b.key] !== b.cta) body[b.ctaField] = ctas.value[b.key]
  }
  await send(body)
}
/** Empties every text of the block, so that the rest of the draft can be accepted. */
async function leaveOut(b: DraftBlock): Promise<void> {
  const body: AiDraftContent = {}
  for (const x of b.texts) if (x.text !== '') body[x.field] = null
  await send(body)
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
    <p class="ai-script__hint">{{ t('app.strategy.ai.draft.partHint') }}</p>
    <section v-for="g in groups" :key="g.key" class="ai-script__group" :data-test="`ai-${g.key}`">
      <h5 class="ai-script__group-title">{{ g.title }}</h5>
      <div
        v-for="b in g.blocks"
        :key="b.key"
        class="ai-script__block"
        :class="{ 'ai-script__block--taken': takenOf(b).length > 0 }"
        data-test="ai-block"
        :data-block="b.key"
      >
        <div class="ai-script__head">
          <span class="ai-script__name" data-test="ai-block-name">{{ nameOf(b) }}</span>
          <span v-if="b.cta" class="ai-script__cta" data-test="ai-block-cta">{{
            t('app.strategy.scripts.lines.cta')
          }}</span>
          <template v-if="takenOf(b).length > 0">
            <span class="ai-script__taken" data-test="ai-block-taken">{{
              t('app.strategy.ai.draft.placeTaken')
            }}</span>
            <v-btn
              size="x-small"
              variant="outlined"
              :disabled="busy || saving"
              data-test="ai-block-leave-out"
              @click="leaveOut(b)"
              >{{ t('app.strategy.ai.draft.clear') }}</v-btn
            >
          </template>
        </div>
        <p v-if="!hasWords(b)" class="ai-script__out" data-test="ai-block-left-out">
          {{ t('app.strategy.ai.draft.leftOut') }}
        </p>
        <template v-else>
          <div v-for="x in rowsOf(b)" :key="x.field" class="ai-script__row">
            <span class="ai-script__label">{{ labelOf(x) }}</span>
            <span class="ai-script__value" :class="{ 'ai-script__value--marked': marked(x) }">
              <span
                v-if="isPicture(x) && b.shot !== null"
                class="ai-script__shot"
                data-test="ai-block-shot"
                >{{ t(`app.strategy.scripts.shot.${b.shot}`) }}</span
              >
              <span v-if="x.text !== ''" :data-test="`ai-text-${x.field}`">{{ x.text }}</span>
            </span>
          </div>
        </template>
      </div>
    </section>

    <template #form>
      <section v-for="g in groups" :key="g.key" class="ai-script__group">
        <h5 class="ai-script__group-title">{{ g.title }}</h5>
        <div v-for="b in g.blocks" :key="b.key" class="ai-script__block">
          <div class="ai-script__head">
            <span class="ai-script__name">{{ nameOf(b) }}</span>
            <v-checkbox-btn
              v-if="b.ctaField !== null"
              v-model="ctas[b.key]"
              density="compact"
              color="primary"
              class="ai-script__cta-box"
              :label="t('app.strategy.scripts.lines.ctaLabel')"
              :data-test="`ai-field-${b.ctaField}`"
            />
          </div>
          <v-textarea
            v-for="x in b.texts"
            :key="x.field"
            v-model="texts[x.field]"
            :label="labelOf(x)"
            variant="outlined"
            density="compact"
            rows="1"
            auto-grow
            :counter="x.max"
            hide-details="auto"
            :error-messages="errorsOf(x)"
            :data-test="`ai-field-${x.field}`"
          />
          <v-select
            v-model="shots[b.shotField]"
            :items="shotItems"
            item-title="title"
            item-value="value"
            :label="t('app.strategy.scripts.hooks.noShot')"
            variant="outlined"
            density="compact"
            hide-details
            :menu-props="MENU_PROPS"
            :data-test="`ai-field-${b.shotField}`"
          />
        </div>
      </section>
    </template>
  </AiCardShell>
</template>

<style scoped>
/* A block is the editor's card of frame 13:3457: padding 16, radius 10, gap 12, name 15 / 600, label column 112 (12 / 500), text 13 / 19. */
.ai-script__hint {
  margin: 0;
  font-size: 12px;
  line-height: 17px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.ai-script__group {
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.ai-script__group-title {
  margin: 0;
  font-size: 13px;
  font-weight: 600;
  line-height: normal;
  color: rgb(var(--v-theme-on-surface-variant));
}
.ai-script__block {
  display: flex;
  flex-direction: column;
  gap: 12px;
  padding: 14px 16px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 10px;
}
.ai-script__block--taken {
  border-color: color-mix(in srgb, var(--agency-brand-amber) 60%, transparent);
}
.ai-script__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}
.ai-script__name {
  font-size: 15px;
  font-weight: 600;
  line-height: normal;
  color: rgb(var(--v-theme-on-surface));
}
.ai-script__cta {
  padding: 2px 8px;
  border-radius: 9999px;
  font-size: 11px;
  font-weight: 600;
  line-height: normal;
  color: rgb(var(--v-theme-primary));
  background: color-mix(in srgb, rgb(var(--v-theme-primary)) 14%, transparent);
}
.ai-script__cta-box {
  flex: none;
}
.ai-script__taken {
  font-size: 12px;
  font-weight: 600;
  color: rgb(var(--v-theme-warning-text));
}
.ai-script__head :deep(.v-btn) {
  text-transform: none;
  letter-spacing: normal;
}
.ai-script__out {
  margin: 0;
  font-size: 13px;
  line-height: 19px;
  color: rgb(var(--v-theme-text-tertiary));
}
.ai-script__row {
  display: flex;
  gap: 12px;
  min-width: 0;
}
.ai-script__label {
  flex: 0 0 112px;
  font-size: 12px;
  font-weight: 500;
  line-height: 19px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.ai-script__value {
  display: flex;
  flex: 1 1 0;
  flex-direction: column;
  align-items: flex-start;
  gap: 6px;
  min-width: 0;
  font-size: 13px;
  line-height: 19px;
  color: rgb(var(--v-theme-on-surface));
  white-space: pre-line;
  overflow-wrap: anywhere;
}
.ai-script__value--marked {
  padding-left: 8px;
  border-left: 2px solid var(--agency-brand-amber);
}
.ai-script__shot {
  padding: 3px 8px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 6px;
  font-size: 12px;
  font-weight: 500;
  line-height: normal;
  background: rgb(var(--v-theme-surface-bright));
}
@container (max-width: 420px) {
  .ai-script__row {
    flex-direction: column;
    gap: 4px;
  }
  .ai-script__label,
  .ai-script__value {
    flex: none;
  }
}
</style>
