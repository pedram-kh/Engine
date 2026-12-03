<script setup lang="ts">
/**
 * PL-6.1 — "All remaining candidates": the creators of the wave who were invited or accepted and have not been decided on, as a tick
 * list with a count. A line says how many applications are still pending (they are closed from the campaign's Applications tab, not
 * here). One note for all ticked, one extra tick when the client approved any of them. After sending, a result list says who was
 * told and who was not, and why. The server decides each creator; a refusal on one never stops the others.
 */
import type { NotSelectedResult, WaveCreatorMarket, WaveCreatorSlot } from '@catalyst/api-client'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { creatorLabel } from '@/core/creators/creatorLabel'
import { strategyApi, type WaveScope } from '../api/strategy.api'
import {
  NOTE_MAX,
  anyClientApproved,
  noteCounterVisible,
  remainingSlots,
  resultCounts,
} from '../notSelectedLogic'
import { notSelectedReasonKey, strategyErrorMessage } from '../strategyErrors'

const props = defineProps<{
  modelValue: boolean
  scope: WaveScope
  markets: WaveCreatorMarket[]
}>()
const emit = defineEmits<{ 'update:modelValue': [value: boolean]; done: [] }>()

const { t } = useI18n()
const loading = ref(false)
const failed = ref<string | null>(null)
const remaining = ref<string[]>([])
const inWork = ref<string[]>([])
const pending = ref(0)
const ticked = ref<string[]>([])
const note = ref('')
const confirmed = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)
const results = ref<NotSelectedResult[] | null>(null)
const session = ref(0)

const slots = computed<WaveCreatorSlot[]>(() => remainingSlots(props.markets, remaining.value))
/** Creators already in Filming or later are listed but switched off (the server refuses them): they never count as ticked or tickable. */
const offered = computed<WaveCreatorSlot[]>(() =>
  slots.value.filter((s) => !inWork.value.includes(s.id)),
)
const clientApproved = computed(() => anyClientApproved(slots.value, ticked.value))
const length = computed(() => Array.from(note.value).length)
const tooLong = computed(() => length.value > NOTE_MAX)
const canSubmit = computed(
  () =>
    !saving.value &&
    !tooLong.value &&
    ticked.value.length > 0 &&
    (!clientApproved.value || confirmed.value),
)
const counts = computed(() => resultCounts(results.value ?? []))

function nameOf(id: string): string {
  const slot = props.markets.flatMap((m) => m.slots).find((s) => s.id === id)
  return slot === undefined ? id : creatorLabel(slot.creator, t, slot.slot_code)
}

async function load(): Promise<void> {
  loading.value = true
  failed.value = null
  try {
    const res = await strategyApi.notSelectedRemaining(props.scope)
    remaining.value = res.data.slots
    inWork.value = res.data.in_work ?? []
    pending.value = res.data.pending_applications
    ticked.value = []
  } catch (err) {
    failed.value = strategyErrorMessage(err, t)
  } finally {
    loading.value = false
  }
}

watch(
  () => props.modelValue,
  (open) => {
    session.value++
    if (!open) return
    note.value = ''
    confirmed.value = false
    saving.value = false
    error.value = null
    results.value = null
    remaining.value = []
    inWork.value = []
    ticked.value = []
    void load()
  },
  { immediate: true },
)

function toggle(id: string): void {
  ticked.value = ticked.value.includes(id)
    ? ticked.value.filter((x) => x !== id)
    : [...ticked.value, id]
}
function tickAll(): void {
  ticked.value = ticked.value.length === offered.value.length ? [] : offered.value.map((s) => s.id)
}

function close(): void {
  if (saving.value) return
  const finished = results.value !== null
  emit('update:modelValue', false)
  if (finished) emit('done')
}

async function submit(): Promise<void> {
  if (!canSubmit.value) return
  saving.value = true
  error.value = null
  try {
    const trimmed = note.value.trim()
    const res = await strategyApi.notSelectedMany(props.scope, {
      slots: ticked.value,
      note: trimmed === '' ? null : trimmed,
      ...(clientApproved.value ? { confirm_client_approved: confirmed.value } : {}),
    })
    results.value = res.meta.results
    pending.value = res.meta.pending_applications
  } catch (err) {
    error.value = strategyErrorMessage(err, t)
  } finally {
    saving.value = false
  }
}

function outcomeText(r: NotSelectedResult): string {
  if (r.outcome === 'told') return t('app.strategy.creators.notSelected.outcomeTold')
  if (r.outcome === 'ended_not_told') return t('app.strategy.creators.notSelected.outcomeEnded')
  return t('app.strategy.creators.notSelected.outcomeRefused', {
    reason: t(notSelectedReasonKey(r.code)),
  })
}
</script>

<template>
  <v-dialog
    :model-value="modelValue"
    max-width="560"
    persistent
    scrollable
    data-test="not-selected-bulk-dialog"
    @update:model-value="
      (v: boolean) => {
        if (!v) close()
      }
    "
  >
    <v-card :key="session">
      <v-card-title class="text-h6 text-wrap text-break pt-4 px-6">
        {{ t('app.strategy.creators.notSelected.bulkAction').replace('…', '') }}
      </v-card-title>
      <v-card-text class="px-6">
        <template v-if="results === null">
          <p class="text-body-2 mb-3" data-test="not-selected-bulk-intro">
            {{ t('app.strategy.creators.notSelected.bulkIntro') }}
          </p>
          <v-skeleton-loader v-if="loading" type="list-item, list-item" />
          <v-alert v-else-if="failed" type="error" variant="tonal" density="compact">
            {{ failed }}
          </v-alert>
          <template v-else>
            <p v-if="pending > 0" class="text-body-2 mb-3" data-test="not-selected-bulk-pending">
              <v-icon icon="mdi-information-outline" size="16" aria-hidden="true" />
              {{ t('app.strategy.creators.notSelected.bulkPending', { count: pending }) }}
            </p>
            <p
              v-if="slots.length === 0"
              class="text-body-2 text-medium-emphasis"
              data-test="not-selected-bulk-none"
            >
              {{ t('app.strategy.creators.notSelected.bulkNone') }}
            </p>
            <template v-else>
              <div class="bulk-head">
                <span class="text-body-2" data-test="not-selected-bulk-count">{{
                  t('app.strategy.creators.notSelected.bulkCount', {
                    count: ticked.length,
                    total: offered.length,
                  })
                }}</span>
                <v-btn
                  variant="text"
                  size="small"
                  data-test="not-selected-bulk-all"
                  @click="tickAll"
                >
                  {{ t('app.strategy.creators.notSelected.bulkAll') }}
                </v-btn>
              </div>
              <ul class="bulk-list" data-test="not-selected-bulk-list">
                <li v-for="s in slots" :key="s.id" class="bulk-row">
                  <v-checkbox
                    :model-value="ticked.includes(s.id)"
                    :disabled="inWork.includes(s.id)"
                    density="compact"
                    hide-details
                    :data-test="`not-selected-bulk-row-${s.id}`"
                    @update:model-value="toggle(s.id)"
                  >
                    <template #label>
                      <span class="text-body-2 text-break"
                        >{{ s.slot_code }} · {{ creatorLabel(s.creator, t, s.slot_code) }}</span
                      >
                    </template>
                  </v-checkbox>
                  <p
                    v-if="inWork.includes(s.id)"
                    class="bulk-reason text-caption text-medium-emphasis"
                    :data-test="`not-selected-bulk-reason-${s.id}`"
                  >
                    {{ t('app.strategy.creators.notSelected.rInWork') }}
                  </p>
                </li>
              </ul>
              <v-textarea
                v-model="note"
                :label="t('app.strategy.creators.notSelected.note')"
                :hint="t('app.strategy.creators.notSelected.noteHint', { max: NOTE_MAX })"
                persistent-hint
                variant="outlined"
                density="comfortable"
                rows="2"
                auto-grow
                :counter="noteCounterVisible(length) ? NOTE_MAX : undefined"
                :error-messages="
                  tooLong ? [t('app.strategy.validation.tooLong', { max: NOTE_MAX })] : []
                "
                class="mt-3"
                data-test="not-selected-bulk-note"
              />
              <v-alert
                v-if="clientApproved"
                type="warning"
                variant="tonal"
                density="compact"
                class="mt-3"
                data-test="not-selected-bulk-client-warning"
              >
                {{ t('app.strategy.creators.notSelected.clientWarning') }}
                <v-checkbox
                  v-model="confirmed"
                  :label="t('app.strategy.creators.notSelected.clientConfirm')"
                  density="compact"
                  hide-details
                  data-test="not-selected-bulk-client-confirm"
                />
              </v-alert>
            </template>
          </template>
        </template>
        <template v-else>
          <p class="text-body-2 mb-3" data-test="not-selected-bulk-summary">
            {{
              t('app.strategy.creators.notSelected.resultSummary', {
                told: counts.told,
                notTold: counts.notTold,
              })
            }}
          </p>
          <ul class="bulk-list" data-test="not-selected-bulk-results">
            <li
              v-for="r in results"
              :key="r.slot"
              class="bulk-result"
              :data-outcome="r.outcome"
              :data-test="`not-selected-bulk-result-${r.slot}`"
            >
              <span class="text-body-2 text-break font-weight-medium">{{ nameOf(r.slot) }}</span>
              <span class="text-body-2 text-medium-emphasis">{{ outcomeText(r) }}</span>
            </li>
          </ul>
          <p
            v-if="pending > 0"
            class="text-body-2 mt-3"
            data-test="not-selected-bulk-pending-after"
          >
            {{ t('app.strategy.creators.notSelected.bulkPending', { count: pending }) }}
          </p>
        </template>
      </v-card-text>
      <v-alert
        v-if="error"
        class="mx-6 mb-3"
        type="error"
        variant="tonal"
        density="compact"
        role="alert"
        data-test="not-selected-bulk-error"
      >
        {{ error }}
      </v-alert>
      <v-card-actions class="px-6 pb-4">
        <v-spacer />
        <template v-if="results === null">
          <v-btn
            variant="text"
            :disabled="saving"
            data-test="not-selected-bulk-cancel"
            @click="close"
          >
            {{ t('app.strategy.cancel') }}
          </v-btn>
          <v-btn
            color="primary"
            variant="flat"
            :loading="saving"
            :disabled="!canSubmit"
            data-test="not-selected-bulk-submit"
            @click="submit"
          >
            {{ t('app.strategy.creators.notSelected.submit') }}
          </v-btn>
        </template>
        <v-btn
          v-else
          color="primary"
          variant="flat"
          data-test="not-selected-bulk-done"
          @click="close"
        >
          {{ t('app.strategy.creators.notSelected.done') }}
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.bulk-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}
.bulk-list {
  list-style: none;
  margin: 0;
  padding: 0;
  max-height: 280px;
  overflow-y: auto;
  overflow-x: hidden;
}
.bulk-row {
  min-height: 36px;
}
.bulk-row :deep(.v-label) {
  white-space: normal;
  overflow-wrap: anywhere;
  min-width: 0;
}
.bulk-reason {
  margin: 0 0 6px 40px;
  overflow-wrap: anywhere;
}
.bulk-result {
  display: flex;
  flex-direction: column;
  gap: 2px;
  padding: 6px 0;
  border-bottom: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}
</style>
