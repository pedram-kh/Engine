<script setup lang="ts">
/**
 * The card face (Sprint 12 Chunk 2, D-10; board-card facelift). A card IS a
 * CampaignAssignment (§4.1). The face renders what `BoardCardResource` exposes
 * under `relationships.assignment.data`:
 *
 *   - a lead avatar (signed `creator.avatar_url`, initial fallback) + name
 *   - days-remaining derived from `posting_due_at` (right-aligned, row 1)
 *   - the status badge (+ a muted "declined, then re-invited" history tag when
 *     `previously_declined` and the status has moved on)
 *   - the agreed fee ("€200 / script"), anchored at the end of the chip row
 *
 * Concept-inspired chrome: a thin aurora accent bar across the top (the brand
 * utility gradient, `var(--brand-aurora-gradient)` — token path, never a hex,
 * so it clears no-hard-coded-colors; a class, not an inline style, so it clears
 * no-inline-color-styles). The per-column colour still reads from the column
 * header, so the card face no longer repeats it.
 *
 * `assignment.data` can be null (a card whose assignment failed to load); the
 * face is null-safe and renders a minimal "removed" tile rather than crashing.
 */

import { footageChip } from '@/modules/strategy/footageLogic'
import { formatCurrency, type BoardCardResource } from '@catalyst/api-client'
import { getActivePinia } from 'pinia'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/modules/auth/stores/useAuthStore'
import { creatorAvatarUrl, creatorInitial, creatorLabel } from '@/core/creators/creatorLabel'

const props = defineProps<{
  card: BoardCardResource
  /**
   * PL-1.2: the slim face of a wave board — the creator's name and where they stand (Invited / Accepted / Declined).
   * No fee and no due date: the fee is the creator's own, the due date is not a wave concern. Never set on a normal
   * board, whose face is unchanged.
   */
  slim?: boolean
}>()

const { t, locale } = useI18n()
// The store is only read on the slim (wave board) face; a card mounted with no Pinia (a bare unit mount) simply has no handoff flag.
const auth = getActivePinia() === undefined ? null : useAuthStore()

const assignment = computed(() => props.card.relationships.assignment.data)

const displayName = computed(() =>
  creatorLabel(assignment.value?.creator, t, t('app.campaigns.board.card.unnamed')),
)

const avatarUrl = computed(() => creatorAvatarUrl(assignment.value?.creator))

const avatarInitial = computed(() => creatorInitial(assignment.value?.creator))

// PL-1.2 (D3): on a wave board's Invited column the label says how the creator got there, not the raw status (an
// accepted creator is `contracted` by then). `invite_origin` is only sent for those cards. Everywhere else, and in the
// working columns, the label is the assignment status, as before.
const inviteLabelKey = computed<string | null>(() => {
  const state = props.card.invite_state
  // PL-6.1: a creator told "not selected" sits in Dropped with that label, whatever way they came in.
  if (state === 'not_selected') return 'app.strategy.creators.notSelected.chip'
  // PL-6.2 F4: a creator who declined after the brief reads "Declined" in whatever column the card sits (not "Cancelled").
  if (state === 'declined') return 'app.campaigns.assignmentStatus.declined'
  if (state === undefined || props.card.invite_origin === undefined) return null
  const applied = props.card.invite_origin === 'application'
  if (state === 'invited') {
    return applied
      ? 'app.campaigns.board.inviteLabel.offerSent'
      : 'app.campaigns.assignmentStatus.invited'
  }
  return applied
    ? 'app.campaigns.board.inviteLabel.applicationAccepted'
    : 'app.campaigns.board.inviteLabel.acceptedInvite'
})

// PL-6.3: the footage chip, only when the server sent the `footage` line (a wave campaign, hand-off flag on, footage begun).
const footageItems = computed<number[]>(() =>
  props.card.attributes.footage === undefined ? [] : [1],
)
const footageView = computed(() => footageChip(props.card.attributes.footage))
// PL-7.3 walk C5: the "Ads: …" chip, only when the server sent the `ads` line (wave board, editing flag on, a job in review). It sits
// on its own line under the status row: that row does not wrap, and a fourth chip cut the texts (seen in the browser at 1600 px).
// Staging walk C6: where the brief stands, on a line of its own for the same reason. Only with the hand-off on and a brief sent.
const briefLines = computed(() =>
  props.card.attributes.brief === undefined ? [] : [props.card.attributes.brief.state],
)
const adsLines = computed(() =>
  props.card.attributes.ads === undefined ? [] : [props.card.attributes.ads],
)

const statusLabel = computed(() => {
  if (inviteLabelKey.value !== null) return t(inviteLabelKey.value)
  // PL-6.2 F4 (ruling C): once the brief is sent, the agency's chip reads "Confirmed". The server sends `brief_sent` only with the
  // hand-off on and a sent, not declined brief, so every other card keeps the status it had.
  if (props.card.attributes.brief_sent === true)
    return t('app.campaigns.assignmentStatus.confirmed')
  const status = assignment.value?.status
  // PL-6.1 (ruling A): on a wave board, with the handoff on, an agency never says "Contracted" (there is no contract in a wave):
  // the creator accepted, and the label says so. A normal board, and a wave board with the flag off, keep the status as it was.
  const shown =
    props.slim === true &&
    status === 'contracted' &&
    auth?.user?.attributes.features?.handoff === true
      ? 'accepted'
      : status
  return shown ? t(`app.campaigns.assignmentStatus.${shown}`) : null
})

const feeLabel = computed(() => {
  const a = assignment.value
  if (a?.agreed_fee_minor_units === null || a?.agreed_fee_minor_units === undefined) {
    return null
  }
  const money = formatCurrency(
    a.agreed_fee_minor_units,
    a.agreed_fee_currency ?? null,
    locale.value,
  )
  return a.fee_per ? `${money} / ${a.fee_per}` : money
})

// Only surface the history tag once the row has moved on from `declined` —
// while it's actually declined the live status chip already says so.
const showDeclinedHistory = computed(
  () => assignment.value?.previously_declined === true && assignment.value.status !== 'declined',
)

// PL-1.2 — Invited / Accepted / Declined on a wave board's invite stage. `undefined` keeps the chip exactly as it was.
const inviteColor = computed(() => {
  switch (props.card.invite_state) {
    case 'accepted':
      return 'success'
    case 'declined':
    case 'not_selected':
      return 'error'
    default:
      return undefined
  }
})
// The `scripts` slot is PL-1.3's seam: empty today, drawn on a wave board only, and it renders no element of its own.
// (An HTML comment in the template would show up in the dev DOM of every board, so the note lives here.)
const slimItems = computed<number[]>(() => (props.slim === true ? [1] : []))
// PL-3.1 — the "In wave" marker: the server sends `in_wave` only on a wave board with the sprint flag on, and true only for
// a creator who has a place in the wave's Creators step. A zero-or-one list (not `v-if`) so the flag-off DOM has no extra
// comment node.
const inWaveItems = computed<number[]>(() => (props.card.attributes.in_wave === true ? [1] : []))

// PL-3.3 — "2 of 3 approved" under the card of a creator in a wave. The server sends `scripts_progress` only on a wave board with all
// three flags on, so a normal board (and any flag-off board) gets no node: a zero-or-one list, never a `v-if`.
const progressItems = computed<number[]>(() =>
  props.card.attributes.scripts_progress === undefined ? [] : [1],
)
const progressLabel = computed(() => {
  const p = props.card.attributes.scripts_progress
  if (p === undefined) return ''
  return p.total === 0
    ? t('app.strategy.scripts.board.none')
    : t('app.strategy.scripts.board.approved', { approved: p.approved, count: p.total })
})
// PL-5.1 C8 — a separate small label: what the CLIENT said about this creator. Present only for a creator put forward to the client
// (zero-or-one list, so a board without it has no extra node).
const clientItems = computed<string[]>(() =>
  props.card.attributes.client_answer === undefined ? [] : [props.card.attributes.client_answer],
)
const progressDone = computed(() => {
  const p = props.card.attributes.scripts_progress
  return p !== undefined && p.total > 0 && p.approved === p.total
})

interface DueInfo {
  label: string
  overdue: boolean
}

const dueInfo = computed<DueInfo | null>(() => {
  const due = assignment.value?.posting_due_at
  if (due === null || due === undefined) {
    return null
  }
  const dueMs = new Date(due).getTime()
  if (Number.isNaN(dueMs)) {
    return null
  }
  const startOfToday = new Date()
  startOfToday.setHours(0, 0, 0, 0)
  const dueDay = new Date(dueMs)
  dueDay.setHours(0, 0, 0, 0)
  const days = Math.round((dueDay.getTime() - startOfToday.getTime()) / 86_400_000)
  if (days < 0) {
    return { label: t('app.campaigns.board.card.overdue'), overdue: true }
  }
  if (days === 0) {
    return { label: t('app.campaigns.board.card.dueToday'), overdue: false }
  }
  return { label: t('app.campaigns.board.card.daysLeft', { n: days }), overdue: false }
})
</script>

<template>
  <v-card class="board-card" variant="outlined" :data-test="`board-card-${card.id}`">
    <div class="board-card__accent" aria-hidden="true" />
    <div class="board-card__body pa-2">
      <template v-if="assignment">
        <!-- Row 1: avatar + name, with days-remaining anchored at the end. -->
        <div class="d-flex align-center ga-2">
          <v-avatar size="28" class="board-card__avatar flex-shrink-0">
            <v-img
              v-if="avatarUrl"
              :src="avatarUrl"
              :alt="displayName"
              :data-test="`board-card-avatar-${card.id}`"
            />
            <span v-else class="text-caption">{{ avatarInitial }}</span>
          </v-avatar>
          <div
            class="text-body-2 font-weight-bold text-truncate flex-grow-1"
            :data-test="`board-card-name-${card.id}`"
          >
            {{ displayName }}
          </div>
          <span
            v-if="dueInfo && !slim"
            class="text-caption flex-shrink-0"
            :class="dueInfo.overdue ? 'text-error' : 'text-medium-emphasis'"
            :data-test="`board-card-due-${card.id}`"
          >
            {{ dueInfo.label }}
          </span>
        </div>

        <!-- Row 2: status chips on the left, agreed fee at the far end. -->
        <div class="d-flex align-center ga-2 mt-2">
          <!-- History tag: this row was declined, then re-offered
               (re-offer-after-decline chunk). Reuses the declined status label. -->
          <v-chip
            v-if="showDeclinedHistory"
            size="x-small"
            variant="tonal"
            color="medium-emphasis"
            :data-test="`board-card-declined-history-${card.id}`"
          >
            {{ t('app.campaigns.assignmentStatus.declined') }}
          </v-chip>
          <v-chip
            v-if="statusLabel"
            size="x-small"
            variant="tonal"
            :color="inviteColor"
            :data-test="`board-card-status-${card.id}`"
          >
            {{ statusLabel }}
          </v-chip>
          <v-chip
            v-for="n in footageItems"
            :key="`footage-${n}`"
            size="x-small"
            variant="tonal"
            :color="footageView.tone === 'success' ? 'success' : 'primary'"
            :data-test="`board-card-footage-${card.id}`"
            :data-footage="footageView.key"
          >
            {{ t(`app.strategy.footage.chip.${footageView.key}`, footageView.params) }}
          </v-chip>
          <v-chip
            v-for="n in inWaveItems"
            :key="n"
            size="x-small"
            variant="tonal"
            color="primary"
            :data-test="`board-card-in-wave-${card.id}`"
          >
            {{ t('app.strategy.creators.inWave') }}
          </v-chip>
          <v-spacer />
          <span
            v-if="feeLabel && !slim"
            class="text-caption text-medium-emphasis flex-shrink-0"
            :data-test="`board-card-fee-${card.id}`"
          >
            {{ feeLabel }}
          </span>
        </div>

        <div v-for="b in briefLines" :key="`brief-${b}`" class="mt-2">
          <v-chip
            size="x-small"
            variant="tonal"
            :color="b === 'acknowledged' ? 'success' : 'primary'"
            :data-test="`board-card-brief-${card.id}`"
            :data-brief="b"
          >
            {{ t(`app.campaigns.board.card.brief.${b}`) }}
          </v-chip>
        </div>
        <div v-for="a in adsLines" :key="`ads-${a.state}`" class="mt-2">
          <v-chip
            size="x-small"
            variant="tonal"
            :color="a.state === 'approved' ? 'success' : 'primary'"
            :data-test="`board-card-ads-${card.id}`"
            :data-ads="a.state"
          >
            {{ t(`app.editing.board.chip.${a.state}`, { approved: a.approved, total: a.total }) }}
          </v-chip>
        </div>

        <div
          v-for="n in progressItems"
          :key="n"
          class="board-card__scripts text-caption mt-2"
          :class="progressDone ? 'text-success' : 'text-medium-emphasis'"
          :data-test="`board-card-scripts-${card.id}`"
        >
          <v-icon
            :icon="progressDone ? 'mdi-check-circle-outline' : 'mdi-script-text-outline'"
            size="14"
            aria-hidden="true"
          />
          {{ progressLabel }}
        </div>

        <div
          v-for="answer in clientItems"
          :key="answer"
          class="board-card__client text-caption mt-1"
          :class="
            answer === 'approved'
              ? 'text-success'
              : answer === 'not_this_one'
                ? 'text-error'
                : 'text-medium-emphasis'
          "
          :data-test="`board-card-client-${card.id}`"
        >
          {{ t(`app.strategy.scripts.board.client.${answer}`) }}
        </div>

        <slot v-for="n in slimItems" :key="n" name="scripts" :card="card" />
      </template>
      <div
        v-else
        class="text-caption text-medium-emphasis"
        :data-test="`board-card-removed-${card.id}`"
      >
        {{ t('app.campaigns.board.card.removed') }}
      </div>
    </div>
  </v-card>
</template>

<style scoped>
.board-card {
  cursor: pointer;
  overflow: hidden;
  background: rgb(var(--v-theme-surface));
  transition:
    box-shadow 0.15s ease,
    transform 0.05s ease;
}
.board-card:hover {
  box-shadow: 0 2px 8px rgba(var(--v-theme-on-surface), 0.16);
}
.board-card:active {
  transform: scale(0.997);
}
/* Thin brand accent across the top (concept top-bar), consuming the aurora
   utility token — token path only, no raw hex. */
.board-card__accent {
  height: 3px;
  background: var(--brand-aurora-gradient);
}
.board-card__avatar {
  background: rgba(var(--v-theme-on-surface), 0.08);
}
.board-card__scripts {
  display: flex;
  align-items: center;
  gap: 4px;
}
.board-card__body {
  min-width: 0;
}
</style>
