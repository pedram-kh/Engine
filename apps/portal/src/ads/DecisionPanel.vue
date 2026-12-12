<script setup lang="ts">
/**
 * PL-8 Session B (j, R.5.15 (4)) — the portal's own decision panel (frame 15 "Your decision on this ad"): Approve, Request changes with
 * an optional note (a note or a comment on the video says what to change; the server checks it at Submit), and "Clear my decision".
 * Nothing is sent to the agency until Submit. Once the sending is closed (submitted, or an earlier sending) it reads the decision sent.
 *
 * Walk ruling R.6.14: a draft is shared by the brand's people, so it says who set it, when, and their note; a saved note is read there
 * and changed behind "Change the note".
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { adsApi, type AdDecision, type AdItem } from '@/api/adsApi'
import { decidable, shownDecision } from '@/ads/adFormat'
import DraftBy from '@/ads/DraftBy.vue'
import { adsErrorKey } from '@/ads/portalPlayerApi'

const props = defineProps<{ item: AdItem; submitted: boolean; commentCount: number }>()
const emit = defineEmits<{ changed: [] }>()
const { t } = useI18n()

const note = ref(props.item.draft?.note ?? '')
const busy = ref(false)
const failure = ref<string | null>(null)
const editNote = ref(false)
watch(
  () => [props.item.id, props.item.draft?.note] as const,
  ([, n]) => {
    note.value = n ?? ''
    editNote.value = false
  },
)
/** The note's box: open while there is no note yet, or when the person asked to change the one that is there. */
const noteOpen = computed(() => editNote.value || (props.item.draft?.note ?? '') === '')

const open = computed(() => decidable(props.item, props.submitted))
const current = computed(() => shownDecision(props.item))
const line = computed(() => {
  if (!open.value) return t('ads.decisionPanel.closed')
  if (current.value === 'approved') return t('ads.decisionPanel.approvedLine')
  if (current.value === 'changes_requested')
    return t('ads.decisionPanel.changesLine', { count: props.commentCount }, props.commentCount)
  return t('ads.decisionPanel.noneLine')
})

async function decide(decision: AdDecision | null): Promise<void> {
  busy.value = true
  failure.value = null
  const text =
    decision === 'changes_requested' && note.value.trim() !== '' ? note.value.trim() : null
  try {
    await adsApi.decide(props.item.id, decision, text, props.item.draft?.revision ?? 0)
    emit('changed')
  } catch (e) {
    failure.value = adsErrorKey(e)
    emit('changed')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <section class="decision" data-test="ads-decision">
    <p class="decision__label">{{ t('ads.decisionPanel.title') }}</p>
    <div v-if="open" class="decision__buttons">
      <v-btn
        :variant="current === 'approved' ? 'flat' : 'outlined'"
        color="success"
        class="text-none"
        prepend-icon="mdi-check"
        :loading="busy"
        :aria-pressed="current === 'approved'"
        data-test="ads-decision-approve"
        @click="decide('approved')"
        >{{ t('ads.decisionPanel.approve') }}</v-btn
      >
      <v-btn
        :variant="current === 'changes_requested' ? 'flat' : 'outlined'"
        color="warning"
        class="text-none"
        prepend-icon="mdi-pencil-outline"
        :loading="busy"
        :aria-pressed="current === 'changes_requested'"
        data-test="ads-decision-changes"
        @click="decide('changes_requested')"
        >{{ t('ads.decisionPanel.changes') }}</v-btn
      >
    </div>
    <div v-else class="decision__sent" data-test="ads-decision-sent">
      <span
        class="ads-pill"
        :class="{
          'ads-pill--ok': current === 'approved',
          'ads-pill--warn': current === 'changes_requested',
        }"
        >{{
          current === 'approved'
            ? t('ads.decision.approved')
            : current === 'changes_requested'
              ? t('ads.decision.changes')
              : t('ads.decision.none')
        }}</span
      >
    </div>
    <p class="decision__line" data-test="ads-decision-line">{{ line }}</p>
    <DraftBy v-if="open && item.draft" :draft="item.draft" />
    <div v-if="open && current === 'changes_requested' && !noteOpen">
      <v-btn
        size="small"
        variant="text"
        class="text-none px-0"
        data-test="ads-decision-note-edit"
        @click="editNote = true"
        >{{ t('ads.decisionPanel.editNote') }}</v-btn
      >
    </div>
    <template v-if="open && current === 'changes_requested' && noteOpen">
      <v-textarea
        v-model="note"
        :label="t('ads.decisionPanel.note')"
        rows="2"
        auto-grow
        counter="2000"
        density="compact"
        variant="outlined"
        hide-details="auto"
        data-test="ads-decision-note"
      />
      <div class="decision__row">
        <v-btn
          size="small"
          variant="tonal"
          class="text-none"
          :loading="busy"
          :disabled="note.trim() === (item.draft?.note ?? '')"
          data-test="ads-decision-note-save"
          @click="decide('changes_requested')"
          >{{ t('ads.decisionPanel.saveNote') }}</v-btn
        >
      </div>
    </template>
    <v-btn
      v-if="open && current !== null"
      size="small"
      variant="text"
      class="text-none px-0"
      data-test="ads-decision-clear"
      @click="decide(null)"
      >{{ t('ads.decisionPanel.clear') }}</v-btn
    >
    <p
      v-if="failure"
      class="text-error text-body-2 mb-0"
      role="alert"
      data-test="ads-decision-error"
    >
      {{ t(failure) }}
    </p>
  </section>
</template>

<style scoped>
.decision {
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.decision__label {
  margin: 0;
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: rgb(var(--v-theme-text-tertiary));
}
.decision__buttons {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 8px;
}
.decision__line {
  margin: 0;
  font-size: 12px;
  color: rgb(var(--v-theme-text-tertiary));
}
.decision__row {
  display: flex;
  justify-content: flex-end;
}
</style>
