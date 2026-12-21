<script setup lang="ts">
/**
 * CreatorAssignmentDetailPage — the per-assignment submission surface (Sprint 9
 * Chunk 1, D-9). The flat invitation list links here; this is the home for the
 * draft version history + the state-dependent, FAIL-CLOSED actions:
 *
 *   - producing / contracted  → submit a draft (caption + presigned media
 *     upload + external links, via the chat-composer-style attach controls;
 *     draft-composer facelift dropped the hashtags/mentions fields). Backend
 *     lifts contracted → producing first (D-4).
 *   - revision_requested       → show the agency feedback (Chunk 2 writes it) +
 *     resubmit (a new version via the two-step machine path, D-6).
 *   - draft_submitted          → awaiting review (read-only).
 *   - approved                 → submit the post URL (approved → posted, D-7).
 *   - posted                   → awaiting verification (read-only — verifyLive is
 *     Chunk 2; the arc STOPS here at verification_status=pending).
 *   - accepted                 → review + accept the per-campaign contract (when
 *     attached); otherwise read-only until the agency issues one.
 *   - invited                  → accept / decline, the same pair the flat list
 *     offers, so a creator who opened the invitation to read it does not have to
 *     go back to answer it. Same endpoints, same copy, no confirm — a second
 *     door onto one action, not a second action.
 *   - anything else            → read-only.
 *
 * Only the ONE legal action for the current status is shown (fail-closed UI; the
 * backend fail-closes too — a stale submit 422s).
 */

import {
  formatCurrency,
  formatDateTime,
  ApiError,
  extractFieldErrors,
  uploadToPresignedUrl,
  type CreatorAssignmentDetailResource,
  type DraftLink,
  type DraftMediaInput,
} from '@catalyst/api-client'
import { computed, nextTick, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { VBottomSheet } from 'vuetify/components/VBottomSheet'
import { VDialog } from 'vuetify/components/VDialog'

import { useNativeLook } from '@/composables/useNativeLook'

import CampaignStatusBanner from '../components/CampaignStatusBanner.vue'
import CampaignStatusChip from '../components/CampaignStatusChip.vue'
import { creatorAssignmentsApi } from '../assignments.api'
import { assignmentStatusKey, isWaveRow, showsFee, whenWave } from '../waveWording'
import CreatorAttachmentsBlock from '../components/CreatorAttachmentsBlock.vue'
import RichBrief from '@/components/RichBrief.vue'
import { roundStateColor, roundStateKey } from '@/modules/campaigns/draftRounds'
import { creatorChatTransport } from '@/modules/messaging/api/messaging.api'
import ChatPanel from '@/modules/messaging/components/ChatPanel.vue'
import { reportSubject } from '@/modules/messaging/utils/reportProblem'

type DraftField = 'caption' | 'media' | 'links'
type PostedField = 'platform' | 'post_url'

type MediaUploadStatus = 'uploading' | 'done' | 'error'

interface MediaUploadItem {
  id: string
  fileName: string
  status: MediaUploadStatus
  s3_path: string | null
  mime_type: string | null
  kind: 'image' | 'video'
  duration_seconds: number | null
}

const PLATFORMS = ['instagram', 'tiktok', 'youtube'] as const

const { t, locale } = useI18n()
const route = useRoute()
const isNative = useNativeLook()

const ulid = computed(() => String(route.params.ulid ?? ''))

// The creator's inline chat thread for this assignment (Sprint 11, D-11).
const chatTransport = computed(() => (ulid.value !== '' ? creatorChatTransport(ulid.value) : null))
// AH-112 — the creator's "Report a problem" subject carries the assignment ulid.
const chatReportSubject = computed(() =>
  ulid.value !== '' ? reportSubject('assignment', ulid.value) : null,
)

const assignment = ref<CreatorAssignmentDetailResource | null>(null)
const loading = ref(false)
const loadedOnce = ref(false)
// Distinguish a true 404 (the assignment really isn't ours / doesn't exist)
// from any other failure (5xx, network) so a server error never masquerades
// as "not found" — the bare-catch trap that hid the missing-migration 500.
const loadError = ref<'not_found' | 'generic' | null>(null)
// The per-campaign manual-contract flag (NOT the e-sign vendor flag), D-5.
const perCampaignContractEnabled = ref(false)
// Whether THIS campaign requires a per-campaign contract (toggle-off-flow D3).
// The contract copy consults this so an OFF campaign never claims a contract is
// coming. With the D2 auto-advance an OFF assignment shouldn't sit at
// `accepted` at all; this is belt-and-suspenders for any residual row.
const requiresPerCampaignContract = ref(false)
// Whether THIS campaign asks its creators to post the deliverable (AH-069, D7).
// Seeded `true` — today's lifecycle — so a stale or partial payload never hides
// the post step from a creator who genuinely owes a post.
const creatorPostsContent = ref(true)
const snackbar = ref<{ color: string; text: string } | null>(null)

// Draft form state.
const caption = ref('')
const media = ref<MediaUploadItem[]>([])
const draftFieldErrors = ref<Partial<Record<DraftField, readonly string[]>>>({})
const submittingDraft = ref(false)

// Chat-composer-style attach controls (draft-composer facelift): a hidden OS
// file picker behind the paperclip icon, and a link dialog behind the link
// icon — mirroring RelationshipThreadView's file/link pair.
const fileInput = ref<HTMLInputElement | null>(null)
const draftLinks = ref<DraftLink[]>([])
const linkDialogOpen = ref(false)
const linkUrl = ref('')
const linkName = ref('')
const linkError = ref<string | null>(null)

// Posted-content form state.
const platform = ref<(typeof PLATFORMS)[number]>('instagram')
const postUrl = ref('')
const postedFieldErrors = ref<Partial<Record<PostedField, readonly string[]>>>({})
const submittingPosted = ref(false)
const acceptingContract = ref(false)

// In-place resubmit state (verification-resolution chunk, ACT3) — the creator
// edits the failed post URL in place, re-arming verification.
const inPlaceUrl = ref('')
const inPlaceFieldErrors = ref<Partial<Record<PostedField, readonly string[]>>>({})
const submittingInPlace = ref(false)

// The invitation answer (accept / decline) — mirrors the list's per-row pair.
// One flag for both buttons: whichever is clicked spins and the other disables,
// so a double-answer is impossible while a request is in flight.
const answering = ref<'accept' | 'decline' | null>(null)

const status = computed(() => assignment.value?.attributes.status ?? null)
// PL-6.1: a for-a-wave campaign. There is no contract and no draft here yet; a normal row never has the key.
const isWave = computed(() => isWaveRow(assignment.value?.attributes))
// Campaign attachments from the Files library, chunk B (AH-092, S6). The
// resource always sends an array (empty when nothing is creator-visible),
// so the `?? []` here is belt-and-suspenders, not a real fallback path.
const attachments = computed(() => assignment.value?.attributes.attachments ?? [])
const drafts = computed(() => assignment.value?.relationships.drafts ?? [])
const postedContent = computed(() => assignment.value?.relationships.posted_content ?? [])
const pendingContract = computed(() => assignment.value?.relationships.contract ?? null)

const canAcceptContract = computed(
  () =>
    !isWave.value &&
    status.value === 'accepted' &&
    pendingContract.value?.attributes.status === 'sent',
)
const isAwaitingContract = computed(
  () =>
    !isWave.value &&
    status.value === 'accepted' &&
    requiresPerCampaignContract.value &&
    perCampaignContractEnabled.value &&
    pendingContract.value?.attributes.status !== 'sent',
)
const isContractSigningDisabled = computed(
  () =>
    !isWave.value &&
    status.value === 'accepted' &&
    requiresPerCampaignContract.value &&
    !perCampaignContractEnabled.value,
)

// PL-6.1: never on a wave campaign ("Submit your draft" is not offered; the server refuses it too).
const canSubmitDraft = computed(
  () =>
    !isWave.value &&
    (status.value === 'producing' ||
      status.value === 'contracted' ||
      status.value === 'revision_requested'),
)
const isInvited = computed(() => status.value === 'invited')
const isResubmit = computed(() => status.value === 'revision_requested')
const isAwaitingReview = computed(() => status.value === 'draft_submitted')
// AH-069 (D7) — the toggle is read here as well as the status. On a hand-off
// campaign an approval completes the assignment, so `approved` is normally
// unreachable; the pairing covers the one gap that isn't — a campaign switched
// off while an assignment was already sitting at `approved`. Without it the
// creator is shown a post form whose submit the server refuses (the Q2 guard).
const canSubmitPosted = computed(() => status.value === 'approved' && creatorPostsContent.value)

/** The active (latest) posted-content row carries the live verification state. */
const latestPosted = computed(() => postedContent.value[postedContent.value.length - 1] ?? null)
/**
 * The failed-verification state (verification-resolution chunk, ACT3) — the
 * assignment is `posted` but the latest post failed (`not_found`/`mismatch`).
 * The creator may fix the URL in place whenever it is in this state (the
 * agency's nudge is not a precondition).
 */
const verificationFailed = computed(
  () =>
    status.value === 'posted' &&
    (latestPosted.value?.attributes.verification_status === 'not_found' ||
      latestPosted.value?.attributes.verification_status === 'mismatch'),
)
const isAwaitingVerification = computed(
  () => status.value === 'posted' && !verificationFailed.value,
)
/**
 * The post is confirmed live — automatically (`live_verified`) or by the
 * agency's manual override (`manually_verified`). One green banner closes the
 * loop so the creator knows nothing more is needed (AH-047).
 */
const isVerified = computed(
  () => status.value === 'live_verified' || status.value === 'manually_verified',
)
/**
 * The assignment ended at approval, because this campaign does not ask its
 * creators to post the deliverable (AH-069, D7).
 *
 * A THIRD branch alongside `isVerified`, deliberately not a widening of it. The
 * verified banner says the post was found and confirmed live; nothing was posted
 * here and nothing was verified, so borrowing that sentence would tell the
 * creator something untrue about their own work. Same shape, same colour,
 * different claim — and the claim is the part that has to be right.
 */
const isCompleteOnApproval = computed(() => status.value === 'completed_on_approval')

/** The most recent agency feedback (Chunk 2 populates `review_feedback`). */
const revisionFeedback = computed<string | null>(() => {
  for (const draft of drafts.value) {
    if (draft.attributes.review_feedback) return draft.attributes.review_feedback
  }
  return null
})

const mediaUploading = computed(() => media.value.some((m) => m.status === 'uploading'))
const readyMedia = computed(() =>
  media.value.filter((m) => m.status === 'done' && m.s3_path !== null),
)
// A draft is submittable with at least one of {media, links} (AH-044) — a link
// alone is a valid draft. Still blocked while any media upload is in flight.
const hasDraftContent = computed(() => readyMedia.value.length > 0 || draftLinks.value.length > 0)
const draftSubmittable = computed(() => hasDraftContent.value && !mediaUploading.value)

function newId(): string {
  return `media-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`
}

function formatMoney(minor: number | null, currency: string | null): string {
  return formatCurrency(minor, currency, locale.value)
}

function formatReviewedAt(iso: string | null): string {
  return formatDateTime(iso, locale.value)
}

// AH-103: `?focus=messages` (a new-message notification) scrolls the thread into view,
// once, after the first successful load.
const chatCard = ref<{ $el?: HTMLElement } | null>(null)
let focusPending = route.query.focus === 'messages'

async function load(): Promise<void> {
  loading.value = true
  loadError.value = null
  try {
    const res = await creatorAssignmentsApi.show(ulid.value)
    assignment.value = res.data
    perCampaignContractEnabled.value = res.meta?.per_campaign_contract_enabled ?? false
    requiresPerCampaignContract.value = res.meta?.requires_per_campaign_contract ?? false
    creatorPostsContent.value = res.meta?.creator_posts_content ?? true
    // Prefill the in-place edit with the failed URL so the creator edits, not retypes.
    inPlaceUrl.value = verificationFailed.value
      ? (latestPosted.value?.attributes.post_url ?? '')
      : ''
  } catch (err) {
    assignment.value = null
    loadError.value = err instanceof ApiError && err.status === 404 ? 'not_found' : 'generic'
  } finally {
    loading.value = false
    loadedOnce.value = true
  }
  if (focusPending && assignment.value !== null) {
    focusPending = false
    await nextTick()
    chatCard.value?.$el?.scrollIntoView?.({ block: 'start' })
  }
}

/**
 * Answer the invitation in place. The list's mechanics verbatim: the backend
 * `meta.code` picks the toast, and a reload re-renders the page in whatever
 * state the machine landed on — the buttons go with it.
 */
async function answer(action: 'accept' | 'decline'): Promise<void> {
  if (answering.value !== null) return
  answering.value = action
  try {
    const res =
      action === 'accept'
        ? await creatorAssignmentsApi.accept(ulid.value)
        : await creatorAssignmentsApi.decline(ulid.value)
    snackbar.value =
      res.meta.code === 'assignment.accepted'
        ? {
            color: 'success',
            text: isWave.value
              ? t('creator.ui.wave.acceptedToast')
              : t('creator.ui.assignments.toast.accepted'),
          }
        : { color: 'info', text: t('creator.ui.assignments.toast.declined') }
    await load()
  } catch {
    snackbar.value = { color: 'error', text: t('creator.ui.assignments.toast.error') }
  } finally {
    answering.value = null
  }
}

/**
 * Presigned two-phase upload per file: init → PUT (with the EXACT Content-Type
 * the backend signed, the latent-bug lesson) → complete (verify the object
 * landed) → record the storage path for the draft submission.
 */
/**
 * Patch a media item by id THROUGH the reactive ref array (not the captured
 * object) so the `readyMedia` / `mediaUploading` computeds recompute — mutating
 * the raw pushed object would silently bypass reactivity.
 */
function patchMedia(id: string, patch: Partial<MediaUploadItem>): void {
  const idx = media.value.findIndex((m) => m.id === id)
  if (idx === -1) return
  const current = media.value[idx]
  if (current === undefined) return
  media.value.splice(idx, 1, { ...current, ...patch })
}

async function onFilesSelected(files: File[] | File | null): Promise<void> {
  const list = files === null ? [] : Array.isArray(files) ? files : [files]
  for (const file of list) {
    const id = newId()
    media.value.push({
      id,
      fileName: file.name,
      status: 'uploading',
      s3_path: null,
      mime_type: file.type,
      kind: file.type.startsWith('image/') ? 'image' : 'video',
      duration_seconds: null,
    })
    try {
      const init = await creatorAssignmentsApi.initDraftMedia(ulid.value, {
        mime_type: file.type,
        declared_bytes: file.size,
      })
      // Content-Type MUST match the signed MIME (defaults to file.type; passed
      // explicitly to make the match unmissable).
      await uploadToPresignedUrl(init.data.upload_url, file, { contentType: file.type })
      const complete = await creatorAssignmentsApi.completeDraftMedia(ulid.value, {
        upload_id: init.data.upload_id,
      })
      patchMedia(id, { s3_path: complete.data.storage_path, status: 'done' })
    } catch {
      patchMedia(id, { status: 'error' })
    }
  }
}

function removeMedia(id: string): void {
  media.value = media.value.filter((m) => m.id !== id)
}

/** The paperclip icon → the hidden OS file picker (the chat-composer pattern). */
function openFilePicker(): void {
  fileInput.value?.click()
}

function onFilesPicked(event: Event): void {
  const input = event.target as HTMLInputElement
  const files = input.files === null ? [] : Array.from(input.files)
  input.value = ''
  void onFilesSelected(files)
}

function openLinkDialog(): void {
  linkError.value = null
  linkDialogOpen.value = true
}

/** Same URL guard as the chat composer: parseable + http(s) only. */
function addLink(): void {
  linkError.value = null
  const url = linkUrl.value.trim()
  let valid = false
  try {
    const parsed = new URL(url)
    valid = parsed.protocol === 'http:' || parsed.protocol === 'https:'
  } catch {
    valid = false
  }
  if (!valid) {
    linkError.value = t('app.messaging.relationship.linkInvalid')
    return
  }
  const name = linkName.value.trim()
  draftLinks.value = [...draftLinks.value, name === '' ? { url } : { url, name }]
  linkUrl.value = ''
  linkName.value = ''
  linkDialogOpen.value = false
}

function removeLink(index: number): void {
  draftLinks.value = draftLinks.value.filter((_, i) => i !== index)
}

function resetDraftForm(): void {
  caption.value = ''
  media.value = []
  draftLinks.value = []
  draftFieldErrors.value = {}
}

async function submitDraft(): Promise<void> {
  if (submittingDraft.value || !draftSubmittable.value) return
  submittingDraft.value = true
  draftFieldErrors.value = {}
  try {
    const payloadMedia: DraftMediaInput[] = readyMedia.value.map((m) => ({
      s3_path: m.s3_path as string,
      mime_type: m.mime_type ?? 'application/octet-stream',
      kind: m.kind,
      duration_seconds: m.duration_seconds,
    }))
    await creatorAssignmentsApi.submitDraft(ulid.value, {
      caption: caption.value.trim() === '' ? null : caption.value.trim(),
      media: payloadMedia,
      links: draftLinks.value.length > 0 ? [...draftLinks.value] : null,
    })
    snackbar.value = {
      color: 'success',
      text: t('creator.ui.assignments.detail.toast.draftSubmitted'),
    }
    resetDraftForm()
    await load()
  } catch (err) {
    if (err instanceof ApiError) {
      draftFieldErrors.value = extractFieldErrors<DraftField>(err)
    }
    if (Object.keys(draftFieldErrors.value).length === 0) {
      snackbar.value = { color: 'error', text: t('creator.ui.assignments.detail.toast.error') }
    }
  } finally {
    submittingDraft.value = false
  }
}

async function acceptContract(): Promise<void> {
  if (acceptingContract.value) return
  acceptingContract.value = true
  try {
    await creatorAssignmentsApi.acceptContract(ulid.value)
    snackbar.value = {
      color: 'success',
      text: t('creator.ui.assignments.detail.contract.toast.accepted'),
    }
    await load()
  } catch {
    snackbar.value = { color: 'error', text: t('creator.ui.assignments.detail.toast.error') }
  } finally {
    acceptingContract.value = false
  }
}

async function submitPostedContent(): Promise<void> {
  if (submittingPosted.value || postUrl.value.trim() === '') return
  submittingPosted.value = true
  postedFieldErrors.value = {}
  try {
    await creatorAssignmentsApi.submitPostedContent(ulid.value, {
      platform: platform.value,
      post_url: postUrl.value.trim(),
    })
    snackbar.value = { color: 'success', text: t('creator.ui.assignments.detail.toast.posted') }
    postUrl.value = ''
    await load()
  } catch (err) {
    if (err instanceof ApiError) {
      postedFieldErrors.value = extractFieldErrors<PostedField>(err)
    }
    if (Object.keys(postedFieldErrors.value).length === 0) {
      snackbar.value = { color: 'error', text: t('creator.ui.assignments.detail.toast.error') }
    }
  } finally {
    submittingPosted.value = false
  }
}

/**
 * Edit the failed post URL in place (verification-resolution chunk, ACT3). The
 * backend resets verification → pending + re-dispatches the verify job; the
 * assignment stays `posted`. Reloading reflects the re-armed pending state.
 */
async function resubmitInPlace(): Promise<void> {
  if (submittingInPlace.value || inPlaceUrl.value.trim() === '') return
  submittingInPlace.value = true
  inPlaceFieldErrors.value = {}
  try {
    await creatorAssignmentsApi.updatePostedContent(ulid.value, {
      post_url: inPlaceUrl.value.trim(),
    })
    snackbar.value = {
      color: 'success',
      text: t('creator.ui.assignments.detail.resubmitInPlace.toast'),
    }
    await load()
  } catch (err) {
    if (err instanceof ApiError) {
      inPlaceFieldErrors.value = extractFieldErrors<PostedField>(err)
    }
    if (Object.keys(inPlaceFieldErrors.value).length === 0) {
      snackbar.value = { color: 'error', text: t('creator.ui.assignments.detail.toast.error') }
    }
  } finally {
    submittingInPlace.value = false
  }
}

onMounted(() => {
  void load()
})
</script>

<template>
  <section class="creator-assignment-detail" data-testid="creator-assignment-detail">
    <RouterLink
      :to="{ name: 'creator.assignments' }"
      class="text-body-2"
      data-testid="assignment-detail-back"
    >
      ← {{ t('creator.ui.assignments.detail.back') }}
    </RouterLink>

    <v-skeleton-loader
      v-if="loading && !loadedOnce"
      type="article"
      data-testid="assignment-detail-skeleton"
    />

    <template v-else-if="assignment !== null">
      <header class="d-flex align-center ga-3 flex-wrap">
        <h1 class="text-h4">{{ assignment.attributes.campaign?.name ?? '—' }}</h1>
        <v-chip
          size="small"
          variant="tonal"
          :data-status="isNative ? assignment.attributes.status : undefined"
          data-testid="assignment-detail-status"
        >
          {{ t(assignmentStatusKey(assignment.attributes)) }}
        </v-chip>
        <!-- AH-107: the CAMPAIGN's state (all five, Q3). The header is flex-wrap, and the chip is
             `flex: 0 0 auto`, so it wraps to a new line rather than squeezing. -->
        <CampaignStatusChip
          :status="assignment.attributes.campaign?.status"
          surface="assignment"
          data-testid="assignment-detail-campaign-status"
        />
      </header>
      <p class="text-body-2 text-medium-emphasis">
        <span v-if="assignment.attributes.campaign?.brand_name">
          {{ assignment.attributes.campaign.brand_name
          }}{{ showsFee(assignment.attributes) ? ' · ' : '' }}
        </span>
        <template v-if="showsFee(assignment.attributes)">
          {{ t('creator.ui.assignments.fee') }}:
          {{
            formatMoney(
              assignment.attributes.agreed_fee_minor_units,
              assignment.attributes.agreed_fee_currency,
            )
          }}<span v-if="assignment.attributes.fee_per" data-testid="assignment-detail-fee-per">
            / {{ assignment.attributes.fee_per }}</span
          >
        </template>
      </p>

      <v-alert
        v-for="n in whenWave(assignment.attributes, 'invited', 1)"
        :key="`wave-invite-${n}`"
        type="info"
        variant="tonal"
        data-testid="assignment-detail-wave-invite"
      >
        {{
          t('creator.ui.wave.invitedAs', { campaign: assignment.attributes.campaign?.name ?? '' })
        }}
      </v-alert>
      <v-alert
        v-for="n in whenWave(assignment.attributes, 'candidate', 1)"
        :key="`wave-candidate-${n}`"
        type="success"
        variant="tonal"
        data-testid="assignment-detail-wave-candidate"
      >
        {{ t('creator.ui.wave.acceptedToast') }}
      </v-alert>
      <!-- PL-6.2: the agency sent the brief. Zero-or-one list: a normal row gains no node. -->
      <v-alert
        v-for="n in whenWave(assignment.attributes, 'confirmed', 1)"
        :key="`wave-confirmed-${n}`"
        type="success"
        variant="tonal"
        data-testid="assignment-detail-wave-confirmed"
      >
        {{
          t('creator.ui.wave.confirmedNotice', {
            campaign: assignment.attributes.campaign?.name ?? '',
          })
        }}
        <template v-if="assignment.attributes.has_brief" #append>
          <v-btn
            variant="flat"
            color="primary"
            size="small"
            :to="{ name: 'creator.assignment.brief', params: { ulid } }"
            data-testid="assignment-detail-open-brief"
          >
            {{ t('creator.ui.wave.openBrief') }}
          </v-btn>
        </template>
      </v-alert>
      <div
        v-for="n in whenWave(assignment.attributes, 'not_selected', 1)"
        :key="`wave-not-selected-${n}`"
        class="assignment-detail__not-selected"
        data-testid="assignment-detail-not-selected"
      >
        <p class="assignment-detail__not-selected-title">
          {{ t('creator.ui.wave.notSelectedTitle') }}
        </p>
        <figure
          v-if="assignment.attributes.not_selected_note"
          class="assignment-detail__not-selected-note"
          data-testid="assignment-detail-not-selected-note"
        >
          <figcaption>{{ t('creator.ui.wave.noteLabel') }}</figcaption>
          <blockquote>{{ assignment.attributes.not_selected_note }}</blockquote>
        </figure>
      </div>

      <!-- AH-107 (Q2): paused / completed / cancelled. DISPLAY ONLY: every action
           below still renders; the campaign status gates nothing (tech-debt row). -->
      <CampaignStatusBanner :status="assignment.attributes.campaign?.status" />

      <!-- The campaign's own description (AH-097 — closes the AH-032 gap: an
           invited/assigned creator could previously read only the agency's
           offer_description below, never the campaign's own description,
           even though the Jobs Board detail door already serves this same
           field to every rostered creator). Absent → block absent, not an
           empty card. -->
      <section
        v-if="assignment.attributes.campaign?.description"
        class="assignment-detail__section"
      >
        <h2 class="text-subtitle-1">{{ t('creator.ui.assignments.detail.about') }}</h2>
        <RichBrief
          :text="assignment.attributes.campaign.description"
          class="text-body-2 assignment-campaign-description"
          data-testid="assignment-detail-campaign-description"
        />
      </section>

      <!-- The agency's offer expectations + attachment (invite-offer-details
           batch). Minimal rich text (AH-081) via RichBrief. -->
      <RichBrief
        v-if="assignment.attributes.offer_description"
        :text="assignment.attributes.offer_description"
        class="text-body-2 assignment-offer-description"
        data-testid="assignment-detail-offer-description"
      />
      <div v-if="assignment.attributes.offer_attachment?.url">
        <v-chip
          size="small"
          variant="tonal"
          prepend-icon="mdi-paperclip"
          :href="assignment.attributes.offer_attachment.url"
          target="_blank"
          rel="noopener noreferrer"
          data-testid="assignment-detail-attachment"
        >
          {{ assignment.attributes.offer_attachment.name }}
        </v-chip>
      </div>

      <!-- Campaign attachments from the Files library, chunk B (AH-092, S6) —
           the shared block also used on the Jobs Board job-detail page. -->
      <CreatorAttachmentsBlock :attachments="attachments" />

      <!-- Answer the invitation without going back to the list. Same endpoints,
           same copy and the same button shapes as the list's per-row pair. -->
      <div v-if="isInvited" class="invitation-actions" data-testid="assignment-detail-actions">
        <v-btn
          color="primary"
          variant="flat"
          size="small"
          :loading="answering === 'accept'"
          :disabled="answering === 'decline'"
          data-testid="assignment-detail-accept"
          @click="answer('accept')"
        >
          {{ t('creator.ui.assignments.accept') }}
        </v-btn>
        <v-btn
          color="error"
          variant="outlined"
          size="small"
          :loading="answering === 'decline'"
          :disabled="answering === 'accept'"
          data-testid="assignment-detail-decline"
          @click="answer('decline')"
        >
          {{ t('creator.ui.assignments.decline') }}
        </v-btn>
      </div>

      <!-- Inline chat thread with the agency (Sprint 11, D-11) -->
      <v-card ref="chatCard" variant="outlined" data-testid="assignment-chat">
        <v-card-title class="text-h6">
          {{ t('app.messaging.title') }}
        </v-card-title>
        <v-card-text>
          <ChatPanel :transport="chatTransport" :report-subject="chatReportSubject" />
        </v-card-text>
      </v-card>

      <!-- revision_requested feedback (Chunk 2 writes the feedback text) -->
      <v-alert
        v-if="isResubmit"
        type="warning"
        variant="tonal"
        data-testid="assignment-revision-feedback"
      >
        <div class="font-weight-medium">
          {{ t('creator.ui.assignments.detail.revision.title') }}
        </div>
        <div v-if="revisionFeedback" class="assignment-revision-feedback">
          {{ revisionFeedback }}
        </div>
        <div v-else class="text-medium-emphasis">
          {{ t('creator.ui.assignments.detail.revision.noFeedback') }}
        </div>
      </v-alert>

      <!-- Per-campaign contract review (accepted + contract sent) -->
      <v-card v-if="canAcceptContract" data-testid="assignment-contract-form">
        <v-card-title class="text-h6">
          {{
            pendingContract?.attributes.title ?? t('creator.ui.assignments.detail.contract.title')
          }}
        </v-card-title>
        <v-card-text class="d-flex flex-column ga-3">
          <p v-if="pendingContract?.attributes.body_markdown" class="text-body-2">
            {{ pendingContract.attributes.body_markdown }}
          </p>
          <v-btn
            v-if="pendingContract?.attributes.view_url"
            variant="outlined"
            prepend-icon="mdi-file-pdf-box"
            :href="pendingContract.attributes.view_url"
            target="_blank"
            rel="noopener noreferrer"
            data-testid="assignment-contract-view"
          >
            {{ t('creator.ui.assignments.detail.contract.viewPdf') }}
          </v-btn>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn
            color="primary"
            variant="flat"
            :loading="acceptingContract"
            data-testid="assignment-contract-accept"
            @click="acceptContract"
          >
            {{ t('creator.ui.assignments.detail.contract.accept') }}
          </v-btn>
        </v-card-actions>
      </v-card>

      <!-- Accepted, contract signing disabled (flag OFF — nothing to do yet) -->
      <v-alert
        v-else-if="isContractSigningDisabled"
        type="info"
        variant="tonal"
        data-testid="assignment-contract-signing-disabled"
      >
        {{ t('creator.ui.assignments.detail.contract.signingDisabled') }}
      </v-alert>

      <!-- Accepted, waiting for agency to issue the contract -->
      <v-alert
        v-else-if="isAwaitingContract"
        type="info"
        variant="tonal"
        data-testid="assignment-awaiting-contract"
      >
        {{ t('creator.ui.assignments.detail.contract.awaitingAgency') }}
      </v-alert>

      <!-- Draft submit / resubmit form (producing / contracted / revision_requested) -->
      <v-card v-if="canSubmitDraft" data-testid="assignment-draft-form">
        <v-card-title class="text-h6">
          {{
            isResubmit
              ? t('creator.ui.assignments.detail.draft.resubmitTitle')
              : t('creator.ui.assignments.detail.draft.submitTitle')
          }}
        </v-card-title>
        <v-card-text class="d-flex flex-column ga-3">
          <v-textarea
            v-model="caption"
            :label="t('creator.ui.assignments.detail.draft.caption')"
            variant="outlined"
            rows="3"
            auto-grow
            :error-messages="draftFieldErrors.caption as string[]"
            data-testid="assignment-draft-caption"
          />
          <!-- Chat-composer-style attach pair (draft-composer facelift): a
               paperclip for files (hidden OS picker) + a link icon for
               external URLs — mirrors RelationshipThreadView. The label sits
               ABOVE the pair as a section heading, not beside the icons. -->
          <div>
            <div class="text-caption text-medium-emphasis mb-1">
              {{ t('creator.ui.assignments.detail.draft.media') }}
            </div>
            <div class="d-flex align-center ga-2">
              <v-btn
                icon="mdi-paperclip"
                variant="tonal"
                size="small"
                :aria-label="t('creator.ui.assignments.detail.draft.media')"
                data-testid="assignment-draft-attach-file"
                @click="openFilePicker"
              />
              <v-btn
                icon="mdi-link-variant"
                variant="tonal"
                size="small"
                :aria-label="t('app.messaging.relationship.addLink')"
                data-testid="assignment-draft-attach-link"
                @click="openLinkDialog"
              />
            </div>
          </div>
          <input
            ref="fileInput"
            type="file"
            multiple
            accept="image/*,video/*"
            class="d-none"
            data-testid="assignment-draft-media-input"
            @change="onFilesPicked"
          />
          <p v-if="draftFieldErrors.media" class="text-caption text-error mb-0">
            {{ (draftFieldErrors.media as string[]).join(' ') }}
          </p>
          <p v-if="draftFieldErrors.links" class="text-caption text-error mb-0">
            {{ (draftFieldErrors.links as string[]).join(' ') }}
          </p>

          <v-list
            v-if="media.length > 0"
            density="compact"
            data-testid="assignment-draft-media-list"
          >
            <v-list-item
              v-for="m in media"
              :key="m.id"
              :data-testid="`assignment-draft-media-${m.id}`"
            >
              <template #prepend>
                <v-icon icon="mdi-paperclip" size="small" />
              </template>
              <v-list-item-title>{{ m.fileName }}</v-list-item-title>
              <v-list-item-subtitle>
                {{ t(`creator.ui.assignments.detail.draft.mediaStatus.${m.status}`) }}
              </v-list-item-subtitle>
              <template #append>
                <v-btn
                  icon="mdi-close"
                  size="x-small"
                  variant="text"
                  :disabled="m.status === 'uploading'"
                  @click="removeMedia(m.id)"
                />
              </template>
            </v-list-item>
          </v-list>

          <v-list
            v-if="draftLinks.length > 0"
            density="compact"
            data-testid="assignment-draft-links-list"
          >
            <v-list-item
              v-for="(link, i) in draftLinks"
              :key="`${link.url}-${i}`"
              :data-testid="`assignment-draft-link-${i}`"
            >
              <template #prepend>
                <v-icon icon="mdi-link-variant" size="small" />
              </template>
              <v-list-item-title>{{ link.name ?? link.url }}</v-list-item-title>
              <v-list-item-subtitle v-if="link.name">{{ link.url }}</v-list-item-subtitle>
              <template #append>
                <v-btn icon="mdi-close" size="x-small" variant="text" @click="removeLink(i)" />
              </template>
            </v-list-item>
          </v-list>

          <!-- The chat composer's link dialog, verbatim mechanics. -->
          <component
            :is="isNative ? VBottomSheet : VDialog"
            v-model="linkDialogOpen"
            max-width="420"
            data-testid="assignment-draft-link-dialog"
          >
            <v-card>
              <v-card-text class="d-flex flex-column ga-3">
                <v-text-field
                  v-model="linkUrl"
                  :label="t('app.messaging.relationship.linkUrl')"
                  :error-messages="linkError ? [linkError] : []"
                  density="comfortable"
                  variant="outlined"
                  hide-details="auto"
                  data-testid="assignment-draft-link-url"
                />
                <v-text-field
                  v-model="linkName"
                  :label="t('app.messaging.relationship.linkName')"
                  density="comfortable"
                  variant="outlined"
                  hide-details
                  data-testid="assignment-draft-link-name"
                />
                <v-btn
                  color="primary"
                  size="large"
                  block
                  :disabled="linkUrl.trim() === ''"
                  data-testid="assignment-draft-link-add"
                  @click="addLink"
                >
                  {{ t('app.messaging.relationship.addLink') }}
                </v-btn>
              </v-card-text>
            </v-card>
          </component>
        </v-card-text>
        <v-card-actions>
          <p
            v-if="!hasDraftContent"
            class="text-caption text-medium-emphasis mb-0"
            data-testid="assignment-draft-empty-hint"
          >
            {{ t('creator.ui.assignments.detail.draft.emptyHint') }}
          </p>
          <v-spacer />
          <v-btn
            color="primary"
            variant="flat"
            :loading="submittingDraft"
            :disabled="!draftSubmittable"
            data-testid="assignment-draft-submit"
            @click="submitDraft"
          >
            {{
              isResubmit
                ? t('creator.ui.assignments.detail.draft.resubmit')
                : t('creator.ui.assignments.detail.draft.submit')
            }}
          </v-btn>
        </v-card-actions>
      </v-card>

      <!-- Awaiting review (draft_submitted) -->
      <v-alert
        v-else-if="isAwaitingReview"
        type="info"
        variant="tonal"
        data-testid="assignment-awaiting-review"
      >
        {{ t('creator.ui.assignments.detail.awaitingReview') }}
      </v-alert>

      <!-- Posted-content form (approved → posted) -->
      <v-card v-else-if="canSubmitPosted" data-testid="assignment-posted-form">
        <v-card-title class="text-h6">
          {{ t('creator.ui.assignments.detail.posted.title') }}
        </v-card-title>
        <v-card-text class="d-flex flex-column ga-3">
          <v-select
            v-model="platform"
            :items="PLATFORMS"
            :label="t('creator.ui.assignments.detail.posted.platform')"
            variant="outlined"
            density="compact"
            :error-messages="postedFieldErrors.platform as string[]"
            data-testid="assignment-posted-platform"
          />
          <v-text-field
            v-model="postUrl"
            :label="t('creator.ui.assignments.detail.posted.url')"
            variant="outlined"
            density="compact"
            :error-messages="postedFieldErrors.post_url as string[]"
            data-testid="assignment-posted-url"
          />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn
            color="primary"
            variant="flat"
            :loading="submittingPosted"
            :disabled="postUrl.trim() === ''"
            data-testid="assignment-posted-submit"
            @click="submitPostedContent"
          >
            {{ t('creator.ui.assignments.detail.posted.submit') }}
          </v-btn>
        </v-card-actions>
      </v-card>

      <!-- Failed verification (posted + not_found/mismatch) — fix the URL in place -->
      <v-card
        v-else-if="verificationFailed"
        variant="outlined"
        data-testid="assignment-resubmit-in-place-form"
      >
        <v-card-title class="text-h6">
          {{ t('creator.ui.assignments.detail.resubmitInPlace.title') }}
        </v-card-title>
        <v-card-text class="d-flex flex-column ga-3">
          <v-alert type="warning" variant="tonal" density="compact">
            {{ t('creator.ui.assignments.detail.resubmitInPlace.intro') }}
          </v-alert>
          <v-text-field
            v-model="inPlaceUrl"
            :label="t('creator.ui.assignments.detail.resubmitInPlace.url')"
            variant="outlined"
            density="compact"
            :error-messages="inPlaceFieldErrors.post_url as string[]"
            data-testid="assignment-resubmit-in-place-url"
          />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn
            color="primary"
            variant="flat"
            :loading="submittingInPlace"
            :disabled="inPlaceUrl.trim() === ''"
            data-testid="assignment-resubmit-in-place-submit"
            @click="resubmitInPlace"
          >
            {{ t('creator.ui.assignments.detail.resubmitInPlace.submit') }}
          </v-btn>
        </v-card-actions>
      </v-card>

      <!-- Awaiting verification (posted) — the arc STOPS here this chunk -->
      <v-alert
        v-else-if="isAwaitingVerification"
        type="success"
        variant="tonal"
        data-testid="assignment-awaiting-verification"
      >
        {{ t('creator.ui.assignments.detail.awaitingVerification') }}
      </v-alert>

      <!-- Verified (live or manual) — the loop is closed, nothing more to do -->
      <v-alert
        v-else-if="isVerified"
        type="success"
        variant="tonal"
        data-testid="assignment-verified-notice"
      >
        {{ t('creator.ui.assignments.detail.verifiedNotice') }}
      </v-alert>

      <!--
        Complete at approval (AH-069, D7) — this campaign's creators do not post
        the deliverable, so the approval WAS the finish line. Its own branch and
        its own sentence: it must never claim the post was verified, because
        there is no post.
      -->
      <v-alert
        v-else-if="isCompleteOnApproval"
        type="success"
        variant="tonal"
        data-testid="assignment-completed-on-approval-notice"
      >
        {{ t('creator.ui.assignments.detail.completedOnApprovalNotice') }}
      </v-alert>

      <!-- Draft version history (always shown when versions exist, D-6) -->
      <v-card v-if="drafts.length > 0" variant="outlined" data-testid="assignment-draft-history">
        <v-card-title class="text-subtitle-1">
          {{ t('creator.ui.assignments.detail.history.title') }}
        </v-card-title>
        <v-card-text class="d-flex flex-column ga-2">
          <v-sheet
            v-for="draft in drafts"
            :key="draft.id"
            :color="roundStateColor(draft.attributes.review_status, assignment.attributes.status)"
            variant="tonal"
            rounded="lg"
            class="pa-3 draft-round-card"
            :data-testid="`assignment-draft-version-${draft.attributes.version}`"
          >
            <div class="text-body-1 font-weight-bold">
              {{
                t(roundStateKey(draft.attributes.review_status, assignment.attributes.status), {
                  n: draft.attributes.version,
                })
              }}
            </div>
            <div v-if="draft.attributes.caption" class="text-body-2 mt-1">
              {{ draft.attributes.caption }}
            </div>
            <!--
              What came back on this round, and when (AH-068, D3). The agency has
              always been able to read its own feedback per round; without this the
              creator could only ever see the LATEST round's note, in the revision
              banner. A round closed without a note renders only the timestamp —
              there is no honest sentence to put in the agency's mouth (AH-043).
            -->
            <div
              v-if="draft.attributes.review_feedback"
              class="text-body-2 mt-1 draft-round-feedback"
              :data-testid="`assignment-draft-feedback-${draft.attributes.version}`"
            >
              {{ draft.attributes.review_feedback }}
            </div>
            <div
              v-if="draft.attributes.reviewed_at"
              class="text-caption text-medium-emphasis mt-1"
              :data-testid="`assignment-draft-reviewed-at-${draft.attributes.version}`"
            >
              {{
                t('creator.ui.assignments.detail.history.reviewedAt', {
                  date: formatReviewedAt(draft.attributes.reviewed_at),
                })
              }}
            </div>
          </v-sheet>
        </v-card-text>
      </v-card>

      <!-- Posted content summary -->
      <v-card
        v-if="postedContent.length > 0"
        variant="outlined"
        data-testid="assignment-posted-summary"
      >
        <v-card-title class="text-subtitle-1">
          {{ t('creator.ui.assignments.detail.posted.summaryTitle') }}
        </v-card-title>
        <v-list density="compact">
          <v-list-item v-for="post in postedContent" :key="post.id">
            <v-list-item-title>{{ post.attributes.post_url }}</v-list-item-title>
            <v-list-item-subtitle>
              {{ post.attributes.platform }} ·
              {{
                t(
                  `creator.ui.assignments.detail.verificationStatus.${post.attributes.verification_status}`,
                )
              }}
            </v-list-item-subtitle>
          </v-list-item>
        </v-list>
      </v-card>
    </template>

    <v-alert
      v-else-if="loadError === 'not_found'"
      type="error"
      variant="tonal"
      data-testid="assignment-detail-not-found"
    >
      <div class="d-flex align-center ga-3 flex-wrap">
        <span>{{ t('creator.ui.assignments.detail.notFound') }}</span>
        <!-- AH-103: a notification tap can land here (a deleted or foreign assignment),
             so the way out leads back to where the user came from. -->
        <v-btn
          size="small"
          variant="tonal"
          :to="{ name: 'creator.notifications' }"
          data-testid="assignment-detail-not-found-action"
        >
          {{ t('creator.ui.assignments.detail.notFoundAction') }}
        </v-btn>
      </div>
    </v-alert>

    <v-alert v-else type="error" variant="tonal" data-testid="assignment-detail-load-error">
      <div class="d-flex align-center ga-3 flex-wrap">
        <span>{{ t('creator.ui.assignments.detail.loadFailed') }}</span>
        <v-btn
          size="small"
          variant="tonal"
          :loading="loading"
          data-testid="assignment-detail-retry"
          @click="load"
        >
          {{ t('creator.ui.assignments.detail.retry') }}
        </v-btn>
      </div>
    </v-alert>

    <v-snackbar
      :model-value="snackbar !== null"
      :timeout="3000"
      :color="snackbar?.color"
      data-testid="assignment-detail-snackbar"
      @update:model-value="
        (v) => {
          if (!v) snackbar = null
        }
      "
    >
      {{ snackbar?.text }}
    </v-snackbar>
  </section>
</template>

<style scoped>
.creator-assignment-detail {
  display: flex;
  flex-direction: column;
  gap: 20px;
}

/* RichBrief's own <p>/<br> markup owns line breaks now (AH-081) — pre-wrap
   would additionally render the sanitized HTML's literal whitespace between
   tags, doubling every break into a blank line. The other two fields below
   are still plain-text interpolation and keep pre-wrap. */
.assignment-offer-description,
.assignment-campaign-description {
  word-break: break-word;
}

.assignment-detail__section {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.assignment-revision-feedback,
.draft-round-feedback {
  white-space: pre-wrap;
  word-break: break-word;
}

.invitation-actions {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}

/* Mobile: the pair shares the width on one line, as it does in the list. */
@media (max-width: 599px) {
  .invitation-actions > * {
    flex: 1 1 0;
    min-width: 0;
  }
}
/* PL-6.1: the "not selected" card — the creator app's own card look (frame 12h), neutral not red. */
.assignment-detail__not-selected {
  padding: 16px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 12px;
  background: rgba(var(--v-theme-on-surface), 0.04);
}
.assignment-detail__not-selected-title {
  margin: 0;
  font-weight: 600;
}
.assignment-detail__not-selected-note {
  margin: 8px 0 0;
  padding: 8px 12px;
  border-radius: 8px;
  background: rgba(var(--v-theme-on-surface), 0.05);
}
.assignment-detail__not-selected-note figcaption {
  font-size: 0.75rem;
  opacity: 0.7;
}
.assignment-detail__not-selected-note blockquote {
  margin: 2px 0 0;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
</style>
