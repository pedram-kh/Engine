<script setup lang="ts">
/**
 * PL-3.3 — the versions of one script. The list (newest first): the number, the date, who sent it, the client's newest decision on it
 * and what they wrote. "Open" shows that version READ-ONLY (a banner says it is frozen; there is no field to edit) beside what
 * changed in the live script since. Opening it does not touch the live script or its status. Names, comments and notes are text.
 */
import type {
  ScriptRecordedDecision,
  ScriptVersion,
  ScriptVersionSummary,
  WaveScript,
} from '@catalyst/api-client'
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { creatorLabel } from '@/core/creators/creatorLabel'
import { strategyApi, type WaveScope } from '../api/strategy.api'
import { newestDecision } from '../scriptReviewLogic'
import { strategyErrorMessage } from '../strategyErrors'
import { useClientFeatures } from '../client/useClientFeatures'
import { rowOfScript, whoLabel } from '../client/standing'
import ScriptDecisionBadge from './ScriptDecisionBadge.vue'
import ScriptVersionView from './ScriptVersionView.vue'

const props = defineProps<{
  modelValue: boolean
  scope: WaveScope
  scriptId: string
  /** The live script, for the "changed since" marks. */
  live: WaveScript | null
  label: string
  /** Bumped by the editor when a decision was recorded, so an open list reads again. */
  reloadKey: number
}>()
const emit = defineEmits<{ 'update:modelValue': [value: boolean] }>()
const { t, locale } = useI18n()
const clientOn = useClientFeatures()

const session = ref(0)
const list = ref<ScriptVersionSummary[]>([])
const loading = ref(false)
const error = ref<string | null>(null)
const open = ref<ScriptVersion | null>(null)
const opening = ref<number | null>(null)
/** The newest recorded answer of each version that has one, with its comment (the list itself carries only the status). */
const answers = ref<Record<number, ScriptRecordedDecision | undefined>>({})
let ticket = 0

const when = (iso: string): string =>
  new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium', timeStyle: 'short' }).format(
    new Date(iso),
  )

async function loadList(): Promise<void> {
  const mine = ++ticket
  loading.value = true
  error.value = null
  try {
    const res = await strategyApi.scriptVersions(props.scope, props.scriptId)
    if (mine === ticket) {
      list.value = res.data
      void loadAnswers(mine, res.data)
    }
  } catch (err) {
    if (mine === ticket) error.value = strategyErrorMessage(err, t)
  } finally {
    if (mine === ticket) loading.value = false
  }
}

async function loadAnswers(mine: number, versions: ScriptVersionSummary[]): Promise<void> {
  const found: Record<number, ScriptRecordedDecision | undefined> = {}
  await Promise.all(
    versions
      .filter((v) => v.decision !== null)
      .map(async (v) => {
        try {
          const one = (await strategyApi.scriptVersion(props.scope, props.scriptId, v.number)).data
          found[v.number] = newestDecision(one.decisions) ?? undefined
        } catch {
          // The row still shows the badge and the name; only the comment is missing.
        }
      }),
  )
  if (mine === ticket) answers.value = found
}

async function openVersion(n: number): Promise<void> {
  if (opening.value !== null) return
  opening.value = n
  error.value = null
  try {
    open.value = (await strategyApi.scriptVersion(props.scope, props.scriptId, n)).data
  } catch (err) {
    error.value = strategyErrorMessage(err, t)
  } finally {
    opening.value = null
  }
}

watch(
  () => props.modelValue,
  (on) => {
    session.value++
    ticket++
    open.value = null
    opening.value = null
    if (on) void loadList()
  },
)
watch(
  () => props.reloadKey,
  () => {
    if (props.modelValue) void loadList()
  },
)

function close(): void {
  emit('update:modelValue', false)
}
function who(v: ScriptVersionSummary): string {
  const name = v.sent_by.name ?? t('app.strategy.scripts.review.versions.someone')
  return t('app.strategy.scripts.review.versions.sentBy', { name, when: when(v.sent_at) })
}
function forName(v: ScriptVersionSummary): string | null {
  if (v.for_current_creator || v.creator === null) return null
  return t('app.strategy.scripts.review.versions.sentFor', {
    name: creatorLabel(v.creator, t, t('app.strategy.creators.card.unnamed')),
  })
}
</script>

<template>
  <v-dialog
    :model-value="modelValue"
    max-width="760"
    persistent
    scrollable
    data-test="script-versions-dialog"
    @update:model-value="
      (v: boolean) => {
        if (!v) close()
      }
    "
  >
    <v-card :key="session">
      <v-card-title class="text-h6 text-wrap text-break pt-4 px-6">{{
        open === null
          ? t('app.strategy.scripts.review.versions.title', { label })
          : t('app.strategy.scripts.review.versions.versionTitle', { v: open.number })
      }}</v-card-title>
      <v-card-text class="px-6">
        <v-alert
          v-if="error !== null"
          type="error"
          variant="tonal"
          density="compact"
          class="mb-3"
          data-test="script-versions-error"
          >{{ error }}</v-alert
        >

        <template v-if="open === null">
          <v-skeleton-loader v-if="loading" type="list-item-two-line" />
          <p
            v-else-if="list.length === 0 && error === null"
            class="text-body-2 mb-0"
            data-test="script-versions-empty"
          >
            {{ t('app.strategy.scripts.review.versions.empty') }}
          </p>
          <ul v-else class="vlist" data-test="script-versions-list">
            <li
              v-for="v in list"
              :key="v.id"
              class="vlist__row"
              :data-test="`script-version-row-${v.number}`"
            >
              <div class="vlist__main">
                <span class="vlist__num">v{{ v.number }}</span>
                <span class="vlist__who">{{ who(v) }}</span>
                <span v-if="forName(v) !== null" class="vlist__for">{{ forName(v) }}</span>
                <ScriptDecisionBadge
                  :kind="v.decision === null ? 'waiting' : v.decision.status"
                  :data-test="`script-version-decision-${v.number}`"
                />
                <span v-if="v.decision !== null" class="vlist__who">{{
                  v.decision.client_name
                }}</span>
                <p
                  v-if="answers[v.number]?.comment"
                  class="vlist__comment"
                  :data-test="`script-version-comment-${v.number}`"
                >
                  {{ answers[v.number]?.comment }}
                </p>
              </div>
              <v-btn
                variant="outlined"
                size="small"
                :loading="opening === v.number"
                :data-test="`script-version-open-${v.number}`"
                @click="openVersion(v.number)"
                >{{ t('app.strategy.scripts.review.versions.openOne') }}</v-btn
              >
            </li>
          </ul>
        </template>

        <template v-else>
          <div class="frozen" role="note" data-test="script-version-frozen">
            <v-icon icon="mdi-lock-outline" size="16" aria-hidden="true" />
            <span>{{ t('app.strategy.scripts.review.versions.frozen', { v: open.number }) }}</span>
          </div>
          <p class="vlist__who mb-3" data-test="script-version-sent">{{ who(open) }}</p>
          <p v-if="open.decisions.length === 0" class="mb-3" data-test="script-version-waiting">
            <ScriptDecisionBadge kind="waiting" />
          </p>
          <ul v-if="open.decisions.length > 0" class="dlist" data-test="script-version-decisions">
            <li v-for="d in open.decisions" :key="d.id" class="dlist__row">
              <ScriptDecisionBadge :kind="d.status" />
              {{ clientOn ? whoLabel(rowOfScript(d), t) : d.client_name }} ·
              {{ when(d.recorded_at) }}
              <span v-if="clientOn && d.by === 'agency' && d.behalf_reason" class="dlist__text">{{
                t('app.strategy.standing.reason', { reason: d.behalf_reason })
              }}</span>
              <p v-if="d.comment" class="dlist__text" data-test="script-version-comment">
                {{ d.comment }}
              </p>
              <p v-else-if="d.comment_removed" class="dlist__text dlist__text--removed">
                {{ t('app.strategy.scripts.review.versions.commentRemoved') }}
              </p>
              <p v-if="d.note" class="dlist__text">{{ d.note }}</p>
            </li>
          </ul>
          <ScriptVersionView :snapshot="open.snapshot" :live="live" />
        </template>
      </v-card-text>
      <v-card-actions class="px-6 pb-4">
        <v-btn
          v-if="open !== null"
          variant="text"
          prepend-icon="mdi-arrow-left"
          data-test="script-version-back"
          @click="open = null"
          >{{ t('app.strategy.scripts.review.versions.back') }}</v-btn
        >
        <v-spacer />
        <v-btn variant="text" data-test="script-versions-close" @click="close">{{
          t('app.strategy.scripts.review.versions.close')
        }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.vlist,
.dlist {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin: 0 0 12px;
  padding: 0;
  list-style: none;
}
.vlist__row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 10px 12px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 10px;
}
.vlist__main {
  flex: 1 1 auto;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 10px;
  min-width: 0;
}
.vlist__num {
  font-weight: 700;
}
.vlist__who,
.vlist__for,
.vlist__none {
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
  overflow-wrap: anywhere;
}
.vlist__comment {
  flex: 1 0 100%;
  margin: 2px 0 0;
  font-size: 13px;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.frozen {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 10px;
  padding: 8px 12px;
  border: 1px dashed rgb(var(--v-theme-border-color));
  border-radius: 8px;
  background: rgb(var(--v-theme-surface-bright));
  font-size: 13px;
  font-weight: 600;
}
.dlist__row {
  padding: 8px 12px;
  border-radius: 8px;
  background: rgb(var(--v-theme-surface-bright));
  font-size: 13px;
}
.dlist__text {
  margin: 4px 0 0;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.dlist__text--removed {
  font-style: italic;
  color: rgb(var(--v-theme-on-surface-variant));
}
</style>
