<script setup lang="ts">
/**
 * PL-7.3 Stage 2 — the agency's review of one editing job. There is no frame for the agency's side: it is built from frame 06 (the
 * ads of the job side by side, the player, the comments) and frame 15/15b/15c (the player, the decision, the Comments / Script /
 * Details tabs), in the agency's existing style. The client's parts of frame 15 (who else is reviewing, the review link, "Submit
 * batch feedback") are PL-8; the "Catalyst Agent" items are PL-9.
 *
 * One job at a time: its ads in a strip (Ad 1 · Hook A, each with its state), the player of the version shown, the version switch
 * (V1, V2…: each version keeps its own comments; an older one says plainly it is not current and takes no new comment or decision),
 * the decision, and the tabs. Admin, manager and staff all review (the server's `can` says so). Drawing is offered on a computer only;
 * at phone width the player, the comments and the decision work, and one line says why the drawing tools are not there.
 *
 * With `features.editing` off the page leaves for the wave before any `editing/*` request.
 */
import { computed, nextTick, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter, type LocationQueryRaw } from 'vue-router'
import { useDisplay } from 'vuetify'
import type {
  EditingAdsPage,
  EditingComment,
  EditingDrawingColor,
  EditingDrawingShape,
  EditingDrawingType,
  EditingJob,
  EditingReview,
  EditingReviewAd,
} from '@catalyst/api-client'

import { useAgencyStore } from '@/core/stores/useAgencyStore'
import AgencyPageHeader from '@/modules/agency/components/AgencyPageHeader.vue'
import AgencyStatusPill from '@/modules/agency/components/AgencyStatusPill.vue'
import type { AgencyStatusTone } from '@/modules/agency/status/agencyStatusTones'
import { useAuthStore } from '@/modules/auth/stores/useAuthStore'
import { editingApi } from '@/modules/editing/api/editing.api'
import { editingErrorKey } from '@/modules/editing/editingErrors'
import { AD_STATE_TONES, hookText } from '@/modules/editing/adView'
import { scriptLanguages } from '@/modules/editing/jobView'
import {
  CommentComposer,
  CommentList,
  DrawingTools,
  EarlierComments,
  ReviewPlayer,
  canAdd,
  liveCount,
  type CommentFilter,
} from '@catalyst/client-view/player'
import { agencyReviewPlayerApi } from '@/modules/editing/review/agencyReviewPlayerApi'
import DecisionPanel from '@/modules/editing/review/DecisionPanel.vue'
import ReviewDetailsTab from '@/modules/editing/review/ReviewDetailsTab.vue'
import ReviewScriptTab from '@/modules/editing/review/ReviewScriptTab.vue'
import { useReviewPlayerStrings } from '@/modules/editing/review/useReviewPlayerStrings'
import '@/modules/editing/editing.css'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const agencyStore = useAgencyStore()
const authStore = useAuthStore()
const display = useDisplay()

const brandUlid = route.params.ulid as string
const waveUlid = route.params.waveUlid as string
const jobUlid = route.params.jobUlid as string

const editingOn = computed(() => authStore.user?.attributes.features?.editing === true)
const agencyId = computed(() => agencyStore.currentAgencyId ?? '')
/** The player's calls, the same `editingApi` calls as before the move (PL-8 Session A). */
const playerApi = computed(() => agencyReviewPlayerApi(agencyId.value))
const playerStrings = useReviewPlayerStrings()
/** Drawing on a computer only (plan Q17). */
const desktop = computed(() => display.mdAndUp.value)

const review = ref<EditingReview | null>(null)
const job = ref<EditingJob | null>(null)
const adsPage = ref<EditingAdsPage | null>(null)
const state = ref<'loading' | 'ready' | 'error'>('loading')

const adId = ref<string | null>(null)
const versionId = ref<string | null>(null)
const comments = ref<EditingComment[]>([])
const commentsState = ref<'ready' | 'loading' | 'error'>('ready')
const tab = ref<'comments' | 'script' | 'details'>('comments')
const filter = ref<CommentFilter>('all')
const activeId = ref<string | null>(null)
const busyId = ref<string | null>(null)
const opError = ref<string | null>(null)

const nowMs = ref(0)
const paused = ref(true)
const drawMode = ref(false)
const draft = ref<EditingDrawingShape[]>([])
const tool = ref<EditingDrawingType>('pen')
const color = ref<EditingDrawingColor>('red')
const width = ref(2)

const player = ref<InstanceType<typeof ReviewPlayer> | null>(null)

const ad = computed<EditingReviewAd | null>(
  () => review.value?.ads.find((a) => a.id === adId.value) ?? review.value?.ads[0] ?? null,
)
const version = computed(() => ad.value?.versions.find((v) => v.id === versionId.value) ?? null)
const currentVersion = computed(
  () => ad.value?.versions.find((v) => v.id === ad.value?.current_version) ?? null,
)
const onCurrent = computed(() => version.value !== null && version.value.current)
/** C2: the version just before the current one, shown folded under the current version's comments. */
const earlierVersion = computed(() => {
  const cur = currentVersion.value
  if (!onCurrent.value || cur === null) return null
  return ad.value?.versions.find((v) => v.number === cur.number - 1) ?? null
})
/** C2: the earlier version's drawing shown as a ghost on the current version. */
const ghost = ref<{ shapes: EditingDrawingShape[]; atMs: number; label: string } | null>(null)
const canComment = computed(() => ad.value !== null && ad.value.can.comment && onCurrent.value)
const file = computed(
  () =>
    adsPage.value?.ads
      .find((a) => a.id === ad.value?.id)
      ?.versions.find((v) => v.id === versionId.value) ?? null,
)
const localLang = computed(() => {
  const c = job.value?.script.content
  return c === undefined ? 'en' : (scriptLanguages(c)[0] ?? 'en')
})
const hook = computed(() =>
  ad.value === null ? null : hookText(job.value?.script.content ?? null, ad.value, localLang.value),
)
const STATE_TONES: Record<string, AgencyStatusTone> = AD_STATE_TONES

/** "Ad 2 · Hook B": the ad's place in the job's list, counted from 1 (the API's `position` is the hook's place in the script, from 0), as the upload page counts. */
function adLabel(a: EditingReviewAd): string {
  const n = (review.value?.ads.findIndex((x) => x.id === a.id) ?? -1) + 1
  return t('app.editing.review.adLabel', { n, code: a.code ?? n })
}

/**
 * C3: the address names the version shown (`?version=`) only when it is not the current one; without it the review opens on the
 * current version (the server's default).
 */
function syncAddress(): void {
  const a = ad.value
  const query: LocationQueryRaw = { ...route.query, ad: a?.id }
  delete query.version
  if (a !== null && versionId.value !== null && versionId.value !== a.current_version)
    query.version = versionId.value
  void router.replace({ query })
}

function showAd(a: EditingReviewAd): void {
  adId.value = a.id
  versionId.value = a.shown_version ?? a.current_version
  comments.value = [...a.comments]
  resetDrawing()
  activeId.value = null
  ghost.value = null
  opError.value = null
  syncAddress()
}

async function showVersion(id: string): Promise<void> {
  const a = ad.value
  if (a === null || id === versionId.value) return
  versionId.value = id
  resetDrawing()
  activeId.value = null
  ghost.value = null
  syncAddress()
  if (id === a.shown_version) {
    comments.value = [...a.comments]
    return
  }
  commentsState.value = 'loading'
  try {
    comments.value = (await editingApi.versionComments(agencyId.value, id)).comments
    commentsState.value = 'ready'
  } catch {
    comments.value = []
    commentsState.value = 'error'
  }
}

/** PL-8 walk R.6.6 (F6): the Versions list plays in the big player. */
async function playVersion(id: string): Promise<void> {
  void showVersion(id)
  await nextTick()
  player.value?.play()
}

function resetDrawing(): void {
  drawMode.value = false
  draft.value = []
}

async function load(keepAd = true): Promise<void> {
  if (agencyId.value === '') return
  // C3: only the first load reads `?version=` from the address; a reload after a decision shows the current version.
  const named = adId.value === null ? (route.query.version as string | undefined) : undefined
  try {
    review.value =
      named === undefined
        ? await editingApi.review(agencyId.value, jobUlid)
        : await editingApi.review(agencyId.value, jobUlid, named)
    state.value = 'ready'
  } catch {
    if (named === undefined) {
      state.value = 'error'
      return
    }
    // A version the address names that is not this job's: open on the current version instead.
    try {
      review.value = await editingApi.review(agencyId.value, jobUlid)
      state.value = 'ready'
    } catch {
      state.value = 'error'
      return
    }
  }
  const byVersion =
    named === undefined
      ? undefined
      : review.value.ads.find((a) => a.versions.some((v) => v.id === named))
  const wanted = keepAd ? (adId.value ?? (route.query.ad as string | undefined)) : undefined
  const next = byVersion ?? review.value.ads.find((a) => a.id === wanted) ?? review.value.ads[0]
  if (next !== undefined) showAd(next)
}

async function loadSide(): Promise<void> {
  const [j, a] = await Promise.allSettled([
    editingApi.job(agencyId.value, jobUlid),
    editingApi.ads(agencyId.value, jobUlid),
  ])
  job.value = j.status === 'fulfilled' ? j.value : null
  adsPage.value = a.status === 'fulfilled' ? a.value : null
}

function onDecided(next: EditingReview): void {
  review.value = next
  const a = next.ads.find((x) => x.id === adId.value)
  if (a !== undefined) showAd(a)
}

function addShape(shape: EditingDrawingShape): void {
  if (canAdd(draft.value, shape)) draft.value = [...draft.value, shape]
}

function bumpCount(delta: number): void {
  const v = version.value
  if (v !== null) v.comment_count = Math.max(0, v.comment_count + delta)
}

function onSent(c: EditingComment): void {
  if (!comments.value.some((x) => x.id === c.id)) {
    comments.value = [...comments.value, c]
    bumpCount(1)
  }
  syncAd()
  activeId.value = c.id
  filter.value = filter.value === 'done' ? 'all' : filter.value
}

/** Keep the ad's own copy in step, so switching ads and back shows the same list. */
function syncAd(): void {
  const a = ad.value
  if (a !== null && a.shown_version === versionId.value) a.comments = [...comments.value]
}

function jump(c: EditingComment): void {
  activeId.value = c.id
  ghost.value = null
  drawMode.value = false
  player.value?.seek(c.at_ms)
}

/** C2: an earlier version's comment: the CURRENT version goes to that moment, its drawing shown as a ghost labelled with its version. */
function jumpEarlier(c: EditingComment, number: number): void {
  activeId.value = c.id
  drawMode.value = false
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

/** C1: a reply was added, edited or removed under a comment (the thread made the call). */
function replaceComment(next: EditingComment): void {
  opError.value = null
  comments.value = comments.value.map((x) => (x.id === next.id ? next : x))
  syncAd()
}

async function edit(c: EditingComment, body: string): Promise<void> {
  busyId.value = c.id
  opError.value = null
  try {
    const next = await editingApi.editComment(agencyId.value, c.id, { body, drawing: c.drawing })
    comments.value = comments.value.map((x) => (x.id === c.id ? next : x))
    syncAd()
  } catch (e) {
    opError.value = t(editingErrorKey(e))
  } finally {
    busyId.value = null
  }
}

async function remove(c: EditingComment): Promise<void> {
  busyId.value = c.id
  opError.value = null
  try {
    await editingApi.removeComment(agencyId.value, c.id)
    comments.value = comments.value.map((x) =>
      x.id === c.id ? { ...x, removed: true, body: null, drawing: null } : x,
    )
    bumpCount(-1)
    syncAd()
  } catch (e) {
    opError.value = t(editingErrorKey(e))
  } finally {
    busyId.value = null
  }
}

async function tick(c: EditingComment, done: boolean): Promise<void> {
  busyId.value = c.id
  opError.value = null
  try {
    const next = await editingApi.tick(agencyId.value, c.id, done)
    comments.value = comments.value.map((x) => (x.id === c.id ? next : x))
    syncAd()
  } catch (e) {
    opError.value = t(editingErrorKey(e))
  } finally {
    busyId.value = null
  }
}

onMounted(async () => {
  if (!editingOn.value) {
    await router.replace({ name: 'waves.detail', params: { ulid: brandUlid, waveUlid } })
    return
  }
  await playerStrings
  await Promise.all([load(), loadSide()])
})
</script>

<template>
  <div v-if="editingOn" class="agency-page agency-page--snug review-page" data-test="review-page">
    <AgencyPageHeader
      :title="t('app.editing.review.title')"
      :subtitle="
        review !== null
          ? t('app.editing.jobs.jobName', {
              creator: review.job.creator.name ?? t('app.editing.creatorGone'),
              number: review.job.script_number,
            })
          : undefined
      "
      title-test="review-heading"
    >
      <template #leading>
        <v-btn
          icon="mdi-arrow-left"
          variant="text"
          :to="{ name: 'waves.editing', params: { ulid: brandUlid, waveUlid } }"
          class="agency-icon-square"
          :aria-label="t('app.editing.review.back')"
          data-test="review-back"
        />
      </template>
      <template #actions>
        <span v-if="review !== null" class="review-page__count" data-test="review-approved-count">
          {{
            t('app.editing.review.approvedOf', {
              approved: review.counts.approved,
              total: review.counts.total,
            })
          }}
        </span>
      </template>
    </AgencyPageHeader>

    <v-skeleton-loader v-if="state === 'loading'" type="image, list-item@3" class="mt-6" />
    <div
      v-else-if="state === 'error'"
      class="mt-6 text-body-2"
      role="alert"
      data-test="review-error"
    >
      {{ t('app.editing.errors.load') }}
      <v-btn variant="text" size="small" class="text-none" @click="load()">
        {{ t('app.editing.tryAgain') }}
      </v-btn>
    </div>

    <template v-else-if="review !== null">
      <p v-if="review.ready_for_client" class="review-page__ready" data-test="review-ready">
        <v-icon icon="mdi-check-circle-outline" size="16" />
        {{ t('app.editing.review.allApproved') }}
        <!-- R.X.3: a small button in the app's style, not a link in the browser's blue. -->
        <v-btn
          v-for="b in review.client_batch ? [review.client_batch] : []"
          :key="b.id"
          size="small"
          variant="flat"
          class="text-none editing-btn-quiet review-page__batch"
          :to="{
            name: 'waves.client-batch',
            params: { ulid: brandUlid, waveUlid, batchUlid: b.id },
          }"
          data-test="review-client-batch"
          >{{ t('app.editing.client.openBatch', { batch: b.name }) }}</v-btn
        >
      </p>

      <nav
        class="review-page__ads mt-4"
        :aria-label="t('app.editing.review.ads')"
        data-test="review-ads"
      >
        <button
          v-for="a in review.ads"
          :key="a.id"
          type="button"
          class="review-page__ad"
          :class="{ 'review-page__ad--on': ad?.id === a.id }"
          :aria-current="ad?.id === a.id ? 'true' : undefined"
          :data-test="`review-ad-${a.id}`"
          :data-state="a.state"
          @click="showAd(a)"
        >
          <span class="review-page__ad-name">{{ adLabel(a) }}</span>
          <AgencyStatusPill
            :tone="STATE_TONES[a.state]"
            :label="t(`app.editing.ads.state.${a.state}`)"
          />
          <v-icon v-if="a.state === 'approved'" icon="mdi-lock-outline" size="14" />
        </button>
      </nav>

      <p v-if="review.ads.length === 0" class="mt-4 text-body-2" data-test="review-no-ads">
        {{ t('app.editing.review.noAds') }}
      </p>

      <div v-else-if="ad !== null" class="review-page__body mt-4">
        <div class="review-page__main">
          <div
            class="review-page__versions"
            role="group"
            :aria-label="t('app.editing.review.versions.label')"
            data-test="review-versions"
          >
            <button
              v-for="v in [...ad.versions].reverse()"
              :key="v.id"
              type="button"
              class="review-page__version"
              :class="{ 'review-page__version--on': v.id === versionId }"
              :aria-pressed="v.id === versionId"
              :data-test="`review-version-${v.number}`"
              @click="showVersion(v.id)"
            >
              {{ t('app.editing.ads.versionName', { v: v.number }) }}
              <span
                v-if="v.current"
                class="review-page__dot"
                :title="t('app.editing.review.versions.current')"
              />
            </button>
          </div>
          <p
            v-if="version !== null && !version.current"
            class="review-page__old"
            role="status"
            data-test="review-old-version"
          >
            {{
              t('app.editing.review.versions.notCurrent', {
                v: version.number,
                current: currentVersion?.number ?? '?',
              })
            }}
            <button
              v-if="currentVersion !== null"
              type="button"
              class="review-page__link"
              data-test="review-to-current"
              @click="showVersion(currentVersion.id)"
            >
              {{ t('app.editing.review.versions.toCurrent', { v: currentVersion.number }) }}
            </button>
          </p>
          <p v-if="ad.versions.length === 0" class="text-body-2" data-test="review-no-version">
            {{ t('app.editing.review.player.noVersion') }}
          </p>

          <ReviewPlayer
            v-else
            ref="player"
            :api="playerApi"
            :version="version"
            :comments="comments"
            :draw-mode="drawMode && desktop"
            :draft="draft"
            :tool="tool"
            :color="color"
            :width="width"
            :ghost="ghost"
            @time="(ms: number) => (nowMs = ms)"
            @paused="(p: boolean) => (paused = p)"
            @add-shape="addShape"
            @jump="jump"
          >
            <template #below>
              <DrawingTools
                v-if="drawMode && desktop"
                v-model:tool="tool"
                v-model:color="color"
                v-model:width="width"
                :count="draft.length"
                :full="!canAdd(draft)"
                @undo="draft = draft.slice(0, -1)"
                @clear="draft = []"
              />
            </template>
          </ReviewPlayer>
          <p v-if="!desktop && canComment" class="review-page__phone" data-test="review-draw-phone">
            {{ t('app.editing.review.draw.phone') }}
          </p>
        </div>

        <aside class="review-page__side">
          <section class="agency-card">
            <DecisionPanel
              :agency-id="agencyId"
              :ad="ad"
              :version="version"
              :comment-count="liveCount(comments)"
              @decided="onDecided"
              @reload="load()"
            />
          </section>

          <section class="agency-card">
            <v-tabs v-model="tab" density="compact" color="primary" data-test="review-tabs">
              <v-tab value="comments" class="text-none" data-test="review-tab-comments">
                {{ t('app.editing.review.tabs.comments', { n: liveCount(comments) }) }}
              </v-tab>
              <v-tab value="script" class="text-none" data-test="review-tab-script">
                {{ t('app.editing.review.tabs.script') }}
              </v-tab>
              <v-tab value="details" class="text-none" data-test="review-tab-details">
                {{ t('app.editing.review.tabs.details') }}
              </v-tab>
            </v-tabs>
            <div class="mt-4">
              <template v-if="tab === 'comments'">
                <CommentComposer
                  v-if="canComment && version !== null"
                  v-model:draw-mode="drawMode"
                  :api="playerApi"
                  :version-id="version.id"
                  :at-ms="nowMs"
                  :paused="paused"
                  :shapes="draft"
                  :can-draw="desktop"
                  class="mb-4"
                  @sent="onSent"
                />
                <p
                  v-if="opError"
                  class="review-page__error"
                  role="alert"
                  data-test="review-op-error"
                >
                  {{ opError }}
                </p>
                <v-skeleton-loader v-if="commentsState === 'loading'" type="list-item@3" />
                <p v-else-if="commentsState === 'error'" class="text-body-2" role="alert">
                  {{ t('app.editing.errors.load') }}
                </p>
                <CommentList
                  v-else
                  v-model:filter="filter"
                  :comments="comments"
                  :active-id="activeId"
                  :busy-id="busyId"
                  :api="playerApi"
                  @jump="jump"
                  @edit="edit"
                  @remove="remove"
                  @tick="tick"
                  @update="replaceComment"
                  @error="(key: string) => (opError = t(key))"
                />
                <EarlierComments
                  :api="playerApi"
                  :version="earlierVersion"
                  :active-id="activeId"
                  @jump="jumpEarlier"
                />
              </template>
              <ReviewScriptTab
                v-else-if="tab === 'script'"
                :content="job?.script.content ?? null"
                :ad="ad"
              />
              <ReviewDetailsTab
                v-else
                :ad="ad"
                :version="version"
                :file="file"
                :spec="adsPage?.spec ?? job?.spec ?? null"
                :creator="review.job.creator.name"
                :market="job?.creator.market?.name ?? null"
                :hook="hook"
                @show="showVersion"
                @play="playVersion"
              />
            </div>
          </section>
        </aside>
      </div>
    </template>
  </div>
</template>

<style scoped>
.review-page__count {
  font-size: 13px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.review-page__ready {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 16px 0 0;
  padding: 10px 12px;
  border-radius: 8px;
  font-size: 13px;
  background: rgba(var(--v-theme-success), 0.12);
}
.review-page__batch.v-btn {
  height: 28px;
  margin-inline-start: 6px;
}
.review-page__ads {
  display: flex;
  gap: 8px;
  overflow-x: auto;
  padding-bottom: 2px;
}
.review-page__ad {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  flex: none;
  padding: 8px 12px;
  border-radius: 10px;
  border: 1px solid rgb(var(--v-theme-border-color));
  background: rgb(var(--v-theme-surface));
  cursor: pointer;
  font-size: 13px;
}
.review-page__ad--on {
  border-color: rgb(var(--v-theme-primary));
  box-shadow: 0 0 0 1px rgb(var(--v-theme-primary));
}
.review-page__ad-name {
  font-weight: 500;
  white-space: nowrap;
}
.review-page__body {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 440px;
  gap: 20px;
  align-items: start;
}
.review-page__main {
  display: flex;
  flex-direction: column;
  gap: 10px;
  min-width: 0;
}
.review-page__side {
  display: flex;
  flex-direction: column;
  gap: 16px;
  min-width: 0;
}
.review-page__versions {
  display: inline-flex;
  gap: 6px;
  flex-wrap: wrap;
}
.review-page__version {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 12px;
  font-weight: 500;
  padding: 4px 10px;
  border-radius: 999px;
  border: 1px solid rgb(var(--v-theme-border-color));
  background: rgb(var(--v-theme-surface));
  cursor: pointer;
}
.review-page__version--on {
  background: rgb(var(--v-theme-primary));
  border-color: rgb(var(--v-theme-primary));
  color: rgb(var(--v-theme-on-primary));
}
.review-page__dot {
  width: 6px;
  height: 6px;
  border-radius: 3px;
  background: rgb(var(--v-theme-success));
}
.review-page__old {
  margin: 0;
  padding: 10px 12px;
  border-radius: 8px;
  font-size: 13px;
  background: rgba(var(--v-theme-warning), 0.12);
}
.review-page__link {
  background: none;
  border: 0;
  padding: 0;
  margin-left: 6px;
  color: rgb(var(--v-theme-primary));
  cursor: pointer;
  font-size: 13px;
}
.review-page__phone {
  font-size: 12px;
  color: rgb(var(--v-theme-text-tertiary));
  margin: 0;
}
.review-page__error {
  font-size: 12px;
  color: rgb(var(--v-theme-error));
}
@media (max-width: 959px) {
  .review-page__body {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
