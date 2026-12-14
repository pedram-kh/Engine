<script setup lang="ts">
/**
 * PL-9.2 — an AI draft of a NEW script for one creator (frame 13:3347, "Generate first script"): it stands where the editor stands, in its
 * own violet box, and no script exists until a person accepts it. Opened from the list of creators (`?draft=<the creator's place>`), so
 * a reload and a second person find the same run and the same draft. Only mounted while the flags are on.
 */
import type { AiDraft, ScriptRailCreator } from '@catalyst/api-client'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { creatorLabel } from '@/core/creators/creatorLabel'
import { newScriptPlace } from '../api/ai.api'
import type { WaveScope } from '../api/strategy.api'
import { closedReason, offersToBegin, reasonText } from '../aiLogic'
import { useAiDrafts } from '../composables/useAiDrafts'
import AiAskButton from './AiAskButton.vue'
import AiAskDialog from './AiAskDialog.vue'
import AiDraftBox from './AiDraftBox.vue'
import AiScriptDraft from './AiScriptDraft.vue'

const props = defineProps<{
  scope: WaveScope
  /** The creator's place in this market. */
  slotOf: ScriptRailCreator
  marketId: string
}>()
const emit = defineEmits<{ accepted: [script: string | null]; back: [] }>()
const { t, locale } = useI18n()

const ai = useAiDrafts(
  'scripts',
  computed(() => props.scope),
  computed(() => newScriptPlace(props.slotOf.id)),
)
const ask = ref(false)
const name = computed(() =>
  creatorLabel(props.slotOf.creator, t, t('app.strategy.creators.card.unnamed')),
)
/** Why nothing can be asked for: the place is gone, or the creator has the most scripts (a waiting draft can still be read). */
const closed = computed(() => {
  const code = closedReason(ai)
  if (code !== null) return reasonText(code, t, locale.value, 'scripts')
  return props.slotOf.can_add_script
    ? null
    : t('app.strategy.scripts.rail.limitHint', { max: props.slotOf.scripts.length })
})
const offer = computed(() => offersToBegin(ai))

function onAccepted(drafts: AiDraft[]): void {
  emit('accepted', drafts[0]?.became ?? null)
}
function heading(d: AiDraft): string {
  const n = d.content?.duration_seconds
  const title = t('app.strategy.ai.newScript.title', { name: name.value })
  return n === undefined ? title : `${title} · ${t('app.strategy.scripts.brief.seconds', { n })}`
}
</script>

<template>
  <div class="ai-new" data-test="ai-new-script" :data-creator="slotOf.id">
    <header class="ai-new__head">
      <h2 class="ai-new__title" data-test="ai-new-title">
        {{ t('app.strategy.ai.newScript.title', { name }) }}
      </h2>
      <v-btn
        variant="text"
        size="small"
        prepend-icon="mdi-arrow-left"
        data-test="ai-new-back"
        @click="emit('back')"
        >{{ t('app.strategy.ai.newScript.back') }}</v-btn
      >
    </header>

    <div v-if="offer" class="ai-new__offer" data-test="ai-new-offer">
      <span class="ai-new__icon"
        ><v-icon icon="mdi-creation-outline" size="26" aria-hidden="true"
      /></span>
      <p class="ai-new__text">{{ closed ?? t('app.strategy.ai.newScript.body') }}</p>
      <AiAskButton :ai="ai" :disabled="closed !== null" test-id="ai-new-ask" @ask="ask = true" />
    </div>

    <AiDraftBox :ai="ai" data-kind="new-script" @ask="ask = true" @accepted="onAccepted">
      <template #draft="{ card }">
        <AiScriptDraft
          :draft="card.draft"
          :heading="heading(card.draft)"
          :busy="card.busy"
          :approved="card.approved"
          :save="card.save"
          @accept="card.onAccept"
          @throw-away="card.onThrowAway"
        />
      </template>
    </AiDraftBox>
    <AiAskDialog v-model="ask" :ai="ai" :market-id="marketId" :creator="name" />
  </div>
</template>

<style scoped>
/* The offer is the empty state of frame 13:1847 (dashed border, gap 14, a tile with padding 12 and a spark of 26, text 13 / 19). */
.ai-new {
  display: flex;
  flex-direction: column;
  gap: 16px;
  min-width: 0;
}
.ai-new__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px 16px;
}
.ai-new__title {
  margin: 0;
  font-size: 20px;
  font-weight: 600;
  line-height: normal;
  color: rgb(var(--v-theme-on-surface));
  overflow-wrap: anywhere;
}
.ai-new__head :deep(.v-btn) {
  text-transform: none;
  letter-spacing: normal;
}
.ai-new__offer {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 14px;
  padding: 40px 20px;
  border: 1px dashed rgb(var(--v-theme-border-color));
  border-radius: 10px;
  text-align: center;
}
.ai-new__icon {
  display: inline-flex;
  padding: 12px;
  border-radius: 12px;
  color: var(--agency-brand-violet);
  background: color-mix(in srgb, var(--agency-brand-violet) 20%, transparent);
}
.ai-new__text {
  max-width: 380px;
  margin: 0;
  font-size: 13px;
  line-height: 19px;
  color: rgb(var(--v-theme-on-surface-variant));
}
</style>
