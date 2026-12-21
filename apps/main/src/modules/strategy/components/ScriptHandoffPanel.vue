<script setup lang="ts">
/**
 * Staging walk C4, C8 and C10 — the brief of the open script's creator, above the script. Before the send it is there only when the creator
 * AND every script of theirs are approved ("Ready to send to the creator", with "Send brief to <name>": the same dialog as on the creator
 * card, for admins and managers). After the send it says where the brief stands, offers "Review footage" once there is footage to look at,
 * and where the editing of THIS script is. Without the hand-off flag the server sends no `handoff`, and the page gains no node.
 */
import type { ScriptRailCreator } from '@catalyst/api-client'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { creatorLabel } from '@/core/creators/creatorLabel'
import AgencyStatusPill from '@/modules/agency/components/AgencyStatusPill.vue'
import type { WaveScope } from '../api/strategy.api'
import { canReviewFootage, footageChip } from '../footageLogic'
import { actionsFor, chipKey, chipTone } from '../handoffLogic'
import EditingStateLines from './EditingStateLines.vue'
import FootageReviewDialog from './FootageReviewDialog.vue'
import HandoffSendDialog from './HandoffSendDialog.vue'

const props = defineProps<{
  creator: ScriptRailCreator
  scriptId: string
  scope: WaveScope
  canManage: boolean
}>()
const emit = defineEmits<{ changed: [] }>()
const { t } = useI18n()

const h = computed(() => props.creator.handoff)
const name = computed(() => creatorLabel(props.creator.creator, t, props.creator.slot_code))
const chip = computed(() => (h.value === undefined ? 'notReady' : chipKey(h.value)))
const ready = computed(() => chip.value === 'ready')
const actions = computed(() => actionsFor(h.value, props.canManage))
const live = computed(
  () => h.value !== undefined && h.value.state !== 'not_sent' && h.value.state !== 'declined',
)
const footage = computed(() => (live.value ? h.value?.footage : undefined))
const footageView = computed(() => footageChip(footage.value))
const target = computed(() => ({ id: props.creator.id, name: name.value }))

const sendOpen = ref(false)
const footageOpen = ref(false)
const notice = ref<string | null>(null)

function onSent(): void {
  notice.value = t('app.strategy.handoff.sent', { name: name.value })
  emit('changed')
}
</script>

<template>
  <section
    class="shp agency-card"
    :aria-label="t('app.strategy.handoff.label')"
    data-test="script-handoff"
    :data-handoff="chip"
  >
    <div class="shp__row">
      <span class="shp__label">{{ t('app.strategy.handoff.label') }}</span>
      <AgencyStatusPill
        :tone="chipTone(chip)"
        :label="
          ready ? t('app.strategy.handoff.script.ready') : t(`app.strategy.handoff.chip.${chip}`)
        "
        data-test="script-handoff-chip"
      />
      <span
        v-if="live && h?.update_pending"
        class="shp__note"
        data-test="script-handoff-update-pending"
        >{{ t('app.strategy.handoff.updatePending') }}</span
      >
      <v-btn
        v-if="actions.send"
        class="shp__action text-none"
        color="primary"
        variant="flat"
        size="small"
        data-test="script-handoff-send"
        @click="sendOpen = true"
        ><span class="shp__action-text">{{
          t('app.strategy.handoff.script.send', { name })
        }}</span></v-btn
      >
    </div>

    <div v-if="live" class="shp__row" data-test="script-footage">
      <span class="shp__label">{{ t('app.strategy.footage.label') }}</span>
      <AgencyStatusPill
        :tone="footageView.tone"
        :label="t(`app.strategy.footage.chip.${footageView.key}`, footageView.params)"
        data-test="script-footage-chip"
      />
      <v-btn
        v-if="canReviewFootage(footage)"
        class="shp__action text-none"
        color="primary"
        variant="tonal"
        size="small"
        data-test="script-footage-review"
        @click="footageOpen = true"
        >{{ t('app.strategy.footage.review') }}</v-btn
      >
    </div>

    <div
      v-if="(h?.editing ?? []).some((l) => l.script === scriptId)"
      class="shp__row"
      data-test="script-editing"
    >
      <span class="shp__label">{{ t('app.strategy.handoff.editing.label') }}</span>
      <EditingStateLines
        :lines="h?.editing ?? []"
        :script="scriptId"
        :brand-id="scope.brandId"
        :wave-id="scope.waveId"
      />
    </div>

    <p v-if="notice" class="shp__notice" role="status" data-test="script-handoff-notice">
      <v-icon icon="mdi-check-circle-outline" size="16" aria-hidden="true" />{{ notice }}
    </p>

    <HandoffSendDialog
      v-if="canManage"
      v-model="sendOpen"
      :scope="scope"
      :row="creator"
      mode="send"
      @done="onSent"
    />
    <FootageReviewDialog
      v-if="live"
      v-model="footageOpen"
      :scope="scope"
      :target="target"
      @changed="emit('changed')"
    />
  </section>
</template>

<style scoped>
.shp {
  display: flex;
  flex-direction: column;
  gap: 10px;
  padding: 12px 16px;
}
.shp__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 10px;
  min-width: 0;
}
.shp__label {
  min-width: 64px;
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.6px;
  text-transform: uppercase;
  color: rgb(var(--v-theme-on-surface-variant));
}
.shp__note {
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.shp__action {
  max-width: 100%;
  margin-left: auto;
}
.shp__action-text {
  overflow: hidden;
  text-overflow: ellipsis;
}
.shp__notice {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: 13px;
  color: rgb(var(--v-theme-success-text, var(--v-theme-success)));
}
</style>
