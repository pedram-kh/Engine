<script setup lang="ts">
/**
 * PL-8 walk ruling R.6.2 (F2) — one ad of a client batch, agency side (no frame: built from the agency's own review page and frame 15).
 * The big player shows the SENT version, the one the brand judged, with TWO conversations beside it, never mixed:
 *
 *  - "Client": the brand's comments with each person's name, at their moments, and "Reply to the brand". Under a comment the editor
 *    asked something about, a frame marked internal holds their question and "Answer the editor" (R.X.10, R.X.19): another route,
 *    another look, and a line that says who reads it before anything is typed;
 *  - "Internal (the client never sees this)": the agency's own comments for the editor, with moments and drawings. They can be written
 *    while the brand's changes wait to be sent (`internal_open`, the server's word), although the ad is approved and locked; they go to
 *    the editor with the round when "Send to editor" is pressed.
 *
 * Both conversations' markers stand on the timeline (the client's in their own colour) and their drawings on the picture. The composer
 * stands inside the Internal card only, so nothing typed there can reach the client. `?ask=<reply>` (the bell of an editor's question)
 * brings that question into view and marks it. With `features.client_ad_review` off the page leaves for the wave before any request.
 */
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useDisplay } from 'vuetify'
import type {
  EditingComment,
  EditingDrawingColor,
  EditingDrawingShape,
  EditingDrawingType,
  EditingReviewVersion,
} from '@catalyst/api-client'
import {
  canAdd,
  CommentComposer,
  CommentList,
  DrawingTools,
  liveCount,
  ReplyThread,
  ReviewPlayer,
} from '@catalyst/client-view/player'

import { useAgencyStore } from '@/core/stores/useAgencyStore'
import AgencyPageHeader from '@/modules/agency/components/AgencyPageHeader.vue'
import AgencyStatusPill from '@/modules/agency/components/AgencyStatusPill.vue'
import { useAuthStore } from '@/modules/auth/stores/useAuthStore'
import {
  clientReviewApi,
  type ClientAdVersion,
  type ClientBatch,
  type ClientDecision,
  type ClientFeedback,
} from '@/modules/editing/api/clientReview.api'
import { editingApi } from '@/modules/editing/api/editing.api'
import { decisionTone } from '@/modules/editing/clientBatchView'
import { editingErrorKey } from '@/modules/editing/editingErrors'
import { agencyReviewPlayerApi } from '@/modules/editing/review/agencyReviewPlayerApi'
import {
  clientConversationApi,
  toClientComment,
  toEditorThread,
} from '@/modules/editing/review/clientConversation'
import { useReviewPlayerStrings } from '@/modules/editing/review/useReviewPlayerStrings'
import '@/modules/editing/editing.css'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const display = useDisplay()
const agencyStore = useAgencyStore()
const authStore = useAuthStore()
const strings = useReviewPlayerStrings()

// Read from the address every time: a bell may open another batch's ad while this page stays mounted.
const brandUlid = computed(() => String(route.params.ulid ?? ''))
const waveUlid = computed(() => String(route.params.waveUlid ?? ''))
const batchUlid = computed(() => String(route.params.batchUlid ?? ''))
const itemUlid = computed(() => String(route.params.itemUlid ?? ''))

const on = computed(() => authStore.user?.attributes.features?.client_ad_review === true)
const agencyId = computed(() => agencyStore.currentAgencyId ?? '')
const playerApi = computed(() => agencyReviewPlayerApi(agencyId.value))
const clientApi = computed(() =>
  clientConversationApi(agencyId.value, t('app.editing.client.formerClient')),
)
/** Drawing on a computer only, as on the review page. */
const desktop = computed(() => display.mdAndUp.value)

const batch = ref<ClientBatch | null>(null)
const feedback = ref<ClientFeedback | null>(null)
const state = ref<'loading' | 'ready' | 'error'>('loading')
const clientComments = ref<EditingComment[]>([])
const internalComments = ref<EditingComment[]>([])
/** R.X.10, R.X.19: the side talk with the editor, by the client comment it stands under. Marked "Internal"; the client never receives it. */
const asides = ref<Record<string, EditingComment>>({})
/** Who reads an answer to the editor, for the line above the box. */
const editorName = ref<string | null>(null)
/** The question a bell opened this page for. */
const focusId = ref<string | null>(null)
const root = ref<HTMLElement | null>(null)
const commentsState = ref<'loading' | 'ready' | 'error'>('loading')
const opError = ref<string | null>(null)
const busyId = ref<string | null>(null)
const activeId = ref<string | null>(null)

const player = ref<InstanceType<typeof ReviewPlayer> | null>(null)
const nowMs = ref(0)
const paused = ref(true)
const drawMode = ref(false)
const draft = ref<EditingDrawingShape[]>([])
const tool = ref<EditingDrawingType>('pen')
const color = ref<EditingDrawingColor>('red')
const width = ref(2)

interface Shown {
  id: string
  label: string
  creator: string | null
  job: string | null
  ad: string | null
  version: ClientAdVersion | null
  decision: ClientDecision | null
  note: string | null
  noteBy: string | null
  internalOpen: boolean
}

/** The item shown: a live one of the batch, or one of an earlier sending (its feedback names the cut that was judged). */
const shown = computed<Shown | null>(() => {
  const live = batch.value?.items.find((i) => i.id === itemUlid.value)
  const judged = feedback.value?.submissions
    .flatMap((s) => s.items)
    .find((i) => i.item === itemUlid.value)
  const base = live ?? judged
  if (base === undefined) return null
  return {
    id: itemUlid.value,
    label: base.label,
    creator: base.creator.name,
    job: base.job,
    ad: base.ad,
    version: base.sent_version,
    decision: live?.client_decision ?? judged?.decision ?? null,
    note: judged?.note ?? null,
    noteBy: judged?.by?.name ?? null,
    internalOpen: live?.internal_open === true,
  }
})
/** The creator's other ads in the batch, Hook A, B, C. */
const siblings = computed(() =>
  (batch.value?.items ?? []).filter((i) => i.job !== null && i.job === shown.value?.job),
)
const version = computed<EditingReviewVersion | null>(() => {
  const v = shown.value?.version ?? null
  return v === null
    ? null
    : {
        ...v,
        current: true,
        uploaded_at: null,
        uploaded_by: null,
        comment_count: 0,
        thumbnail_url: null,
      }
})
const markers = computed(() =>
  [...clientComments.value, ...internalComments.value].sort((a, b) => a.at_ms - b.at_ms),
)

function decisionLabel(d: ClientDecision | null): string {
  return d === null ? t('app.editing.client.decision.none') : t(`app.editing.client.decision.${d}`)
}

async function loadComments(): Promise<void> {
  const s = shown.value
  clientComments.value = []
  internalComments.value = []
  asides.value = {}
  focusId.value = null
  opError.value = null
  activeId.value = null
  drawMode.value = false
  draft.value = []
  if (s === null) return
  commentsState.value = 'loading'
  try {
    const [c, i] = await Promise.all([
      clientReviewApi.clientComments(agencyId.value, batchUlid.value, s.id),
      s.version === null
        ? Promise.resolve({ comments: [] })
        : editingApi.versionComments(agencyId.value, s.version.id),
    ])
    if (shown.value?.id !== s.id) return
    const former = t('app.editing.client.formerClient')
    clientComments.value = c.comments.map((x) => toClientComment(x, former))
    internalComments.value = i.comments
    asides.value = Object.fromEntries(c.comments.map((x) => [x.id, toEditorThread(x, former)]))
    editorName.value = c.editor?.name ?? null
    commentsState.value = 'ready'
  } catch {
    commentsState.value = 'error'
  }
}

async function load(): Promise<void> {
  if (agencyId.value === '') return
  state.value = 'loading'
  try {
    await strings
    const [b, f] = await Promise.all([
      clientReviewApi.batch(agencyId.value, batchUlid.value),
      clientReviewApi.feedback(agencyId.value, batchUlid.value),
    ])
    batch.value = b
    feedback.value = f
    state.value = 'ready'
  } catch {
    state.value = 'error'
    return
  }
  await loadComments()
  await nextTick()
  const talk = route.query.talk
  if (talk === 'client' || talk === 'internal')
    document.querySelector(`#client-ad-${talk}`)?.scrollIntoView?.({ block: 'nearest' })
  await showAsked()
}

/** R.X.19: the question named by the address (`?ask=`) is marked and brought into view; the address then lets go of it. */
async function showAsked(): Promise<void> {
  const ask = route.query.ask
  if (typeof ask !== 'string' || commentsState.value !== 'ready') return
  const under = Object.values(asides.value).find((c) => c.replies?.some((r) => r.id === ask))
  if (under !== undefined) {
    focusId.value = ask
    activeId.value = under.id
    await nextTick()
    root.value
      ?.querySelector(`[data-test="answer-reply-${ask}"]`)
      ?.scrollIntoView?.({ block: 'center' })
  }
  const query = { ...route.query }
  delete query.ask
  await router.replace({ query })
}

function replaceAside(next: EditingComment): void {
  opError.value = null
  asides.value = { ...asides.value, [next.id]: next }
}

function jump(c: EditingComment): void {
  activeId.value = c.id
  drawMode.value = false
  player.value?.seek(c.at_ms)
}

function addShape(s: EditingDrawingShape): void {
  if (canAdd(draft.value, s)) draft.value = [...draft.value, s]
}

function onSent(c: EditingComment): void {
  if (!internalComments.value.some((x) => x.id === c.id))
    internalComments.value = [...internalComments.value, c]
  draft.value = []
  activeId.value = c.id
}

function replaceClient(next: EditingComment): void {
  opError.value = null
  clientComments.value = clientComments.value.map((x) => (x.id === next.id ? next : x))
}
function replaceInternal(next: EditingComment): void {
  opError.value = null
  internalComments.value = internalComments.value.map((x) => (x.id === next.id ? next : x))
}

async function change(c: EditingComment, run: () => Promise<EditingComment>): Promise<void> {
  busyId.value = c.id
  try {
    replaceInternal(await run())
  } catch (e) {
    opError.value = t(editingErrorKey(e))
  } finally {
    busyId.value = null
  }
}
function edit(c: EditingComment, body: string): void {
  void change(c, () => editingApi.editComment(agencyId.value, c.id, { body, drawing: c.drawing }))
}
function remove(c: EditingComment): void {
  void change(c, async () => {
    await editingApi.removeComment(agencyId.value, c.id)
    return { ...c, removed: true, body: null, drawing: null }
  })
}

watch(
  [batchUlid, itemUlid, () => route.query.ask],
  async ([batchNow, itemNow, ask], [batchBefore, itemBefore]) => {
    if (state.value !== 'ready' || !on.value || itemNow === '') return
    if (batchNow !== batchBefore) return load()
    if (itemNow === itemBefore && ask === undefined) return
    await loadComments()
    await showAsked()
  },
)
onMounted(async () => {
  if (!on.value) {
    await router.replace({
      name: 'waves.detail',
      params: { ulid: brandUlid.value, waveUlid: waveUlid.value },
    })
    return
  }
  await load()
})
</script>

<template>
  <div v-if="on" ref="root" class="agency-page agency-page--snug" data-test="client-ad-page">
    <AgencyPageHeader
      :title="
        shown
          ? t('app.editing.client.library.label', {
              ad: shown.label,
              n: shown.version?.number ?? '—',
            })
          : t('app.editing.client.batch.title')
      "
      :subtitle="
        shown && batch
          ? `${shown.creator ?? t('app.editing.creatorGone')} · ${batch.name}`
          : undefined
      "
      title-test="client-ad-heading"
    >
      <template #leading>
        <v-btn
          icon="mdi-arrow-left"
          variant="text"
          :to="{
            name: 'waves.client-batch',
            params: { ulid: brandUlid, waveUlid, batchUlid },
          }"
          class="agency-icon-square"
          :aria-label="t('app.editing.client.ad.back')"
          data-test="client-ad-back"
        />
      </template>
    </AgencyPageHeader>

    <v-skeleton-loader
      v-if="state === 'loading'"
      type="image, list-item@3"
      class="mt-6"
      data-test="client-ad-loading"
    />
    <div
      v-else-if="state === 'error'"
      class="text-body-2 mt-6"
      role="alert"
      data-test="client-ad-error"
    >
      {{ t('app.editing.errors.load') }}
      <v-btn variant="text" size="small" class="text-none" @click="load">{{
        t('app.editing.tryAgain')
      }}</v-btn>
    </div>
    <p v-else-if="shown === null" class="text-body-2 mt-6" data-test="client-ad-missing">
      {{ t('app.editing.client.ad.missing') }}
    </p>

    <template v-else>
      <nav
        class="cad__ads mt-4"
        :aria-label="t('app.editing.review.ads')"
        data-test="client-ad-siblings"
      >
        <router-link
          v-for="i in siblings"
          :key="i.id"
          class="cad__ad"
          :class="{ 'cad__ad--on': i.id === shown.id }"
          :aria-current="i.id === shown.id ? 'true' : undefined"
          :to="{
            name: 'waves.client-batch.ad',
            params: { ulid: brandUlid, waveUlid, batchUlid, itemUlid: i.id },
          }"
          :data-test="`client-ad-sibling-${i.id}`"
        >
          <span>{{ i.label }}</span>
          <AgencyStatusPill
            :tone="decisionTone(i.client_decision)"
            :label="decisionLabel(i.client_decision)"
          />
        </router-link>
      </nav>

      <div class="cad mt-4">
        <div class="cad__main">
          <ReviewPlayer
            ref="player"
            :api="playerApi"
            :version="version"
            :comments="markers"
            :draw-mode="drawMode && desktop && shown.internalOpen"
            :draft="draft"
            :tool="tool"
            :color="color"
            :width="width"
            :mark-client="true"
            @time="(ms: number) => (nowMs = ms)"
            @paused="(p: boolean) => (paused = p)"
            @add-shape="addShape"
            @jump="jump"
          >
            <template #below>
              <DrawingTools
                v-if="drawMode && desktop && shown.internalOpen"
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
        </div>

        <aside class="cad__side">
          <p
            v-if="opError"
            class="text-error text-body-2 mb-0"
            role="alert"
            data-test="client-ad-op-error"
          >
            {{ opError }}
          </p>
          <div v-if="commentsState === 'error'" class="text-body-2" role="alert">
            {{ t('app.editing.errors.load') }}
            <v-btn variant="text" size="small" class="text-none" @click="loadComments">{{
              t('app.editing.tryAgain')
            }}</v-btn>
          </div>

          <section
            id="client-ad-client"
            class="editing-surface cad__talk cad__talk--client"
            :aria-label="t('app.editing.client.feedback.client')"
            data-test="client-ad-client"
          >
            <header class="cad__head">
              <h2 class="cad__h2">
                {{ t('app.editing.client.feedback.client') }}
                <span class="cad__n" data-test="client-ad-client-count">{{
                  liveCount(clientComments)
                }}</span>
              </h2>
              <p class="cad__sub">{{ t('app.editing.client.ad.clientSub') }}</p>
            </header>
            <blockquote v-if="shown.note" class="cad__note" data-test="client-ad-note">
              <p v-if="shown.noteBy" class="cad__noteby">{{ shown.noteBy }}</p>
              {{ shown.note }}
            </blockquote>
            <v-skeleton-loader v-if="commentsState === 'loading'" type="list-item-two-line" />
            <p
              v-else-if="commentsState === 'ready' && clientComments.length === 0"
              class="cad__sub"
              data-test="client-ad-client-empty"
            >
              {{ t('app.editing.client.feedback.noComments') }}
            </p>
            <CommentList
              v-else-if="commentsState === 'ready'"
              :comments="clientComments"
              :active-id="activeId"
              :busy-id="busyId"
              :api="clientApi"
              test-prefix="client-talk"
              :reply-label="t('app.editing.client.ad.replyBrand')"
              :reply-field-label="t('app.editing.client.ad.replyBrandLabel')"
              bare
              @jump="jump"
              @update="replaceClient"
              @error="(key: string) => (opError = t(key))"
            >
              <!-- R.X.10: below the client's thread and its reply box, in a frame of its own, so it is never taken for part of it. -->
              <template #after="{ comment }">
                <div
                  v-if="(asides[comment.id]?.replies ?? []).length > 0"
                  class="cad__ask"
                  :data-test="`client-ad-internal-replies-${comment.id}`"
                >
                  <p class="cad__asktag">
                    <v-icon icon="mdi-lock-outline" size="13" />
                    {{ t('app.editing.client.ad.internalTitle') }}
                  </p>
                  <ReplyThread
                    :api="playerApi"
                    :comment="asides[comment.id]!"
                    internal
                    test-prefix="answer"
                    :focus-id="focusId"
                    :start-label="t('app.editing.client.ad.answerEditor')"
                    :field-label="t('app.editing.client.ad.answerLabel')"
                    :note="
                      editorName === null
                        ? t('app.editing.client.ad.answerNoteNoName')
                        : t('app.editing.client.ad.answerNote', { name: editorName })
                    "
                    @update="replaceAside"
                    @error="(key: string) => (opError = t(key))"
                  />
                </div>
              </template>
            </CommentList>
          </section>

          <section
            id="client-ad-internal"
            class="editing-surface cad__talk cad__talk--internal"
            :aria-label="t('app.editing.client.ad.internalTitle')"
            data-test="client-ad-internal"
          >
            <header class="cad__head">
              <h2 class="cad__h2">
                <v-icon icon="mdi-lock-outline" size="15" />
                {{ t('app.editing.client.ad.internalTitle') }}
                <span class="cad__n" data-test="client-ad-internal-count">{{
                  liveCount(internalComments)
                }}</span>
              </h2>
              <p class="cad__sub" data-test="client-ad-internal-line">
                {{
                  shown.internalOpen
                    ? t('app.editing.client.ad.internalOpen')
                    : t('app.editing.client.ad.internalClosed')
                }}
                <router-link
                  v-if="!shown.internalOpen && shown.job"
                  :to="{
                    name: 'waves.editing.review',
                    params: { ulid: brandUlid, waveUlid, jobUlid: shown.job },
                    query: shown.ad ? { ad: shown.ad } : {},
                  }"
                  data-test="client-ad-open-review"
                  >{{ t('app.editing.client.ad.openReview') }}</router-link
                >
              </p>
            </header>
            <CommentComposer
              v-if="shown.internalOpen && version !== null"
              v-model:draw-mode="drawMode"
              :api="playerApi"
              :version-id="version.id"
              :at-ms="nowMs"
              :paused="paused"
              :shapes="draft"
              :can-draw="desktop"
              @sent="onSent"
            />
            <v-skeleton-loader v-if="commentsState === 'loading'" type="list-item-two-line" />
            <CommentList
              v-else-if="commentsState === 'ready' && internalComments.length > 0"
              :comments="internalComments"
              :active-id="activeId"
              :busy-id="busyId"
              :api="playerApi"
              test-prefix="internal-talk"
              bare
              @jump="jump"
              @edit="edit"
              @remove="remove"
              @update="replaceInternal"
              @error="(key: string) => (opError = t(key))"
            />
          </section>
        </aside>
      </div>
    </template>
  </div>
</template>

<style scoped>
.cad__ads {
  display: flex;
  gap: 8px;
  overflow-x: auto;
  padding-bottom: 2px;
}
.cad__ad {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  flex: none;
  padding: 8px 12px;
  border-radius: 10px;
  border: 1px solid rgb(var(--v-theme-border-color));
  background: rgb(var(--v-theme-surface));
  color: inherit;
  font-size: 13px;
  font-weight: 500;
  text-decoration: none;
}
.cad__ad--on {
  border-color: rgb(var(--v-theme-primary));
  box-shadow: 0 0 0 1px rgb(var(--v-theme-primary));
}
.cad {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 440px;
  gap: 20px;
  align-items: start;
}
.cad__main,
.cad__side {
  display: flex;
  flex-direction: column;
  gap: 16px;
  min-width: 0;
}
.cad__talk {
  display: flex;
  flex-direction: column;
  gap: 12px;
  padding: 16px;
  border-top-width: 3px;
  border-top-style: solid;
}
.cad__talk--client {
  border-top-color: rgb(var(--v-theme-warning));
}
.cad__talk--internal {
  border-top-color: rgb(var(--v-theme-info));
}
.cad__h2 {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: 15px;
  font-weight: 600;
}
.cad__n {
  font-size: 12px;
  font-weight: 500;
  color: rgb(var(--v-theme-text-tertiary));
}
.cad__sub {
  margin: 4px 0 0;
  font-size: 12px;
  color: rgb(var(--v-theme-text-tertiary));
}
.cad__sub a {
  color: rgb(var(--v-theme-primary));
}
.cad__note {
  margin: 0;
  padding: 10px 12px;
  border-radius: 8px;
  font-size: 13px;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
  background: rgba(var(--v-theme-warning), 0.12);
}
.cad__noteby {
  margin: 0 0 2px;
  font-size: 12px;
  font-weight: 600;
}
.cad__ask {
  display: grid;
  gap: 6px;
  padding: 8px 10px;
  border-radius: 8px;
  border: 1px dashed rgba(var(--v-theme-info), 0.7);
  background: rgba(var(--v-theme-info), 0.08);
}
.cad__asktag {
  margin: 0;
  display: flex;
  align-items: center;
  gap: 4px;
  font-size: 11px;
  font-weight: 600;
}
@media (max-width: 959px) {
  .cad {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
