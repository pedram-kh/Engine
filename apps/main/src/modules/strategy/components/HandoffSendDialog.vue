<script setup lang="ts">
/**
 * PL-6.2 — "Send the brief" for one creator, and "Change dates" for a brief already sent (admin and manager; the caller shows the
 * buttons to nobody else). There is no frame for it: it is built from the design system (a dialog like "Tell them they were not
 * selected").
 *
 * Send: the creator, the scripts that will go (each with the Q10 note when a language of the market has no text: the creator then
 * receives English only), the three editable dates, the wave's "Notes for creators", and the checks. The exclusivity BLOCK is a plain
 * refusal with no way past; a WARNING (a hold that ends before filming, dates the creator blocked) needs a second step, "Send
 * anyway". No contract tick and no contract wording: nothing is signed here.
 *
 * Every name, note and date is drawn as text (never as markup). The dates are the creator's own calendar days; the server decides.
 */
import type {
  HandoffPreview,
  HandoffSendDates,
  HandoffWarning,
  WaveCreatorSlot,
} from '@catalyst/api-client'
import { ApiError } from '@catalyst/api-client'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { creatorLabel } from '@/core/creators/creatorLabel'
import { strategyApi, type WaveScope } from '../api/strategy.api'
import HandoffDateField from './HandoffDateField.vue'
import {
  dateProblems,
  dayLabel,
  isBlocked,
  languageName,
  otherWorkWithin,
  localToday,
  sendableScripts,
  toSendDates,
  warningKey,
  warningsOf,
  type DateField,
} from '../handoffLogic'
import { strategyErrorMessage } from '../strategyErrors'

const props = defineProps<{
  modelValue: boolean
  scope: WaveScope
  row: WaveCreatorSlot | null
  mode: 'send' | 'dates'
}>()
const emit = defineEmits<{
  'update:modelValue': [value: boolean]
  done: [meta: { kind: 'sent' | 'dates'; name: string }]
}>()

const { t, locale } = useI18n()

const FIELDS: { field: DateField; key: string }[] = [
  { field: 'ack_due_on', key: 'ack' },
  { field: 'film_due_on', key: 'film' },
  { field: 'upload_due_on', key: 'upload' },
]

const preview = ref<HandoffPreview | null>(null)
const loading = ref(false)
const loadFailed = ref(false)
const dates = ref<HandoffSendDates>({ ack_due_on: '', film_due_on: '', upload_due_on: '' })
const original = ref<HandoffSendDates>({ ack_due_on: '', film_due_on: '', upload_due_on: '' })
/** The warnings the preview or the server's 409 named; with any, the primary button reads "Send anyway". */
const warnings = ref<HandoffWarning[]>([])
const refusal = ref<string | null>(null)
const blockedHere = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)
const submitted = ref(false)
const session = ref(0)

const name = computed(() =>
  props.row === null ? '' : creatorLabel(props.row.creator, t, props.row.slot_code),
)
const today = localToday()

watch(
  () => props.modelValue,
  async (open) => {
    session.value++
    if (!open) return
    preview.value = null
    loadFailed.value = false
    warnings.value = []
    refusal.value = null
    blockedHere.value = false
    saving.value = false
    error.value = null
    submitted.value = false
    const row = props.row
    if (row === null) return
    if (props.mode === 'dates') {
      const d = row.handoff?.dates
      dates.value = d === undefined ? { ...dates.value } : toSendDates(d)
      original.value = { ...dates.value }
      return
    }
    loading.value = true
    const mine = session.value
    try {
      const res = await strategyApi.briefPreview(props.scope, row.id)
      if (mine !== session.value) return
      preview.value = res.data
      dates.value = { ...res.data.dates }
      original.value = { ...res.data.dates }
      warnings.value = res.data.warnings
      blockedHere.value = res.data.blocked !== null
    } catch {
      if (mine === session.value) loadFailed.value = true
    } finally {
      if (mine === session.value) loading.value = false
    }
  },
  { immediate: true },
)

const blocked = computed(() => blockedHere.value || isBlocked(preview.value))
const unchanged = computed<DateField[]>(() =>
  FIELDS.map((f) => f.field).filter((f) => dates.value[f] === original.value[f]),
)
/** "Change dates" leaves a passed date that nobody touched alone; a brief being SENT may carry no past date at all (staging walk B3). */
const problems = computed(() =>
  dateProblems(dates.value, today, props.mode === 'dates' ? unchanged.value : []),
)
const usualPassed = computed(
  () =>
    props.mode === 'send' &&
    (original.value.film_due_on === '' || original.value.upload_due_on === '') &&
    (dates.value.film_due_on === '' || dates.value.upload_due_on === ''),
)
const problemOf = (field: DateField): string[] => {
  const p = problems.value.find((x) => x.field === field)
  if (p === undefined || (!submitted.value && p.key !== 'order' && p.key !== 'past')) return []
  return [t(`app.strategy.handoff.dates.${p.key}`)]
}
const scripts = computed(() => preview.value?.scripts ?? [])
const check = computed(() => (preview.value === null ? null : sendableScripts(preview.value)))
const canSend = computed(
  () =>
    props.mode === 'send' &&
    preview.value !== null &&
    preview.value.ready &&
    !blocked.value &&
    check.value?.allHaveText === true &&
    !saving.value,
)
/** F2: work the creator already has on another campaign inside these dates: shown as information, with no extra click. */
const otherWork = computed(() =>
  props.mode === 'send'
    ? otherWorkWithin(preview.value?.other_work, today, dates.value.upload_due_on || today)
    : [],
)
const anyway = computed(() => warnings.value.length > 0)
const canSubmit = computed(() => (props.mode === 'dates' ? !saving.value : canSend.value))

const missingText = (codes: string[]): string =>
  codes.map((c) => languageName(c, String(locale.value))).join(', ')

function close(): void {
  if (!saving.value) emit('update:modelValue', false)
}

async function submit(): Promise<void> {
  const row = props.row
  if (row === null || !canSubmit.value) return
  submitted.value = true
  if (problems.value.length > 0) return
  saving.value = true
  error.value = null
  try {
    if (props.mode === 'dates') {
      const changed: Partial<HandoffSendDates> = {}
      for (const { field } of FIELDS) {
        if (dates.value[field] !== original.value[field]) changed[field] = dates.value[field]
      }
      if (Object.keys(changed).length === 0) {
        emit('update:modelValue', false)
        return
      }
      await strategyApi.changeBriefDates(props.scope, row.id, changed)
      emit('done', { kind: 'dates', name: name.value })
    } else {
      await strategyApi.sendBrief(props.scope, row.id, {
        ...dates.value,
        ...(anyway.value ? { acknowledge_warnings: true } : {}),
      })
      emit('done', { kind: 'sent', name: name.value })
    }
    emit('update:modelValue', false)
  } catch (err) {
    if (err instanceof ApiError && err.code === 'handoff.warnings_unacknowledged') {
      // A date the person changed produced a warning the preview did not: show it, and ask for the second step.
      warnings.value = warningsOf(err.details[0]?.meta)
      return
    }
    if (err instanceof ApiError && err.code === 'handoff.exclusive_elsewhere') {
      blockedHere.value = true
      refusal.value = strategyErrorMessage(err, t)
      return
    }
    error.value = strategyErrorMessage(err, t)
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <v-dialog
    :model-value="modelValue"
    max-width="560"
    persistent
    scrollable
    data-test="handoff-dialog"
    @update:model-value="
      (v: boolean) => {
        if (!v) close()
      }
    "
  >
    <v-card :key="session">
      <v-card-title class="text-h6 text-wrap text-break pt-4 px-6" data-test="handoff-title">
        {{
          mode === 'send'
            ? t('app.strategy.handoff.dialog.title', { name })
            : t('app.strategy.handoff.datesDialog.title', { name })
        }}
      </v-card-title>
      <v-card-text class="px-6">
        <v-skeleton-loader v-if="loading" type="paragraph, paragraph" data-test="handoff-loading" />
        <v-alert
          v-else-if="loadFailed"
          type="error"
          variant="tonal"
          density="compact"
          role="alert"
          data-test="handoff-load-error"
        >
          {{ t('app.strategy.errors.loadFailed') }}
        </v-alert>
        <template v-else>
          <template v-if="mode === 'send' && preview">
            <p class="text-body-2 mb-3 text-break" data-test="handoff-who">
              {{ t('app.strategy.handoff.dialog.who', { name }) }}
            </p>
            <!-- An applicant who has not been told yet: sending the brief is what tells them (fix of 2026-12-17). -->
            <p
              v-if="row?.not_told_yet === true"
              class="text-body-2 text-medium-emphasis mb-3 text-break"
              data-test="handoff-untold"
            >
              {{ t('app.strategy.handoff.dialog.untold', { name }) }}
            </p>

            <h3 class="hd-h">{{ t('app.strategy.handoff.dialog.scripts') }}</h3>
            <ul class="hd-scripts mb-4" data-test="handoff-scripts">
              <li v-for="s in scripts" :key="s.number" :data-test="`handoff-script-${s.number}`">
                <span class="hd-scripts__name">{{
                  t('app.strategy.handoff.dialog.scriptLine', {
                    number: s.number,
                    version: s.version ?? 0,
                  })
                }}</span>
                <span v-if="!s.approved" class="hd-scripts__warn">{{
                  t('app.strategy.handoff.dialog.notApproved')
                }}</span>
                <span v-else-if="!s.has_text" class="hd-scripts__warn">{{
                  t('app.strategy.handoff.errors.noText')
                }}</span>
                <span
                  v-else-if="s.languages_missing.length > 0"
                  class="hd-scripts__note"
                  :data-test="`handoff-language-note-${s.number}`"
                  >{{
                    t('app.strategy.handoff.dialog.englishOnly', {
                      languages: missingText(s.languages_missing),
                    })
                  }}</span
                >
              </li>
            </ul>

            <v-alert
              v-if="!preview.ready"
              type="warning"
              variant="tonal"
              density="compact"
              class="mb-3"
              data-test="handoff-not-ready"
            >
              {{ t('app.strategy.handoff.errors.notReady') }}
            </v-alert>
          </template>

          <h3 class="hd-h">{{ t('app.strategy.handoff.dialog.dates') }}</h3>
          <p
            v-if="usualPassed && preview !== null"
            class="hd-passed mb-2"
            role="status"
            data-test="handoff-dates-passed"
          >
            <v-icon icon="mdi-calendar-alert" size="16" aria-hidden="true" />
            {{ t('app.strategy.handoff.dates.usualPassed') }}
          </p>
          <div class="hd-dates mb-3">
            <HandoffDateField
              v-for="f in FIELDS"
              :key="f.field"
              v-model="dates[f.field]"
              :label="t(`app.strategy.handoff.dates.${f.key}`)"
              :errors="problemOf(f.field)"
              :disabled="saving"
              hide-details="auto"
              :data-test="`handoff-date-${f.key}`"
            />
          </div>

          <p
            v-if="mode === 'send' && preview?.notes"
            class="hd-notes mb-3"
            data-test="handoff-notes"
          >
            <span class="hd-notes__label">{{ t('app.strategy.handoff.panel.notes') }}</span>
            {{ preview.notes }}
          </p>

          <!-- Information only (blue, calendar icon): never a warning and never a refusal. -->
          <v-alert
            v-for="r in otherWork"
            :key="`${r.from}|${r.to}`"
            type="info"
            variant="tonal"
            density="compact"
            icon="mdi-calendar-blank"
            class="mb-3"
            data-test="handoff-other-work"
          >
            {{
              t('app.strategy.handoff.otherWork', { from: dayLabel(r.from), to: dayLabel(r.to) })
            }}
          </v-alert>

          <v-alert
            v-if="blocked"
            type="error"
            variant="tonal"
            density="compact"
            class="mb-3"
            role="alert"
            data-test="handoff-blocked"
          >
            {{ refusal ?? t('app.strategy.handoff.errors.exclusive') }}
          </v-alert>
          <v-alert
            v-else-if="mode === 'send' && warnings.length > 0"
            type="warning"
            variant="tonal"
            density="compact"
            class="mb-3"
            data-test="handoff-warnings"
          >
            <ul class="hd-warnings">
              <li v-for="w in warnings" :key="w.code" :data-test="`handoff-warning-${w.code}`">
                {{ t(`app.strategy.handoff.${warningKey(w)}`) }}
                <template v-if="w.code === 'blocked_dates'">
                  <span v-for="b in w.blocks" :key="b.starts_at" class="hd-warnings__range">
                    {{ dayLabel(b.starts_at.slice(0, 10)) }} –
                    {{ dayLabel(b.ends_at.slice(0, 10)) }}
                  </span>
                </template>
              </li>
            </ul>
          </v-alert>
        </template>
      </v-card-text>
      <v-alert
        v-if="error"
        class="mx-6 mb-3"
        type="error"
        variant="tonal"
        density="compact"
        role="alert"
        data-test="handoff-error"
      >
        {{ error }}
      </v-alert>
      <v-card-actions class="px-6 pb-4">
        <v-spacer />
        <v-btn variant="text" :disabled="saving" data-test="handoff-cancel" @click="close">
          {{ t('app.strategy.cancel') }}
        </v-btn>
        <v-btn
          v-if="!blocked || mode === 'dates'"
          color="primary"
          variant="flat"
          :loading="saving"
          :disabled="!canSubmit || loading || loadFailed"
          data-test="handoff-submit"
          @click="submit"
        >
          {{
            mode === 'dates'
              ? t('app.strategy.handoff.datesDialog.submit')
              : anyway
                ? t('app.strategy.handoff.dialog.sendAnyway')
                : t('app.strategy.handoff.send')
          }}
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.hd-h {
  margin: 0 0 6px;
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.6px;
  text-transform: uppercase;
  color: rgb(var(--v-theme-on-surface-variant));
}
.hd-scripts {
  margin: 0;
  padding: 0;
  list-style: none;
  display: flex;
  flex-direction: column;
  gap: 6px;
  font-size: 14px;
}
.hd-scripts li {
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.hd-scripts__name {
  font-weight: 600;
}
.hd-scripts__note,
.hd-scripts__warn {
  font-size: 12px;
  line-height: 1.4;
  color: rgb(var(--v-theme-on-surface-variant));
}
.hd-scripts__warn {
  color: rgb(var(--v-theme-warning));
}
.hd-dates {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
  gap: 12px;
}
.hd-passed {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: 13px;
  color: rgb(var(--v-theme-warning));
}
.hd-notes {
  margin: 0;
  font-size: 13px;
  line-height: 1.45;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.hd-notes__label {
  display: block;
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.6px;
  text-transform: uppercase;
  color: rgb(var(--v-theme-on-surface-variant));
}
.hd-warnings {
  margin: 0;
  padding-left: 18px;
}
.hd-warnings__range {
  display: block;
  font-size: 12px;
}
</style>
