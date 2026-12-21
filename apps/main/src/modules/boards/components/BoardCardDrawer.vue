<script setup lang="ts">
/**
 * Card drawer (Sprint 12 Chunk 2, D-9). A WIDE v-dialog (the ReviewDraftDrawer
 * pattern — no v-navigation-drawer in this app) opened by clicking a card.
 * Four tabs:
 *
 *   - Messages (DEFAULT, first): the per-assignment chat with this creator,
 *     mounted from the shared `ChatPanel` on the agency `agencyChatTransport`
 *     (the same thread the campaign Messages tab uses) so the agency can chat
 *     straight from the board. Mounted only while the drawer is OPEN (`v-if`),
 *     so the thread poll stops on close (the ChatDialog pattern). A card whose
 *     assignment failed to load has no thread → a "no conversation" note.
 *   - Detail (board-drawer detail facelift): an identity header (avatar + name
 *     + status + campaign · brand), the invite-offer terms (fee / per /
 *     description / attachment), deliverable chips, a five-step progress
 *     timeline off the milestone timestamps, and the latest draft + posted
 *     link. Fetched via `campaignsApi.showAssignment` (the same agency-side
 *     detail the review drawer consumes); identity/offer basics fall back to
 *     the card-face data. Null-safe.
 *   - Drafts: the FULL draft review surface — preview, media gallery,
 *     feedback field, and the Approve / Request changes / Reject actions —
 *     via the shared `DraftReviewPanel` (eyes-on fix batch, 2026-08-17). The
 *     SAME component `ReviewDraftDrawer` hosts, so an agency can fully
 *     review a draft without leaving the board. Reads/refreshes the SAME
 *     `detail` the Detail tab's "latest draft" row already fetches — no
 *     extra request, and a successful action reloads it so every tab stays
 *     in sync.
 *   - Movement history: `boardApi.movements` (newest-first). Column ids resolve
 *     to names via the store; a since-deleted column renders "(removed)" rather
 *     than a dangling id (§14.3, null-safe).
 *   - Profile (AH-080, D2b): the creator's full profile — `CreatorProfileContent`
 *     rendered INLINE (not a nested `CreatorProfileDialog`, since this drawer
 *     is itself a `v-dialog` — a second one on top would not read as "a tab").
 *     Deliberately NOT `eager` like Detail/Drafts/History: those three ride
 *     the ONE `loadDrawer` fetch this drawer already makes on open, so eager
 *     costs nothing extra. Profile is a SEPARATE resource (roster-detail, or
 *     its discover fallback) — eager-mounting it on every open would be a
 *     second network round-trip nobody asked for. Instead it mounts (and
 *     `useCreatorProfile` fires) only once the tab is FIRST activated, via a
 *     sticky flag that stays true across further tab switches — so revisiting
 *     Profile after leaving it never re-fetches. This is a deliberate
 *     divergence from the drawer's eager idiom, not an oversight.
 *
 * Detail + History stay READ-only (no manual-move reason control here, Q2
 * tech-debt note); Messages and Drafts are the two interactive tabs now. The
 * Detail tab's "Review" button just switches to the Drafts tab in THIS same
 * drawer (it used to close the drawer and hand off to the campaign's own
 * Drafts tab — no longer necessary now that this drawer can act itself).
 * Resolve is still a hand-off: it opens the page's resolution drawer.
 */

import { ApiError, formatCurrency, formatDate, formatDateTime } from '@catalyst/api-client'
import type {
  AgencyAssignmentDetailResource,
  BoardCardMovementResource,
  BoardCardResource,
  CampaignAssignmentResource,
} from '@catalyst/api-client'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import CreatorProfileContent from '@/components/CreatorProfileContent.vue'
import RichBrief from '@/components/RichBrief.vue'
import { campaignsApi } from '@/modules/campaigns/api/campaigns.api'
import CampaignFilesStrip from '@/modules/campaigns/components/CampaignFilesStrip.vue'
import { WAVE_MOVE_REASON_KEYS } from '../historyReasons'
import FootageReviewDialog from '@/modules/strategy/components/FootageReviewDialog.vue'
import WaveHandoffDetail from './WaveHandoffDetail.vue'
import BoardReviewAdsLink from '@/modules/editing/components/BoardReviewAdsLink.vue'
import { useAuthStore } from '@/modules/auth/stores/useAuthStore'
import DraftReviewPanel from '@/modules/campaigns/components/DraftReviewPanel.vue'
import EditOfferDialog from '@/modules/campaigns/components/EditOfferDialog.vue'
import { useCampaignFiles } from '@/modules/campaigns/composables/useCampaignFiles'
import { roundStateKey } from '@/modules/campaigns/draftRounds'
import { agencyChatTransport, type ChatTransport } from '@/modules/messaging/api/messaging.api'
import ChatPanel from '@/modules/messaging/components/ChatPanel.vue'

import { boardApi } from '../api/board.api'
import { useBoardStore } from '../stores/useBoardStore'
import {
  creatorAvatarAlt,
  creatorAvatarUrl,
  creatorInitial,
  creatorLabel,
} from '@/core/creators/creatorLabel'

const props = defineProps<{
  modelValue: boolean
  agencyId: string
  campaignId: string
  /** The campaign's brand, for the brand link in the sub-line; null leaves the name plain. */
  brandId?: string | null
  card: BoardCardResource | null
  /** May open the verification-failure resolution drawer (the `review` ability). */
  canResolve?: boolean
  /** May review a submitted draft — the same `review` ability as `canResolve`. */
  canReview?: boolean
  /**
   * AH-118: may edit the offer amount: the `invite` ability while
   * `assignment_offer_edit` is on. The page computes it; the drawer only renders.
   */
  canEditOffer?: boolean
}>()

const emit = defineEmits<{
  'update:modelValue': [value: boolean]
  /** The one remaining WRITE hand-off from this drawer: open the page-level resolve drawer. */
  resolve: [assignment: CampaignAssignmentResource]
}>()

const { t, locale } = useI18n()
const store = useBoardStore()

const tab = ref<'messages' | 'detail' | 'drafts' | 'history' | 'profile'>('messages')
const detail = ref<AgencyAssignmentDetailResource | null>(null)
const movements = ref<BoardCardMovementResource[]>([])
const loading = ref(false)
const loadError = ref(false)

const assignmentData = computed(() => props.card?.relationships.assignment.data ?? null)

// Surface the re-offer-after-decline history once the row has moved on from
// `declined` (while it's declined, the status line already says so).
const showDeclinedHistory = computed(
  () =>
    assignmentData.value?.previously_declined === true &&
    assignmentData.value.status !== 'declined',
)

// The per-assignment agency chat transport for the Messages tab. Null for a
// card whose assignment failed to load (no thread to open) — the tab then
// shows a "no conversation" note instead of an empty ChatPanel.
const chatTransport = computed<ChatTransport | null>(() => {
  const assignmentId = assignmentData.value?.id ?? null
  if (assignmentId === null) return null
  return agencyChatTransport(
    props.agencyId,
    props.campaignId,
    assignmentId,
    assignmentData.value?.creator?.id ?? null,
  )
})

// The chat header label — the creator's name (the counterparty).
const chatTitle = computed(() =>
  creatorLabel(assignmentData.value?.creator, t, t('app.campaigns.board.card.unnamed')),
)

// Profile tab (AH-080, D2b) — the creator ulid off the card-face data (always
// present once an assignment resolved; never re-fetched for it). `activated`
// is sticky: once the tab has been opened once, `CreatorProfileContent` stays
// mounted across further tab switches, so `useCreatorProfile` fires exactly
// once per drawer-open, not once per re-visit (the "fetches on first
// activation" contract named in the file docblock).
const profileCreatorUlid = computed(() => assignmentData.value?.creator?.id ?? null)
const profileActivated = ref(false)
watch(tab, (value) => {
  if (value === 'profile') profileActivated.value = true
})
const latestDraft = computed(() => detail.value?.relationships.drafts[0] ?? null)
const postedContent = computed(() => detail.value?.relationships.posted_content[0] ?? null)
// Read off `detail` rather than the card's embedded assignment so the round-state
// copy and the draft it describes can never come from two different loads.
const assignmentStatus = computed(() => detail.value?.attributes.status ?? null)

// The verification-failure resolution hand-off (same gate as the Creators
// tab): offered when the assignment is `posted` and its LATEST post's
// verification FAILED. `posted_content` arrives newest-first (D-7), so [0]
// is the row that matters.
const showResolveAction = computed(() => {
  if (props.canResolve !== true) return false
  const verification = postedContent.value?.attributes.verification_status
  return (
    detail.value?.attributes.status === 'posted' &&
    (verification === 'not_found' || verification === 'mismatch')
  )
})

// The draft-review hand-off: offered while the assignment sits at
// `draft_submitted` — the same condition the Creators tab's Review row action
// uses, so the two surfaces cannot disagree about when a draft is reviewable.
const showReviewAction = computed(
  () => props.canReview === true && detail.value?.attributes.status === 'draft_submitted',
)

// Build the CampaignAssignmentResource stub the page-level resolve drawer
// expects (the DraftsTab stub pattern) — it only reads `id`, the creator
// display name, and the status fields.
function onResolveClick(): void {
  const d = detail.value
  if (d === null) return
  emit('resolve', {
    id: d.id,
    type: 'campaign_assignments',
    attributes: {
      status: d.attributes.status,
      agreed_fee_minor_units: d.attributes.agreed_fee_minor_units,
      agreed_fee_currency: d.attributes.agreed_fee_currency,
      countered_fee_minor_units: null,
      countered_fee_currency: null,
      invited_at: d.attributes.invited_at ?? null,
      responded_at: null,
      posting_due_at: d.attributes.posting_due_at,
      verification_status: postedContent.value?.attributes.verification_status ?? null,
      has_pending_contract: null,
      creator: d.attributes.creator,
    },
  })
}

// ── Detail-tab facelift derivations ─────────────────────────────────────────

// Identity header basics come from the CARD FACE (already loaded — avatar,
// name, fee/per); the detail fetch layers campaign · brand + offer text on top.
const avatarUrl = computed(() => creatorAvatarUrl(assignmentData.value?.creator))

const avatarInitial = computed(() => creatorInitial(assignmentData.value?.creator))

// The sub-line is two parts so each can be a link (AH-116): the campaign (`props.campaignId`), and
// its brand when it has one (`props.brandId`: the assignment payload carries the brand's name but
// not its id, so the page that already holds the campaign passes the id down). The drawer is a
// work surface, but these two are plain "where is this from" names, not the creator (whose
// avatar and name stay as they are).
const campaignLine = computed(() => {
  const campaign = detail.value?.attributes.campaign
  if (!campaign) return null
  return { campaignName: campaign.name, brandName: campaign.brand_name }
})

// The agreed fee + its free-text unit ("€200 / script"). Coalesced PER FIELD:
// card-face data first (present even while the detail fetch is in flight),
// the detail attribute as the fallback for each field independently.
const feeLabel = computed(() => {
  const face = assignmentData.value
  const fetched = detail.value?.attributes
  const minor = face?.agreed_fee_minor_units ?? fetched?.agreed_fee_minor_units
  if (minor === null || minor === undefined) return null
  const currency = face?.agreed_fee_currency ?? fetched?.agreed_fee_currency ?? null
  const money = formatCurrency(minor, currency, locale.value)
  const per = face?.fee_per ?? fetched?.fee_per
  return per ? `${money} / ${per}` : money
})

const offerDescription = computed(() => detail.value?.attributes.offer_description ?? null)
const offerAttachment = computed(() => detail.value?.attributes.offer_attachment ?? null)
// AH-118 — edit the offer amount from the Detail tab. Hidden for a `status`
// lock (nothing to do at that stage); contract and payment locks stay visible so
// the dialog can say why.
const editOfferOpen = ref(false)
const editOfferLockReason = computed(() => detail.value?.attributes.offer_edit_lock_reason ?? null)
const showEditOffer = computed(
  () =>
    props.canEditOffer === true &&
    detail.value !== null &&
    editOfferLockReason.value !== 'status' &&
    editOfferLockReason.value !== 'feature_disabled',
)

async function onOfferEdited(): Promise<void> {
  await loadDrawer(false)
  void store.refresh()
}

// PL-6.2 F3: zero-or-one list; without the hand-off the server sends no `wave_handoff` and the tab gains no node.
const waveNode = computed(() => detail.value?.attributes.wave_handoff ?? null)
const waveItems = computed<number[]>(() => (waveNode.value === null ? [] : [1]))
// A6: a wave creator has no drafts, so the Drafts tab is not drawn for her (a zero-or-one list: a normal campaign's drawer is unchanged).
const draftsTabItems = computed<number[]>(() => (waveNode.value === null ? [1] : []))
// The Detail tab's list (posting due, latest draft, posted content) is drawn only when it holds a row: none on a wave.
const detailListItems = computed<number[]>(() =>
  waveNode.value === null || latestDraft.value !== null || postedContent.value !== null ? [1] : [],
)
// A6: "Review footage" opens the review of THIS creator's footage from the drawer.
const reviewOpen = ref(false)
const reviewItems = computed<number[]>(() => (waveNode.value?.review ? [1] : []))
const reviewScope = computed(() => ({
  agencyId: props.agencyId,
  brandId: waveNode.value?.review?.brand ?? '',
  waveId: waveNode.value?.review?.wave ?? '',
}))
const reviewTarget = computed(() =>
  waveNode.value?.review ? { id: waveNode.value.review.slot, name: chatTitle.value } : null,
)
// PL-7.3: "Review ads" for this creator's editing jobs, only with `features.editing` (zero-or-one list: off, no node and no request).
const authStore = useAuthStore()
const reviewAdsItems = computed(() =>
  waveNode.value?.review && authStore.user?.attributes.features?.editing === true
    ? [waveNode.value.review]
    : [],
)
async function onFootageChanged(): Promise<void> {
  await loadDrawer(false)
  void store.refresh()
}

const deliverables = computed(() => assignmentData.value?.deliverables ?? [])

const postingDueLabel = computed(() => {
  const due = assignmentData.value?.posting_due_at ?? detail.value?.attributes.posting_due_at
  return due ? formatDate(due, locale.value) : null
})

interface TimelineStep {
  key: string
  label: string
  at: string | null
}

// Five milestones off the detail timestamps (all previously fetched but never
// shown). Labels reuse the assignmentStatus keys — no new i18n surface.
const timelineSteps = computed<TimelineStep[]>(() => {
  const a = detail.value?.attributes
  // F3: a wave has no draft, post or contract: its Detail tab draws the wave block instead of these milestones.
  if (!a || a.wave_handoff !== undefined) return []
  return [
    {
      key: 'invited',
      label: t('app.campaigns.assignmentStatus.invited'),
      at: a.invited_at ?? null,
    },
    {
      key: 'draft_submitted',
      label: t('app.campaigns.assignmentStatus.draft_submitted'),
      at: a.submitted_draft_at,
    },
    { key: 'approved', label: t('app.campaigns.assignmentStatus.approved'), at: a.approved_at },
    { key: 'posted', label: t('app.campaigns.assignmentStatus.posted'), at: a.posted_at },
    {
      key: 'live_verified',
      label: t('app.campaigns.assignmentStatus.live_verified'),
      at: a.verified_live_at,
    },
  ]
})

function stepDate(at: string | null): string {
  return at ? formatDate(at, locale.value) : t('app.campaigns.board.drawer.detail.none')
}

function movementDate(at: string): string {
  return formatDateTime(at, locale.value)
}

function columnName(id: string | null): string {
  if (id === null) return t('app.campaigns.board.drawer.history.removed')
  return (
    store.columns.find((c) => c.id === id)?.attributes.name ??
    t('app.campaigns.board.drawer.history.removed')
  )
}

function triggerLabel(movement: BoardCardMovementResource): string {
  if (movement.attributes.triggered_by === 'user') {
    return t('app.campaigns.board.drawer.history.manual')
  }
  const event = movement.attributes.triggered_event_key
  const auto = t('app.campaigns.board.drawer.history.auto')
  // PL-5.1 2.7, PL-6.2 F6: the automatic moves of a wave creator say why in words, never as an event key.
  const whyKey = event === null ? undefined : WAVE_MOVE_REASON_KEYS[event]
  if (whyKey !== undefined) return `${auto} · ${t(whyKey)}`
  return event !== null ? `${auto} · ${event}` : auto
}

/**
 * `resetTab` is false for a post-review reload (called while the Drafts tab
 * is showing) — landing back on Messages after approving a draft would throw
 * the reviewer off the tab they were just acting on.
 */
async function loadDrawer(resetTab = true): Promise<void> {
  const card = props.card
  if (card === null) return
  loading.value = true
  loadError.value = false
  detail.value = null
  movements.value = []
  if (resetTab) {
    tab.value = 'messages'
    // A fresh open of a (possibly different) card — the Profile tab, if it
    // was activated for a PREVIOUS card, must not carry that mount forward.
    profileActivated.value = false
  }

  const assignmentId = card.relationships.assignment.data?.id ?? null
  try {
    const [detailRes, movesRes] = await Promise.all([
      assignmentId !== null
        ? campaignsApi.showAssignment(props.agencyId, props.campaignId, assignmentId)
        : Promise.resolve(null),
      boardApi.movements(props.agencyId, props.campaignId, card.id),
    ])
    if (detailRes !== null) {
      detail.value = detailRes.data
    }
    movements.value = movesRes.data
  } catch (err) {
    if (!(err instanceof ApiError) || err.status !== 404) {
      loadError.value = true
    }
  } finally {
    loading.value = false
  }
}

// The campaign's files, pinned above the chat (AH-116). Its own read, apart from the detail and
// movements fetch above: a failure here draws no strip and never touches the drawer.
const { files: campaignFiles, load: loadCampaignFiles } = useCampaignFiles(
  () => props.agencyId,
  () => props.campaignId,
)

watch(
  () => props.modelValue,
  (open) => {
    if (open) {
      void loadDrawer()
      void loadCampaignFiles()
    }
  },
  { immediate: true },
)

function close(): void {
  emit('update:modelValue', false)
}

// After Approve / Request changes / Reject, reload the shared `detail` so
// every tab (the Detail tab's status chip/timeline/latest-draft row AND this
// same Drafts tab's own history) reflects the new round without closing the
// drawer — unlike `ReviewDraftDrawer`, there is no dialog to close here.
function onDraftReviewed(): void {
  void loadDrawer(false)
}
</script>

<template>
  <v-dialog
    :model-value="modelValue"
    max-width="720"
    scrollable
    data-test="board-card-drawer"
    @update:model-value="(v) => emit('update:modelValue', v)"
  >
    <v-card>
      <v-card-title class="d-flex align-center">
        {{ t('app.campaigns.board.drawer.title') }}
        <v-spacer />
        <v-btn
          icon="mdi-close"
          variant="text"
          size="small"
          data-test="board-card-drawer-close"
          @click="close"
        />
      </v-card-title>

      <v-tabs v-model="tab" density="compact">
        <v-tab value="messages" data-test="board-card-drawer-tab-messages">
          {{ t('app.campaigns.board.drawer.tabs.messages') }}
        </v-tab>
        <v-tab value="detail" data-test="board-card-drawer-tab-detail">
          {{ t('app.campaigns.board.drawer.tabs.detail') }}
        </v-tab>
        <v-tab
          v-for="n in draftsTabItems"
          :key="`drafts-${n}`"
          value="drafts"
          data-test="board-card-drawer-tab-drafts"
        >
          {{ t('app.campaigns.tabs.drafts') }}
        </v-tab>
        <v-tab value="history" data-test="board-card-drawer-tab-history">
          {{ t('app.campaigns.board.drawer.tabs.history') }}
        </v-tab>
        <v-tab value="profile" data-test="board-card-drawer-tab-profile">
          {{ t('app.campaigns.board.drawer.tabs.profile') }}
        </v-tab>
      </v-tabs>
      <v-divider />

      <v-card-text style="min-height: 280px">
        <v-window v-model="tab">
          <!-- Messages (default): the per-assignment agency chat, mounted only
               while the drawer is OPEN so the thread poll stops on close (the
               ChatDialog pattern). Independent of the detail/movements fetch —
               a detail load error never blocks messaging. -->
          <v-window-item value="messages">
            <!-- The campaign's creator-visible files, above the thread (AH-116). -->
            <CampaignFilesStrip
              v-if="modelValue && chatTransport"
              :files="campaignFiles"
              mode="chat"
            />
            <ChatPanel
              v-if="modelValue && chatTransport"
              :transport="chatTransport"
              :title="chatTitle"
            />
            <p
              v-else
              class="text-medium-emphasis text-body-2"
              data-test="board-card-drawer-messages-none"
            >
              {{ t('app.campaigns.board.drawer.messages.none') }}
            </p>
          </v-window-item>

          <v-window-item value="detail" eager>
            <v-skeleton-loader v-if="loading" type="paragraph" />
            <v-alert
              v-else-if="loadError"
              type="error"
              variant="tonal"
              density="compact"
              data-test="board-card-drawer-error"
            >
              {{ t('app.campaigns.board.drawer.loadError') }}
            </v-alert>
            <div v-else data-test="board-card-drawer-detail">
              <!-- Identity header (concept top block): avatar + name + status,
                   campaign · brand underneath. -->
              <div class="d-flex align-center ga-3">
                <v-avatar size="48" class="drawer-detail__avatar">
                  <v-img
                    v-if="avatarUrl"
                    :src="avatarUrl"
                    :alt="creatorAvatarAlt(assignmentData?.creator)"
                    data-test="board-card-drawer-avatar"
                  />
                  <span v-else class="text-subtitle-1">{{ avatarInitial }}</span>
                </v-avatar>
                <div class="min-width-0">
                  <div class="d-flex align-center ga-2">
                    <span class="text-subtitle-1 font-weight-bold text-truncate">
                      {{
                        creatorLabel(
                          assignmentData?.creator,
                          t,
                          t('app.campaigns.board.card.unnamed'),
                        )
                      }}
                    </span>
                    <v-chip
                      v-if="assignmentData && waveNode === null"
                      size="x-small"
                      variant="tonal"
                    >
                      {{ t(`app.campaigns.assignmentStatus.${assignmentData.status}`) }}
                    </v-chip>
                    <!-- "Declined, then re-invited" history tag (re-offer-
                         after-decline chunk); reuses the declined label. -->
                    <v-chip
                      v-if="showDeclinedHistory"
                      size="x-small"
                      variant="tonal"
                      color="medium-emphasis"
                      data-test="board-card-drawer-declined-history"
                    >
                      {{ t('app.campaigns.assignmentStatus.declined') }}
                    </v-chip>
                  </div>
                  <div
                    v-if="campaignLine"
                    class="text-caption text-medium-emphasis text-truncate"
                    data-test="board-card-drawer-campaign"
                  >
                    <router-link
                      :to="{ name: 'campaigns.detail', params: { ulid: campaignId } }"
                      class="agency-entity-link"
                      data-test="board-card-drawer-campaign-link"
                      >{{ campaignLine.campaignName }}</router-link
                    >
                    <template v-if="campaignLine.brandName">
                      <span aria-hidden="true">{{ ' · ' }}</span>
                      <router-link
                        v-if="brandId"
                        :to="{ name: 'brands.detail', params: { ulid: brandId } }"
                        class="agency-entity-link"
                        data-test="board-card-drawer-brand-link"
                        >{{ campaignLine.brandName }}</router-link
                      >
                      <template v-else>{{ campaignLine.brandName }}</template>
                    </template>
                  </div>
                </div>
              </div>

              <WaveHandoffDetail
                v-for="n in waveItems"
                :key="n"
                :wave-status="waveNode!.wave_status"
                :handoff="waveNode!.handoff"
                :place="waveNode!.review ?? null"
                :ads-client="card?.attributes.ads?.client ?? null"
                @review="reviewOpen = true"
              >
                <template #ads>
                  <BoardReviewAdsLink
                    v-for="r in reviewAdsItems"
                    :key="`review-ads-${r.slot}`"
                    :agency-id="agencyId"
                    :brand-id="r.brand"
                    :wave-id="r.wave"
                    :creator-slot="r.slot"
                  />
                </template>
              </WaveHandoffDetail>
              <FootageReviewDialog
                v-for="n in reviewItems"
                :key="`review-${n}`"
                v-model="reviewOpen"
                :scope="reviewScope"
                :target="reviewTarget"
                @changed="onFootageChanged"
              />

              <!-- Offer terms: the invitation's fee / per / description /
                   attachment (invite-offer-details fields, now readable from
                   the board). -->
              <template v-if="feeLabel || offerDescription || offerAttachment">
                <div class="text-overline text-medium-emphasis mt-4">
                  {{ t('app.campaigns.board.drawer.detail.offer') }}
                </div>
                <div v-if="feeLabel" class="text-body-2" data-test="board-card-drawer-fee">
                  {{ feeLabel }}
                </div>
                <v-btn
                  v-if="showEditOffer"
                  variant="tonal"
                  size="small"
                  class="mt-2"
                  :data-locked="detail?.attributes.offer_edit_locked === true ? 'true' : 'false'"
                  data-test="board-card-drawer-edit-offer"
                  @click="editOfferOpen = true"
                >
                  {{ t('app.campaigns.offerEdit.action') }}
                </v-btn>
                <EditOfferDialog
                  v-if="showEditOffer"
                  v-model="editOfferOpen"
                  :agency-id="agencyId"
                  :campaign-id="campaignId"
                  :assignment-id="detail?.id ?? null"
                  :current-minor="detail?.attributes.agreed_fee_minor_units ?? null"
                  :currency="detail?.attributes.agreed_fee_currency ?? null"
                  :lock-reason="editOfferLockReason"
                  @success="onOfferEdited"
                />
                <!-- Minimal rich text (AH-081) via RichBrief. -->
                <RichBrief
                  v-if="offerDescription"
                  :text="offerDescription"
                  class="text-body-2 text-medium-emphasis mt-1 mb-0 drawer-detail__description"
                  data-test="board-card-drawer-offer-description"
                />
                <div v-if="offerAttachment" class="mt-1">
                  <a
                    v-if="offerAttachment.url"
                    :href="offerAttachment.url"
                    target="_blank"
                    rel="noopener"
                    class="text-body-2"
                    data-test="board-card-drawer-attachment"
                  >
                    <v-icon icon="mdi-paperclip" size="14" /> {{ offerAttachment.name }}
                  </a>
                  <span v-else class="text-body-2 text-medium-emphasis">
                    <v-icon icon="mdi-paperclip" size="14" /> {{ offerAttachment.name }}
                  </span>
                </div>
              </template>

              <!-- Deliverables (card-face data, previously shown nowhere). -->
              <template v-if="deliverables && deliverables.length > 0">
                <div class="text-overline text-medium-emphasis mt-4">
                  {{ t('app.campaigns.board.drawer.detail.deliverables') }}
                </div>
                <div class="d-flex flex-wrap ga-1" data-test="board-card-drawer-deliverables">
                  <v-chip v-for="d in deliverables" :key="d" size="x-small" variant="outlined">
                    {{ d }}
                  </v-chip>
                </div>
              </template>

              <!-- Progress timeline: the five milestone timestamps the detail
                   endpoint always carried but the drawer never showed. -->
              <template v-if="timelineSteps.length > 0">
                <div class="text-overline text-medium-emphasis mt-4">
                  {{ t('app.campaigns.board.drawer.detail.timeline') }}
                </div>
                <div data-test="board-card-drawer-timeline">
                  <div
                    v-for="step in timelineSteps"
                    :key="step.key"
                    class="d-flex align-center ga-2 py-1"
                    :data-test="`board-card-drawer-step-${step.key}`"
                  >
                    <v-icon
                      :icon="step.at ? 'mdi-check-circle' : 'mdi-circle-outline'"
                      size="16"
                      :color="step.at ? 'primary' : 'medium-emphasis'"
                    />
                    <span class="text-body-2" :class="step.at ? '' : 'text-medium-emphasis'">
                      {{ step.label }}
                    </span>
                    <v-btn
                      v-if="step.key === 'draft_submitted' && showReviewAction"
                      color="warning"
                      variant="flat"
                      size="x-small"
                      data-test="board-card-drawer-review"
                      @click="tab = 'drafts'"
                    >
                      {{ t('app.campaigns.review.action') }}
                    </v-btn>
                    <v-btn
                      v-if="step.key === 'live_verified' && showResolveAction"
                      color="warning"
                      variant="flat"
                      size="x-small"
                      data-test="board-card-drawer-resolve"
                      @click="onResolveClick"
                    >
                      {{ t('app.campaigns.resolution.action') }}
                    </v-btn>
                    <v-spacer />
                    <span class="text-caption text-medium-emphasis">{{ stepDate(step.at) }}</span>
                  </div>
                </div>
              </template>

              <v-list
                v-for="n in detailListItems"
                :key="`list-${n}`"
                density="compact"
                class="mt-2"
              >
                <v-list-item v-if="waveNode === null">
                  <v-list-item-title>{{
                    t('app.campaigns.board.drawer.detail.postingDue')
                  }}</v-list-item-title>
                  <v-list-item-subtitle data-test="board-card-drawer-due">
                    {{ postingDueLabel ?? t('app.campaigns.board.drawer.detail.none') }}
                  </v-list-item-subtitle>
                </v-list-item>
                <v-list-item v-if="latestDraft">
                  <v-list-item-title>{{
                    t('app.campaigns.board.drawer.detail.latestDraft')
                  }}</v-list-item-title>
                  <v-list-item-subtitle
                    class="d-flex align-center ga-2"
                    data-test="board-card-drawer-draft"
                  >
                    <v-chip size="x-small" variant="tonal">
                      {{
                        t(roundStateKey(latestDraft.attributes.review_status, assignmentStatus), {
                          n: latestDraft.attributes.version,
                        })
                      }}
                    </v-chip>
                    <span class="text-truncate">
                      {{
                        latestDraft.attributes.caption ??
                        t('app.campaigns.board.drawer.detail.none')
                      }}
                    </span>
                  </v-list-item-subtitle>
                </v-list-item>
                <v-list-item v-if="postedContent">
                  <v-list-item-title>{{
                    t('app.campaigns.board.drawer.detail.postedContent')
                  }}</v-list-item-title>
                  <v-list-item-subtitle>
                    <a
                      :href="postedContent.attributes.post_url"
                      target="_blank"
                      rel="noopener"
                      data-test="board-card-drawer-posted"
                    >
                      {{ postedContent.attributes.post_url }}
                    </a>
                  </v-list-item-subtitle>
                </v-list-item>
              </v-list>
            </div>
          </v-window-item>

          <!-- Drafts: the full review surface (preview, gallery, feedback,
               Approve/Request changes/Reject, history, posted content) — the
               SAME `DraftReviewPanel` `ReviewDraftDrawer` hosts. -->
          <v-window-item
            v-for="n in draftsTabItems"
            :key="`drafts-${n}`"
            value="drafts"
            eager
            data-test="board-card-drawer-drafts"
          >
            <DraftReviewPanel
              :agency-id="agencyId"
              :campaign-id="campaignId"
              :assignment-id="assignmentData?.id ?? null"
              :detail="detail"
              :loading="loading"
              :load-error="loadError"
              :can-review="canReview === true"
              @reviewed="onDraftReviewed"
            />
          </v-window-item>

          <v-window-item value="history" eager>
            <v-skeleton-loader v-if="loading" type="paragraph" />
            <v-alert
              v-else-if="loadError"
              type="error"
              variant="tonal"
              density="compact"
              data-test="board-card-drawer-history-error"
            >
              {{ t('app.campaigns.board.drawer.loadError') }}
            </v-alert>
            <div v-else data-test="board-card-drawer-history">
              <p
                v-if="movements.length === 0"
                class="text-medium-emphasis text-body-2"
                data-test="board-card-drawer-history-empty"
              >
                {{ t('app.campaigns.board.drawer.history.empty') }}
              </p>
              <v-list v-else lines="two" density="compact">
                <v-list-item
                  v-for="movement in movements"
                  :key="movement.id"
                  :data-test="`board-card-movement-${movement.id}`"
                >
                  <v-list-item-title>
                    {{ columnName(movement.attributes.from_column_id) }}
                    →
                    {{ columnName(movement.attributes.to_column_id) }}
                  </v-list-item-title>
                  <v-list-item-subtitle>
                    {{ triggerLabel(movement) }} ·
                    {{ movementDate(movement.attributes.created_at) }}
                  </v-list-item-subtitle>
                </v-list-item>
              </v-list>
            </div>
          </v-window-item>

          <!-- Profile (AH-080, D2b) — inline content, NOT the dialog wrapper
               (this drawer IS a v-dialog already). Lazy: mounts + fetches
               only once this tab has been activated at least once; stays
               mounted afterward (no re-fetch on a later re-visit). No creator
               (an assignment that failed to load) renders nothing — the same
               edge case the Messages tab handles by omission, not new copy. -->
          <v-window-item value="profile" data-test="board-card-drawer-profile">
            <CreatorProfileContent
              v-if="profileActivated && profileCreatorUlid !== null"
              :agency-id="agencyId"
              :creator-ulid="profileCreatorUlid"
              :assume-full="false"
            />
          </v-window-item>
        </v-window>
      </v-card-text>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.drawer-detail__avatar {
  background: rgba(var(--v-theme-on-surface), 0.08);
}
.drawer-detail__description {
  /* RichBrief's own <p>/<br> markup owns line breaks now (AH-081) — pre-wrap
     would additionally render the sanitized HTML's literal whitespace
     between tags, doubling every break into a blank line. */
  word-break: break-word;
}
.min-width-0 {
  min-width: 0;
}
</style>
