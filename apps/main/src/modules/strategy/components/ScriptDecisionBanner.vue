<script setup lang="ts">
/**
 * PL-3.3 fix 1 — the client's answer on the latest sent version, directly under the workflow bar. Approved: green. Changes
 * requested: amber, with the client's comment in full (plain text, wrapped; a long one scrolls inside the banner). Nothing is shown
 * while a version waits for an answer, and a scrubbed comment shows nothing beyond the decision itself. The summary of a version
 * carries no comment, so the latest version is read here and again whenever the status, the version or `reloadKey` changes.
 */
import type { ScriptRecordedDecision, WaveScript } from '@catalyst/api-client'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { strategyApi, type WaveScope } from '../api/strategy.api'
import { useClientFeatures } from '../client/useClientFeatures'
import { rowOfScript, whoLabel } from '../client/standing'
import { newestDecision } from '../scriptReviewLogic'

const props = defineProps<{
  scope: WaveScope
  scriptId: string
  status: WaveScript['status']
  review: WaveScript['review']
  /** Bumped by the editor after a send, a move or a recorded decision. */
  reloadKey: number
}>()
const { t, locale } = useI18n()
const clientOn = useClientFeatures()

const decision = ref<ScriptRecordedDecision | null>(null)
const shownVersion = ref<number | null>(null)
let ticket = 0

const answered = computed(
  () =>
    (props.status === 'approved' || props.status === 'changes_requested') &&
    props.review.latest_version !== null,
)

async function load(): Promise<void> {
  const mine = ++ticket
  const n = props.review.latest_version
  if (!answered.value || n === null) {
    decision.value = null
    shownVersion.value = null
    return
  }
  try {
    const one = (await strategyApi.scriptVersion(props.scope, props.scriptId, n)).data
    if (mine !== ticket) return
    decision.value = newestDecision(one.decisions)
    shownVersion.value = n
  } catch {
    // No banner is better than a wrong one; the bar and the versions list still say what the status is.
    if (mine === ticket) decision.value = null
  }
}

watch(
  () => [props.status, props.review.latest_version, props.reloadKey, props.scriptId],
  () => void load(),
  { immediate: true },
)

const when = (iso: string): string =>
  new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium', timeStyle: 'short' }).format(
    new Date(iso),
  )

// Zero-or-one lists keep the banner out of the page (no empty node) when there is nothing to say.
const items = computed(() => (answered.value && decision.value !== null ? [1] : []))
const approved = computed(() => decision.value?.status === 'approved')
const editedNote = computed(
  () => approved.value && props.review.edited_since_version && shownVersion.value !== null,
)
</script>

<template>
  <div
    v-for="n in items"
    :key="`decision-${n}`"
    class="dban"
    :class="approved ? 'dban--approved' : 'dban--changes'"
    role="status"
    :data-status="decision?.status"
    data-test="script-decision-banner"
  >
    <v-icon
      :icon="approved ? 'mdi-check-circle-outline' : 'mdi-message-alert-outline'"
      size="18"
      aria-hidden="true"
    />
    <div class="dban__body">
      <p class="dban__title" data-test="script-decision-title">
        {{
          t(
            approved
              ? 'app.strategy.scripts.review.banner.approved'
              : 'app.strategy.scripts.review.banner.changes',
            { v: shownVersion },
          )
        }}
      </p>
      <p v-if="decision && !clientOn" class="dban__who" data-test="script-decision-who">
        {{
          t('app.strategy.scripts.review.banner.who', {
            client: decision.client_name,
            name: decision.recorded_by.name ?? t('app.strategy.scripts.review.versions.someone'),
            when: when(decision.recorded_at),
          })
        }}
      </p>
      <p v-else-if="decision" class="dban__who" data-test="script-decision-who">
        {{ whoLabel(rowOfScript(decision), t) }} · {{ when(decision.recorded_at) }}
      </p>
      <p
        v-if="clientOn && decision?.by === 'agency' && decision.behalf_reason"
        class="dban__who"
        data-test="script-decision-reason"
      >
        {{ t('app.strategy.standing.reason', { reason: decision.behalf_reason }) }}
      </p>
      <p
        v-if="decision?.comment"
        class="dban__comment"
        tabindex="0"
        data-test="script-decision-comment"
      >
        {{ decision.comment }}
      </p>
      <p v-if="editedNote" class="dban__who" data-test="script-decision-edited">
        {{ t('app.strategy.scripts.review.banner.editedSince', { v: shownVersion }) }}
      </p>
    </div>
  </div>
</template>

<style scoped>
.dban {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  margin: 0 0 12px;
  padding: 10px 14px;
  border: 1px solid;
  border-radius: 10px;
}
.dban--approved {
  border-color: rgba(var(--v-theme-success), 0.45);
  background: rgba(var(--v-theme-success), 0.1);
  color: rgb(var(--v-theme-success));
}
.dban--changes {
  border-color: rgba(var(--v-theme-warning), 0.45);
  background: rgba(var(--v-theme-warning), 0.1);
  color: rgb(var(--v-theme-warning));
}
.dban__body {
  flex: 1 1 auto;
  min-width: 0;
}
.dban__body p {
  margin: 0;
}
.dban__title {
  font-size: 14px;
  font-weight: 600;
}
.dban__who {
  margin-top: 2px;
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
  overflow-wrap: anywhere;
}
.dban__comment {
  max-height: 11em;
  margin-top: 6px;
  overflow-y: auto;
  font-size: 13px;
  line-height: 1.4;
  color: rgb(var(--v-theme-on-surface));
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
</style>
