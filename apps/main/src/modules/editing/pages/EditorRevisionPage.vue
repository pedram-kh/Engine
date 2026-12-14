<script setup lang="ts">
/**
 * PL-7.3 Stage 2 — the editor's revision round of one job (frame 06, `209:8644`). Three columns as the frame: the job's ads (the ones
 * sent back marked "Changes", the approved ones "Approved" and locked), the player of the ad shown with its comment markers and
 * drawings, and the feedback: the reviewer's note and the comments in time order, each with the editor's own "done" tick and its
 * replies (walk ruling C1: the editor answers under a comment, no longer as a separate comment of their own). Under the player, the upload of the next version for an ad sent back (the PL-7.2 uploader,
 * `AdCard`). "Resubmit · n/m fixed" at the top, enabled once every ad sent back has a new version, with the reason beside it until then.
 *
 * Left out of frame 06: "Download comments (.xml for Premiere)" (not in PL-7.3) and the client's tag (PL-8). Time is `m:ss.t`.
 * `?comment=<client comment>` (the bell of the agency's answer, R.X.19) opens the ad that comment is on, with the comment in view.
 * With `editing_enabled` off the editor shell draws one sentence instead of this page, so it makes no request (EditorLayout).
 */
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useDisplay } from 'vuetify'
import { useRoute, useRouter, type LocationQueryRaw } from 'vue-router'
import type {
  EditingAdVersion,
  EditingAdsPage,
  EditingComment,
  EditingDrawingShape,
  EditingJob,
  EditingReviewVersion,
  EditingRevisionAd,
  EditingRevisionClientComment,
  EditingRevisions,
} from '@catalyst/api-client'

import { useAgencyStore } from '@/core/stores/useAgencyStore'
import AgencyStatusPill from '@/modules/agency/components/AgencyStatusPill.vue'
import type { AgencyStatusTone } from '@/modules/agency/status/agencyStatusTones'
import AdCard from '@/modules/editing/components/AdCard.vue'
import { editingApi } from '@/modules/editing/api/editing.api'
import { editingErrorCode, editingErrorKey } from '@/modules/editing/editingErrors'
import { AD_STATE_TONES, hookText } from '@/modules/editing/adView'
import { formatDay, scriptLanguages } from '@/modules/editing/jobView'
import {
  CommentList,
  EarlierComments,
  formatTimecode,
  ReplyThread,
  ReviewPlayer,
  type CommentFilter,
} from '@catalyst/client-view/player'
import { agencyReviewPlayerApi } from '@/modules/editing/review/agencyReviewPlayerApi'
import { useReviewPlayerStrings } from '@/modules/editing/review/useReviewPlayerStrings'
import '@/modules/editing/editing.css'

const { t, locale } = useI18n()
// PL-7.3 walk C7: at 1280 px and up the player leads; the upload card goes compact (small thumbnail).
const { lgAndUp } = useDisplay()
const route = useRoute()
const router = useRouter()
const agencyStore = useAgencyStore()

const jobId = computed(() => String(route.params.jobUlid ?? ''))
const agencyId = computed(() => agencyStore.currentAgencyId)
/** The player's calls, the same `editingApi` calls as before the move (PL-8 Session A); the page shows the player only with an agency. */
const playerApi = computed(() =>
  agencyId.value === null ? null : agencyReviewPlayerApi(agencyId.value),
)
const playerStrings = useReviewPlayerStrings()

const rev = ref<EditingRevisions | null>(null)
const page = ref<EditingAdsPage | null>(null)
const job = ref<EditingJob | null>(null)
const state = ref<'loading' | 'ready' | 'error' | 'missing'>('loading')

const adId = ref<string | null>(null)
const versionId = ref<string | null>(null)
const comments = ref<EditingComment[]>([])
const filter = ref<CommentFilter>('all')
const activeId = ref<string | null>(null)
const busyId = ref<string | null>(null)
const opError = ref<string | null>(null)
const nowMs = ref(0)
const paused = ref(true)
const resubmitting = ref(false)
const resubmitted = ref(false)
const uploading = ref(false)

const player = ref<InstanceType<typeof ReviewPlayer> | null>(null)
const playerBox = ref<HTMLElement | null>(null)
const root = ref<HTMLElement | null>(null)
const STATE_TONES: Record<string, AgencyStatusTone> = AD_STATE_TONES

const ad = computed<EditingRevisionAd | null>(
  () =>
    rev.value?.ads.find((a) => a.id === adId.value) ??
    rev.value?.ads.find((a) => a.in_round) ??
    rev.value?.ads[0] ??
    null,
)
const pageAd = computed(() => page.value?.ads.find((a) => a.id === ad.value?.id) ?? null)
/** R.6.17: the version the client judged, when the ad shown is not one of the round (an approved one). */
const roundVersion = computed(
  () => rev.value?.ads.find((a) => a.sent_back_version !== null)?.sent_back_version?.number ?? '—',
)
const sentBackId = computed(() => ad.value?.sent_back_version?.id ?? null)
/** The versions the switch offers: the one sent back and, once uploaded, the newer current one. */
const switchVersions = computed(() => {
  const a = ad.value
  if (a === null) return []
  const out: Array<{ id: string; number: number; sentBack: boolean; current: boolean }> = []
  if (a.sent_back_version !== null)
    out.push({
      ...a.sent_back_version,
      sentBack: true,
      current: a.sent_back_version.id === a.current_version?.id,
    })
  if (a.current_version !== null && a.current_version.id !== a.sent_back_version?.id)
    out.push({ ...a.current_version, sentBack: false, current: true })
  // R.6.6: an older version played from the upload card is shown in the switch too, so the page says what is playing.
  const older = pageAd.value?.versions.find((v) => v.id === versionId.value)
  if (older !== undefined && !out.some((v) => v.id === older.id))
    out.unshift({ id: older.id, number: older.number, sentBack: false, current: false })
  return out
})
const showingSentBack = computed(
  () => versionId.value !== null && versionId.value === sentBackId.value,
)
const playerVersion = computed<EditingReviewVersion | null>(() => {
  const v = pageAd.value?.versions.find((x) => x.id === versionId.value) ?? null
  return v === null ? null : toReviewVersion(v, v.id === pageAd.value?.current_version)
})
/** C2: the comments of the newer current version, read when it is shown (usually none during a round). */
const currentComments = ref<EditingComment[]>([])
/** The list shown: the sent-back version's comments, or the newer version's own (markers never point at another version's moments). */
const shownComments = computed(() =>
  showingSentBack.value ? comments.value : currentComments.value,
)
/**
 * PL-9.1 walk F3: with no comment on the version shown there is no list: an empty "Comments: All 0" under the client's comments
 * contradicted them. The list also carries the reviewer's comments the editor ticks off, so it says "Your comments" only when every
 * comment in it is the editor's own.
 */
const listTitle = computed(() =>
  shownComments.value.every((c) => c.mine) ? t('app.editing.revisions.yourComments') : undefined,
)
/**
 * PL-8 walk R.6.3 (F3): the brand's comments on the version shown, as the player reads a comment, so they get a marker on the timeline
 * and their drawing on the picture. The author is the word "Client", never a name (the server sends none).
 */
const clientComments = computed<EditingComment[]>(() =>
  (ad.value?.client_comments ?? [])
    .filter((c) => c.at_ms !== null && c.version.id !== null && c.version.id === versionId.value)
    .map((c) => ({
      id: c.id,
      at_ms: c.at_ms ?? 0,
      body: c.body,
      drawing: c.drawing,
      removed: false,
      author_kind: 'client',
      author: { id: '', name: t('app.editing.client.feedback.client'), is_editor: false },
      mine: false,
      done: c.done === true,
      round: 0,
      edited_at: null,
      created_at: '',
      can: { edit: false, remove: false, tick: false, reply: false },
      replies: [],
    })),
)
/** R.X.9 and R.X.10: the client's comments in the list, each with its tick and the editor's questions to the agency under it. */
const clientRows = computed(() =>
  (ad.value?.client_comments ?? []).map((c) => ({
    c,
    time: c.at_ms === null ? null : formatTimecode(c.at_ms),
    thread: {
      id: c.id,
      at_ms: c.at_ms ?? 0,
      body: c.body,
      drawing: null,
      removed: false,
      author_kind: 'client',
      author: null,
      mine: false,
      done: c.done === true,
      round: 0,
      edited_at: null,
      created_at: '',
      can: { edit: false, remove: false, tick: false, reply: c.can?.reply === true },
      replies: c.replies ?? [],
    } satisfies EditingComment,
  })),
)
const playerComments = computed(() =>
  [...shownComments.value, ...clientComments.value].sort((a, b) => a.at_ms - b.at_ms),
)
/** C2: on the newer version, the version just before it, folded under its comments. */
const earlierVersion = computed(() => {
  const versions = pageAd.value?.versions ?? []
  const shown = versions.find((v) => v.id === versionId.value)
  if (showingSentBack.value || shown === undefined) return null
  const before = versions.find((v) => v.number === shown.number - 1)
  return before === undefined ? null : { id: before.id, number: before.number }
})
const ghost = ref<{ shapes: EditingDrawingShape[]; atMs: number; label: string } | null>(null)
const canReply = computed(
  () =>
    rev.value?.job.state === 'changes_requested' &&
    ad.value !== null &&
    ad.value.in_round &&
    showingSentBack.value &&
    ad.value.sent_back_version?.id === ad.value.current_version?.id,
)
/** C1: the sent-back version has a newer one, so its replies are closed. */
const repliesClosed = computed(
  () =>
    ad.value !== null &&
    ad.value.in_round &&
    ad.value.sent_back_version !== null &&
    ad.value.current_version !== null &&
    ad.value.sent_back_version.id !== ad.value.current_version.id,
)
const canUploadHere = computed(
  () => rev.value !== null && rev.value.can.upload && ad.value !== null && ad.value.in_round,
)
const lang = computed(() => {
  const c = job.value?.script.content
  return c === undefined ? 'en' : (scriptLanguages(c).find((l) => l !== 'en') ?? 'en')
})
const resubmitWhy = computed(() => {
  const r = rev.value
  if (r === null || r.can.resubmit || resubmitted.value) return null
  if (r.job.state !== 'changes_requested') return t('app.editing.revisions.notOpen')
  if (uploading.value) return t('app.editing.ads.submitUploading')
  return t('app.editing.revisions.needFixes', { fixed: r.fixed.fixed, of: r.fixed.of })
})

function toReviewVersion(v: EditingAdVersion, current: boolean): EditingReviewVersion {
  return {
    id: v.id,
    number: v.number,
    current,
    uploaded_at: v.uploaded_at,
    uploaded_by: v.uploaded_by,
    duration_ms: v.reported.duration_ms,
    width: v.reported.width,
    height: v.reported.height,
    container: v.container,
    comment_count: 0,
    thumbnail_url: v.thumbnail_url ?? null,
  }
}

/** "Ad 2 · Hook B": the ad's place in the job's list, counted from 1 (the API's `position` is the hook's place in the script, from 0), as the upload page counts. */
function adLabel(a: { id: string; code: string | null }): string {
  const n = adNumber(a.id)
  return t('app.editing.review.adLabel', { n, code: a.code ?? n })
}

function adNumber(id: string): number {
  return (rev.value?.ads.findIndex((x) => x.id === id) ?? -1) + 1
}

/** Show an ad. A reload (`quiet`) keeps the version shown and the error line, so a refusal stays readable after the refresh. */
function showAd(a: EditingRevisionAd, quiet = false): void {
  const same = adId.value === a.id
  adId.value = a.id
  const keepVersion =
    quiet &&
    same &&
    [a.sent_back_version?.id, a.current_version?.id].includes(versionId.value ?? '')
  // C3: the round opens on the CURRENT version unless the address names the other one (`?version=`). It used to open on the
  // version sent back (a default in this code), so after an upload the editor saw the old version first.
  const named = route.query.version as string | undefined
  const offered = [a.sent_back_version?.id, a.current_version?.id]
  if (!keepVersion)
    versionId.value =
      named !== undefined && offered.includes(named)
        ? named
        : (a.current_version?.id ?? a.sent_back_version?.id ?? null)
  comments.value = [...a.comments]
  void loadCurrentComments()
  if (quiet) return
  activeId.value = null
  ghost.value = null
  opError.value = null
  syncAddress()
}

/** C3: the address names the version only when it is not the current one. A comment a bell named is shown once, then let go of. */
function syncAddress(): void {
  const a = ad.value
  const query: LocationQueryRaw = { ...route.query }
  delete query.version
  delete query.comment
  if (a !== null && versionId.value !== null && versionId.value !== a.current_version?.id)
    query.version = versionId.value
  void router.replace({ query })
}

function showVersion(id: string): void {
  if (id === versionId.value) return
  versionId.value = id
  activeId.value = null
  ghost.value = null
  syncAddress()
  void loadCurrentComments()
}

/** PL-8 walk R.6.6 (F6): a play button of the upload card plays that version in the big player. */
async function playVersion(id: string): Promise<void> {
  showVersion(id)
  await nextTick()
  player.value?.play()
  playerBox.value?.scrollIntoView?.({ behavior: 'smooth', block: 'start' })
}

/** C2: the newer current version's own comments (read only when that version is shown). */
async function loadCurrentComments(): Promise<void> {
  const id = agencyId.value
  const v = versionId.value
  currentComments.value = []
  if (id === null || v === null || showingSentBack.value) return
  try {
    const got = (await editingApi.versionComments(id, v)).comments
    if (versionId.value === v) currentComments.value = got
  } catch {
    currentComments.value = []
  }
}

async function load(quiet = false): Promise<void> {
  const id = agencyId.value
  if (id === null || jobId.value === '') return
  if (!quiet) state.value = 'loading'
  try {
    const [r, p, j] = await Promise.all([
      editingApi.revisions(id, jobId.value),
      editingApi.ads(id, jobId.value),
      job.value?.id === jobId.value ? Promise.resolve(job.value) : editingApi.job(id, jobId.value),
    ])
    rev.value = r
    page.value = p
    job.value = j
    state.value = 'ready'
    const asked = route.query.comment
    const named = r.ads.find((a) => a.client_comments?.some((c) => c.id === asked))
    const keep = named ?? r.ads.find((a) => a.id === adId.value)
    const next = keep ?? r.ads.find((a) => a.in_round) ?? r.ads[0]
    if (next !== undefined) showAd(next, quiet)
    if (asked !== undefined) await showComment(named === undefined ? null : String(asked))
  } catch (e) {
    if (!quiet) state.value = editingErrorCode(e) === 'not_found' ? 'missing' : 'error'
  }
}

/** R.X.19: the client's comment a bell named is marked and brought into view; the address then lets go of it. */
async function showComment(id: string | null): Promise<void> {
  if (id !== null) {
    activeId.value = id
    ghost.value = null
    await nextTick()
    root.value
      ?.querySelector(`[data-test="editor-revision-client-item-${id}"]`)
      ?.scrollIntoView?.({ block: 'center' })
  }
  syncAddress()
}

function jump(c: EditingComment): void {
  activeId.value = c.id
  ghost.value = null
  player.value?.seek(c.at_ms)
}

/** R.6.3: a brand comment in the list: the player goes to the version it was made on, to its moment, and shows its drawing. */
async function jumpClient(c: EditingRevisionClientComment): Promise<void> {
  if (c.at_ms === null) return
  if (c.version.id !== null) showVersion(c.version.id)
  await nextTick()
  activeId.value = c.id
  ghost.value = null
  player.value?.seek(c.at_ms)
}

/** C2: an earlier version's comment: the version shown goes to that moment; its drawing shows as a ghost labelled with its version. */
function jumpEarlier(c: EditingComment, number: number): void {
  activeId.value = c.id
  ghost.value =
    c.drawing === null
      ? null
      : {
          shapes: [...c.drawing.shapes],
          atMs: c.at_ms,
          label: t('app.editing.review.earlier.ghost', { v: number }),
        }
  player.value?.seek(c.at_ms)
}

function replace(next: EditingComment): void {
  comments.value = comments.value.map((x) => (x.id === next.id ? next : x))
  currentComments.value = currentComments.value.map((x) => (x.id === next.id ? next : x))
  const a = ad.value
  if (a !== null) a.comments = [...comments.value]
}

async function tick(c: EditingComment, done: boolean): Promise<void> {
  const id = agencyId.value
  if (id === null) return
  busyId.value = c.id
  opError.value = null
  try {
    replace(await editingApi.tick(id, c.id, done))
  } catch (e) {
    opError.value = t(editingErrorKey(e))
  } finally {
    busyId.value = null
  }
}

/** A client comment changed here (its tick, or the questions under it). Nothing of it goes back to the client. */
function patchClient(commentId: string, change: Partial<EditingRevisionClientComment>): void {
  const a = ad.value
  if (a === null || a.client_comments === undefined) return
  a.client_comments = a.client_comments.map((x) => (x.id === commentId ? { ...x, ...change } : x))
}

async function tickClient(c: EditingRevisionClientComment, done: boolean): Promise<void> {
  const id = agencyId.value
  if (id === null) return
  busyId.value = c.id
  opError.value = null
  try {
    patchClient(c.id, { done: (await editingApi.tick(id, c.id, done)).done })
  } catch (e) {
    opError.value = t(editingErrorKey(e))
  } finally {
    busyId.value = null
  }
}

async function edit(c: EditingComment, body: string): Promise<void> {
  const id = agencyId.value
  if (id === null) return
  busyId.value = c.id
  opError.value = null
  try {
    replace(await editingApi.editComment(id, c.id, { body, drawing: c.drawing }))
  } catch (e) {
    opError.value = t(editingErrorKey(e))
  } finally {
    busyId.value = null
  }
}

async function remove(c: EditingComment): Promise<void> {
  const id = agencyId.value
  if (id === null) return
  busyId.value = c.id
  opError.value = null
  try {
    await editingApi.removeComment(id, c.id)
    replace({ ...c, removed: true, body: null, drawing: null })
  } catch (e) {
    opError.value = t(editingErrorKey(e))
  } finally {
    busyId.value = null
  }
}

async function resubmit(): Promise<void> {
  const id = agencyId.value
  if (id === null || rev.value === null) return
  resubmitting.value = true
  opError.value = null
  try {
    rev.value = await editingApi.resubmit(id, rev.value.job.id)
    resubmitted.value = true
    void load(true)
  } catch (e) {
    opError.value = t(editingErrorKey(e))
    void load(true)
  } finally {
    resubmitting.value = false
  }
}

watch(jobId, () => void load())
// The bell pressed while the round is already open: read it again, so the answer is there.
watch(
  () => route.query.comment,
  (id) => {
    if (id !== undefined && state.value === 'ready') void load(true)
  },
)
onMounted(() => void playerStrings.then(() => load()))
</script>

<template>
  <div ref="root" class="rv" data-test="editor-revision-page">
    <v-skeleton-loader v-if="state === 'loading'" type="heading, image, paragraph" />
    <div
      v-else-if="state === 'missing'"
      class="rv__missing"
      role="status"
      data-test="editor-revision-missing"
    >
      <p class="text-h6 mb-1">{{ t('app.editing.job.missingTitle') }}</p>
      <p class="text-body-2 text-medium-emphasis">{{ t('app.editing.job.missingBody') }}</p>
      <v-btn :to="{ name: 'editor.revisions' }" variant="outlined" class="text-none">{{
        t('app.editing.revisions.backToList')
      }}</v-btn>
    </div>
    <div
      v-else-if="state === 'error'"
      class="rv__missing"
      role="alert"
      data-test="editor-revision-error"
    >
      <p class="text-body-2">{{ t('app.editing.errors.load') }}</p>
      <v-btn variant="outlined" class="text-none" @click="load()">{{
        t('app.editing.tryAgain')
      }}</v-btn>
    </div>

    <template v-else-if="rev && page && agencyId && playerApi">
      <nav class="rv__crumbs" :aria-label="t('app.editing.job.breadcrumb')">
        <router-link :to="{ name: 'editor.revisions' }">{{
          t('app.editing.nav.revisions')
        }}</router-link>
        <v-icon icon="mdi-chevron-right" size="12" />
        <span>{{ job?.wave?.name }}</span>
        <v-icon icon="mdi-chevron-right" size="12" />
        <span aria-current="page">{{
          t('app.editing.revisions.round', { n: rev.job.round })
        }}</span>
      </nav>

      <header class="rv__head">
        <div class="rv__titles">
          <h1 class="rv__h1" data-test="editor-revision-title">
            {{
              t('app.editing.revisions.title', {
                n: rev.job.round,
                job: t('app.editing.jobs.jobName', {
                  creator: rev.job.creator.name ?? t('app.editing.creatorGone'),
                  number: rev.job.script_number,
                }),
              })
            }}
          </h1>
          <p class="rv__sub editing-text-secondary">
            <template v-if="rev.round">
              {{
                t(
                  rev.round.reason === 'script_changed'
                    ? 'app.editing.revisions.openedScript'
                    : rev.round.reason === 'client_feedback'
                      ? 'app.editing.client.fromClient'
                      : 'app.editing.revisions.openedBy',
                  {
                    v: ad?.sent_back_version?.number ?? roundVersion,
                    name: rev.round.opened_by?.name ?? t('app.editing.thread.former'),
                    day: formatDay(rev.round.opened_at.slice(0, 10), locale) ?? '',
                  },
                )
              }}
            </template>
            <span v-if="job?.due_on">
              · {{ t('app.editing.revisions.due', { day: formatDay(job.due_on, locale) }) }}</span
            >
          </p>
          <!-- R.X.1: the way to the script, the clips, the brand kit, the extra files and Questions. -->
          <v-btn
            size="small"
            variant="flat"
            class="text-none editing-btn-quiet rv__brief"
            prepend-icon="mdi-file-document-outline"
            :to="{ name: 'editor.job', params: { jobUlid: rev.job.id } }"
            data-test="editor-revision-job"
          >
            {{ t('app.editing.revisions.jobPage') }}
          </v-btn>
        </div>
        <div class="rv__resubmit">
          <v-btn
            color="primary"
            class="text-none"
            prepend-icon="mdi-send-outline"
            :disabled="!rev.can.resubmit || resubmitting || uploading"
            :loading="resubmitting"
            data-test="editor-revision-resubmit"
            @click="resubmit"
          >
            {{ t('app.editing.revisions.resubmit', { fixed: rev.fixed.fixed, of: rev.fixed.of }) }}
          </v-btn>
          <p
            v-if="resubmitWhy"
            class="rv__why editing-text-tertiary"
            data-test="editor-revision-resubmit-why"
          >
            {{ resubmitWhy }}
          </p>
        </div>
      </header>

      <p
        v-if="resubmitted"
        class="rv__alert rv__alert--ok"
        role="status"
        data-test="editor-revision-resubmitted"
      >
        <v-icon icon="mdi-check-circle-outline" size="18" class="mr-1" />{{
          t('app.editing.revisions.resubmitted')
        }}
      </p>
      <p
        v-if="opError"
        class="rv__alert rv__alert--error"
        role="alert"
        data-test="editor-revision-op-error"
      >
        {{ opError }}
      </p>

      <div class="rv__grid">
        <nav
          class="rv__ads editing-surface"
          :aria-label="t('app.editing.review.ads')"
          data-test="editor-revision-ads"
        >
          <button
            v-for="a in rev.ads"
            :key="a.id"
            type="button"
            class="rv__ad"
            :class="{ 'rv__ad--on': ad?.id === a.id }"
            :aria-current="ad?.id === a.id ? 'true' : undefined"
            :data-test="`editor-revision-ad-${a.id}`"
            :data-state="a.state"
            @click="showAd(a)"
          >
            <span class="rv__adname">{{ adLabel(a) }}</span>
            <span class="rv__admeta editing-text-tertiary">
              {{
                a.current_version
                  ? t('app.editing.deliverables.current', { v: a.current_version.number })
                  : t('app.editing.ads.noFile')
              }}
              <template v-if="a.in_round && a.fixed">
                · {{ t('app.editing.revisions.fixed') }}</template
              >
            </span>
            <AgencyStatusPill
              :tone="STATE_TONES[a.state] ?? 'neutral'"
              :label="t(`app.editing.ads.state.${a.state}`)"
            />
            <v-icon v-if="a.state === 'approved'" icon="mdi-lock-outline" size="14" />
          </button>
        </nav>

        <section v-if="ad" ref="playerBox" class="rv__player">
          <div
            class="rv__versions"
            role="group"
            :aria-label="t('app.editing.review.versions.label')"
          >
            <button
              v-for="v in switchVersions"
              :key="v.id"
              type="button"
              class="rv__version"
              :class="{ 'rv__version--on': v.id === versionId }"
              :aria-pressed="v.id === versionId"
              :data-test="`editor-revision-version-${v.number}`"
              @click="showVersion(v.id)"
            >
              {{ t('app.editing.ads.versionName', { v: v.number }) }}
              <span v-if="v.sentBack || v.current" class="rv__vtag">{{
                v.sentBack
                  ? t('app.editing.revisions.sentBack')
                  : t('app.editing.review.versions.current')
              }}</span>
            </button>
          </div>
          <p
            v-if="!showingSentBack && ad.sent_back_version"
            class="rv__alert"
            role="status"
            data-test="editor-revision-new-version-note"
          >
            {{ t('app.editing.revisions.commentsOn', { v: ad.sent_back_version.number }) }}
          </p>
          <ReviewPlayer
            ref="player"
            :api="playerApi"
            :version="playerVersion"
            :comments="playerComments"
            :draw-mode="false"
            :draft="[]"
            tool="pen"
            color="red"
            :width="2"
            :ghost="ghost"
            :mark-client="true"
            @time="(ms: number) => (nowMs = ms)"
            @paused="(p: boolean) => (paused = p)"
            @jump="jump"
          />

          <p
            v-if="ad.state === 'approved'"
            class="rv__alert rv__alert--ok"
            data-test="editor-revision-approved-locked"
          >
            <v-icon icon="mdi-lock-outline" size="16" class="mr-1" />{{
              t('app.editing.revisions.approvedLocked')
            }}
          </p>
          <AdCard
            v-else-if="canUploadHere && pageAd && page"
            :key="`card-${pageAd.id}`"
            :agency-id="agencyId"
            :ad="pageAd"
            :number="adNumber(ad.id)"
            :hook="hookText(job?.script.content ?? null, pageAd, lang)"
            :spec="page.spec"
            :max-bytes="page.limits.max_bytes"
            :can-upload="true"
            :compact="lgAndUp"
            :big-player="true"
            @play-version="playVersion"
            @busy="(on: boolean) => (uploading = on)"
            @changed="load(true)"
          />
        </section>

        <aside v-if="ad" class="rv__feedback">
          <div v-if="ad.note" class="rv__note" data-test="editor-revision-note">
            <span class="rv__notewho">{{
              t('app.editing.revisions.noteFrom', {
                name: ad.decided_by?.name ?? t('app.editing.thread.former'),
              })
            }}</span>
            <p class="rv__notebody">{{ ad.note }}</p>
          </div>
          <!-- PL-8 Session B (2e): the brand's comments sent with this round, labelled "Client" (no name: the editor never sees one). -->
          <div
            v-for="list in ad.client_comments && ad.client_comments.length > 0
              ? [ad.client_comments]
              : []"
            :key="list.length"
            class="rv__client"
            data-test="editor-revision-client"
          >
            <p class="rv__notewho">{{ t('app.editing.client.editor.title') }}</p>
            <p
              v-if="list.some((c) => c.can?.tick || c.can?.reply)"
              class="rv__hint editing-text-tertiary"
              data-test="editor-revision-client-hint"
            >
              {{ t('app.editing.client.editor.hint') }}
            </p>
            <!-- R.X.9: the tick stands beside the comment (a checkbox cannot stand inside a button). R.X.10: the question goes to the
                 agency only, said above the list and on the thread itself. -->
            <div
              v-for="{ c, time, thread } in clientRows"
              :key="c.id"
              class="rv__client-item"
              :class="{ 'rv__client-item--done': c.done }"
              :data-done="c.done ? 'yes' : 'no'"
              :data-test="`editor-revision-client-item-${c.id}`"
            >
              <div class="rv__client-line">
                <v-checkbox-btn
                  v-if="c.can?.tick"
                  class="rv__client-tick"
                  :model-value="c.done === true"
                  density="compact"
                  color="primary"
                  :disabled="busyId === c.id"
                  :aria-label="
                    time === null
                      ? t('app.editing.client.editor.tickNoTime')
                      : t('app.editing.client.editor.tick', { time })
                  "
                  :data-test="`editor-revision-client-tick-${c.id}`"
                  @update:model-value="(v: boolean | null) => tickClient(c, v === true)"
                />
                <v-icon
                  v-else-if="c.done"
                  icon="mdi-check"
                  size="16"
                  :data-test="`editor-revision-client-done-${c.id}`"
                />
                <button
                  type="button"
                  class="rv__client-row"
                  :class="{ 'rv__client-row--on': activeId === c.id }"
                  :data-test="`editor-revision-client-${c.id}`"
                  @click="jumpClient(c)"
                >
                  <span class="rv__client-badge">{{
                    t('app.editing.client.feedback.client')
                  }}</span>
                  <span v-if="time !== null" class="rv__client-time">{{ time }}</span>
                  <span
                    v-if="c.drawing !== null"
                    class="rv__client-time"
                    :data-test="`editor-revision-client-drawing-${c.id}`"
                    ><v-icon icon="mdi-draw" size="13" />
                    {{
                      t('app.editing.review.earlier.ghost', { v: c.version.number ?? '—' })
                    }}</span
                  >
                  <span class="rv__client-body">{{ c.body }}</span>
                </button>
              </div>
              <ReplyThread
                :api="playerApi"
                :comment="thread"
                :start-label="t('app.editing.client.editor.ask')"
                :field-label="t('app.editing.client.editor.askLabel')"
                @update="(x: EditingComment) => patchClient(c.id, { replies: x.replies ?? [] })"
                @error="(key: string) => (opError = t(key))"
              />
            </div>
          </div>
          <!-- C1: the editor answers under each comment (Reply); no separate comment of their own here. -->
          <p
            v-if="canReply"
            class="rv__hint editing-text-tertiary"
            data-test="editor-revision-reply-closed"
          >
            {{ t('app.editing.revisions.replyClosed') }}
          </p>
          <p
            v-else-if="repliesClosed"
            class="rv__hint editing-text-tertiary"
            data-test="editor-revision-replies-closed"
          >
            {{ t('app.editing.review.replies.closed') }}
          </p>
          <CommentList
            v-if="shownComments.length > 0"
            v-model:filter="filter"
            :comments="shownComments"
            :title="listTitle"
            :active-id="activeId"
            :busy-id="busyId"
            :api="playerApi"
            @jump="jump"
            @tick="tick"
            @edit="edit"
            @remove="remove"
            @update="replace"
            @error="(key: string) => (opError = t(key))"
          />
          <EarlierComments
            :api="playerApi"
            :version="earlierVersion"
            :active-id="activeId"
            @jump="jumpEarlier"
          />
        </aside>
      </div>
    </template>
  </div>
</template>

<style scoped>
.rv {
  padding: 24px 32px 48px;
  display: flex;
  flex-direction: column;
  gap: 16px;
}
.rv__missing {
  display: flex;
  flex-direction: column;
  gap: 8px;
  align-items: flex-start;
}
.rv__crumbs {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 12px;
  color: rgb(var(--v-theme-text-tertiary));
}
.rv__crumbs a {
  color: inherit;
}
.rv__head {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 16px;
  flex-wrap: wrap;
}
.rv__h1 {
  font-size: 22px;
  font-weight: 600;
  margin: 0;
}
.rv__sub {
  font-size: 13px;
  margin: 4px 0 0;
}
.rv__brief {
  margin-top: 10px;
}
.rv__resubmit {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: 4px;
  max-width: 340px;
}
.rv__why {
  font-size: 12px;
  margin: 0;
  text-align: right;
}
.rv__alert {
  margin: 0;
  padding: 10px 12px;
  border-radius: 8px;
  font-size: 13px;
  background: rgba(var(--v-theme-warning), 0.12);
}
.rv__alert--ok {
  background: rgba(var(--v-theme-success), 0.12);
}
.rv__alert--error {
  background: rgba(var(--v-theme-error), 0.12);
  color: rgb(var(--v-theme-error));
}
/* PL-7.3 walk C7: at 1280 px and up the player is the main element: a narrower ad list and comment column. */
.rv__grid {
  display: grid;
  grid-template-columns: 220px minmax(0, 1fr) 340px;
  gap: 20px;
  align-items: start;
}
@media (min-width: 1280px) {
  .rv__resubmit {
    max-width: none;
  }
  .rv__why {
    white-space: nowrap;
  }
}
/* Walk C7, measured at 1280: three columns left the player 272 px. From 1280 to 1599 the comments go under the player. */
@media (min-width: 1280px) and (max-width: 1599px) {
  .rv__grid {
    grid-template-columns: 200px minmax(0, 1fr);
  }
  .rv__feedback {
    grid-column: 2;
  }
}
.rv__ads {
  display: flex;
  flex-direction: column;
  gap: 6px;
  padding: 10px;
}
.rv__ad {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 8px;
  text-align: left;
  padding: 10px 12px;
  border-radius: 8px;
  border: 1px solid transparent;
  background: none;
  cursor: pointer;
}
.rv__ad--on {
  border-color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.06);
}
.rv__adname {
  font-size: 13px;
  font-weight: 500;
  width: 100%;
}
.rv__admeta {
  font-size: 12px;
}
.rv__player {
  display: flex;
  flex-direction: column;
  gap: 10px;
  min-width: 0;
}
.rv__versions {
  display: inline-flex;
  gap: 6px;
  flex-wrap: wrap;
}
.rv__version {
  display: inline-flex;
  gap: 6px;
  align-items: center;
  font-size: 12px;
  font-weight: 500;
  padding: 4px 10px;
  border-radius: 999px;
  border: 1px solid rgb(var(--v-theme-border-color));
  background: rgb(var(--v-theme-surface));
  cursor: pointer;
}
.rv__version--on {
  background: rgb(var(--v-theme-primary));
  border-color: rgb(var(--v-theme-primary));
  color: rgb(var(--v-theme-on-primary));
}
.rv__vtag {
  font-weight: 400;
  opacity: 0.8;
}
.rv__feedback {
  display: flex;
  flex-direction: column;
  gap: 12px;
  min-width: 0;
}
.rv__note {
  padding: 12px 14px;
  border-radius: 10px;
  background: rgba(var(--v-theme-warning), 0.12);
  border: 1px solid rgba(var(--v-theme-warning), 0.4);
}
.rv__client {
  display: grid;
  gap: 6px;
  padding: 12px 14px;
  border-radius: 10px;
  border: 1px solid rgba(var(--v-theme-info), 0.4);
  background: rgba(var(--v-theme-info), 0.08);
}
.rv__client-item {
  display: grid;
  gap: 6px;
}
.rv__client-item + .rv__client-item {
  padding-top: 8px;
  border-top: 1px solid rgba(var(--v-theme-info), 0.25);
}
.rv__client-item--done .rv__client-body {
  text-decoration: line-through;
  color: rgb(var(--v-theme-text-tertiary));
}
.rv__client-line {
  display: flex;
  align-items: flex-start;
  gap: 6px;
}
.rv__client-tick {
  flex: none;
  margin-top: -4px;
}
.rv__client-row {
  flex: 1 1 auto;
  min-width: 0;
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  align-items: baseline;
  text-align: left;
  border: 0;
  background: none;
  padding: 0;
  color: inherit;
  cursor: pointer;
}
.rv__client-row--on {
  outline: 2px solid rgba(var(--v-theme-primary), 0.5);
  outline-offset: 4px;
  border-radius: 4px;
}
.rv__client-badge {
  font-size: 11px;
  font-weight: 600;
  padding: 0 6px;
  border-radius: 4px;
  background: rgba(var(--v-theme-info), 0.2);
}
.rv__client-time {
  font-size: 12px;
  font-variant-numeric: tabular-nums;
  opacity: 0.8;
}
.rv__client-body {
  flex: 1 1 100%;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.rv__notewho {
  font-size: 12px;
  font-weight: 600;
}
.rv__notebody {
  margin: 4px 0 0;
  font-size: 13px;
  white-space: pre-wrap;
}
.rv__hint {
  font-size: 12px;
  margin: 0;
}
@media (max-width: 1279px) {
  .rv__grid {
    grid-template-columns: 260px minmax(0, 1fr);
  }
  .rv__feedback {
    grid-column: 1 / -1;
  }
}
@media (max-width: 767px) {
  .rv {
    padding: 16px;
  }
  .rv__grid {
    grid-template-columns: minmax(0, 1fr);
  }
  .rv__resubmit {
    align-items: flex-start;
  }
  .rv__why {
    text-align: left;
  }
}
</style>
