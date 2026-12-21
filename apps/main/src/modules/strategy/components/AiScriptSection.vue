<script setup lang="ts">
/**
 * PL-9.2 — the AI drafts of the script that is open: its empty hooks and lines, and the texts of the local language the view shows. One
 * line each says what is empty and has the button; why nothing can be asked for now stands in the same place. The drafts stand between the
 * brief and the real hooks, in their own boxes.
 *
 * It is only mounted while `features.ai` (and `creators_scripts`) is on, so with a flag off the editor gains no node and no request.
 * Whatever is still being typed is saved first: the draft is written from what the server has.
 */
import type { AiSpeaker, WaveScript } from '@catalyst/api-client'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { scriptPlace, translationPlace } from '../api/ai.api'
import type { WaveScope } from '../api/strategy.api'
import { closedReason, reasonText } from '../aiLogic'
import { useAiDrafts } from '../composables/useAiDrafts'
import { openParts } from '../scriptDraftLogic'
import { languageName, viewLanguages, EN, type LanguageView } from '../scriptsLogic'
import { useSpeakerMemory } from '../speakerMemory'
import AiAskButton from './AiAskButton.vue'
import AiAskDialog from './AiAskDialog.vue'
import AiDraftBox from './AiDraftBox.vue'
import AiScriptDraft from './AiScriptDraft.vue'
import AiTranslationDraft from './AiTranslationDraft.vue'

const props = defineProps<{
  scope: WaveScope
  script: WaveScript
  view: LanguageView
  /** Saves what is being typed; false when something could not be saved. */
  flush: () => Promise<boolean>
}>()
const emit = defineEmits<{
  /** Texts were added to the script, by the accepting or by a colleague: the editor reads it again. */
  accepted: []
}>()
const { t, locale } = useI18n()
/** A colleague wrote in a place of the draft: what is being typed here is saved, then the script is read again. */
async function stale(): Promise<void> {
  if (await props.flush()) emit('accepted')
}

const scope = computed(() => props.scope)
/** The local language on the screen; null while only English is shown. */
const language = computed(() => viewLanguages(props.view).find((l) => l !== EN) ?? null)
const languageLabel = computed(() =>
  language.value === null ? '' : languageName(language.value, locale.value),
)

const parts = useAiDrafts(
  'scripts',
  scope,
  computed(() => scriptPlace(props.script.id)),
)
const texts = useAiDrafts(
  'translation',
  scope,
  computed(() =>
    language.value === null ? null : translationPlace(props.script.id, language.value),
  ),
)

const partsOpen = computed(() => openParts(parts.facts.value.open, props.script.lines.length))
const textsEmpty = computed(() => texts.facts.value.open?.empty?.length ?? 0)
const textsAgain = computed(() => texts.facts.value.open?.again?.length ?? 0)
const partsClosed = computed(() => (parts.loaded.value ? closedReason(parts) : null))
/** The reason of the script itself (not a Draft, archived) stands once; only the language's own reason is said beside it. */
const textsClosed = computed(() => {
  const code = texts.loaded.value && texts.on.value ? closedReason(texts) : null
  return code === partsClosed.value ? null : code
})
const canTranslate = computed(
  () => texts.on.value && texts.loaded.value && closedReason(texts) === null,
)
const showBar = computed(
  () =>
    partsClosed.value !== null ||
    textsClosed.value !== null ||
    (parts.loaded.value && partsOpen.value > 0) ||
    (canTranslate.value && textsEmpty.value + textsAgain.value > 0),
)

// A text that was written, a hook that was added, a new status: what is open changed. Read again, a moment after the last change.
let timer: ReturnType<typeof setTimeout> | null = null
function later(): void {
  if (timer !== null) clearTimeout(timer)
  timer = setTimeout(() => {
    void parts.refresh()
    void texts.refresh()
  }, 600)
}
watch(() => [props.script.revision, props.script.status], later)
onBeforeUnmount(() => {
  if (timer !== null) clearTimeout(timer)
})

// Asking -----------------------------------------------------------------------------------------------------
const memory = useSpeakerMemory()
const speaker = ref<AiSpeaker | null>(null)
const unsaved = ref(false)
const partsAsk = ref(false)
const textsAsk = ref(false)
const again = ref(false)
async function openAsk(what: 'parts' | 'empty' | 'again'): Promise<void> {
  unsaved.value = !(await props.flush())
  if (unsaved.value) return
  if (what === 'parts') {
    partsAsk.value = true
    return
  }
  speaker.value = memory.get(props.script.creator.id) ?? null
  again.value = what === 'again'
  textsAsk.value = true
}
function remember(v: AiSpeaker): void {
  speaker.value = v
  memory.set(props.script.creator.id, v)
}
/** "Ask again" in the box of a translation: again for the AI texts when nothing is empty any more. */
function askTexts(): void {
  void openAsk(textsEmpty.value > 0 ? 'empty' : 'again')
}
</script>

<template>
  <div class="ai-section" data-test="ai-script-section">
    <div v-if="showBar" class="ai-section__bar" data-test="ai-script-bar">
      <p v-if="partsClosed" class="ai-section__closed" data-test="ai-script-closed">
        <v-icon icon="mdi-creation-outline" size="14" aria-hidden="true" />
        {{ reasonText(partsClosed, t, locale, 'scripts') }}
      </p>
      <div v-else-if="partsOpen > 0" class="ai-section__line" data-test="ai-parts">
        <span data-test="ai-parts-open">{{
          t('app.strategy.ai.open.parts', { count: partsOpen })
        }}</span>
        <AiAskButton :ai="parts" test-id="ai-parts-ask" @ask="openAsk('parts')" />
      </div>
      <p v-if="textsClosed" class="ai-section__closed" data-test="ai-language-closed">
        <v-icon icon="mdi-creation-outline" size="14" aria-hidden="true" />
        {{ languageLabel }}: {{ reasonText(textsClosed, t, locale, 'translation') }}
      </p>
      <div v-if="canTranslate && textsEmpty > 0" class="ai-section__line" data-test="ai-texts">
        <span data-test="ai-texts-open">{{
          t('app.strategy.ai.open.texts', { language: languageLabel, count: textsEmpty })
        }}</span>
        <AiAskButton :ai="texts" test-id="ai-texts-ask" @ask="openAsk('empty')" />
      </div>
      <div v-if="canTranslate && textsAgain > 0" class="ai-section__line" data-test="ai-again">
        <span data-test="ai-again-open">{{
          t('app.strategy.ai.open.again', { language: languageLabel, count: textsAgain })
        }}</span>
        <AiAskButton
          :ai="texts"
          :label="t('app.strategy.ai.open.againButton')"
          test-id="ai-again-ask"
          @ask="openAsk('again')"
        />
      </div>
    </div>
    <p v-if="unsaved" class="ai-section__closed" role="alert" data-test="ai-unsaved">
      {{ t('app.strategy.scripts.lang.unsaved') }}
    </p>

    <AiDraftBox
      :ai="parts"
      data-kind="scripts"
      @ask="openAsk('parts')"
      @accepted="emit('accepted')"
      @stale="stale"
    >
      <template #draft="{ card }">
        <AiScriptDraft
          :draft="card.draft"
          :heading="t('app.strategy.ai.ask.titleGaps')"
          :lines="script.lines"
          :busy="card.busy"
          :approved="card.approved"
          :save="card.save"
          @accept="card.onAccept"
          @throw-away="card.onThrowAway"
        />
      </template>
    </AiDraftBox>
    <AiDraftBox
      v-if="language !== null"
      :ai="texts"
      data-kind="translation"
      @ask="askTexts"
      @accepted="emit('accepted')"
      @stale="stale"
    >
      <template #draft="{ card }">
        <AiTranslationDraft
          :draft="card.draft"
          :heading="languageLabel"
          :language="language"
          :script="script"
          :busy="card.busy"
          :approved="card.approved"
          :save="card.save"
          @accept="card.onAccept"
          @throw-away="card.onThrowAway"
        />
      </template>
    </AiDraftBox>

    <AiAskDialog
      v-model="partsAsk"
      :ai="parts"
      :market-id="script.market"
      :own-concept="script.brief.concept"
    />
    <AiAskDialog
      v-model="textsAsk"
      :ai="texts"
      :language="languageLabel"
      :again="again"
      :speaker="speaker"
      @update:speaker="remember"
    />
  </div>
</template>

<style scoped>
/* A line with a button, in the violet of "Generate first script" (frame 13:3352: 10 % fill, radius 6). */
.ai-section {
  display: flex;
  flex-direction: column;
  gap: 14px;
  min-width: 0;
}
.ai-section:empty {
  display: none;
}
.ai-section__bar {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 10px 14px;
  border-radius: 10px;
  background: color-mix(in srgb, var(--agency-brand-violet) 10%, transparent);
}
.ai-section__line {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px 12px;
  font-size: 13px;
  line-height: 19px;
  color: rgb(var(--v-theme-on-surface));
}
.ai-section__closed {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0;
  font-size: 13px;
  line-height: 19px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.ai-section__closed .v-icon {
  flex: none;
  margin-top: 3px;
  color: var(--agency-brand-violet);
}
</style>
