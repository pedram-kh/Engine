<script setup lang="ts">
/**
 * PL-8 Session B (j, frames 15, 15b, 15c) — one ad for the brand: the shared review player through the portal adapter (the signed link
 * set on the video by script, never in the markup), the portal's own decision panel, and the tabs Comments / Script /
 * Details. Comments are pinned to the paused moment; drawing is offered on a computer only (hidden at phone width, as in PL-7: drawing
 * by touch is not built). Where the browser cannot play the file, Download is offered only when the ad is downloadable (plan §8).
 * Details is client-safe (R.5.15 (2)): label, creator, market, hook, version, length, when sent; never a file name or an editor.
 *
 * Walk ruling R.6.11: the creator's ads across the top, each with its decision (the folder's own read); picking one changes the address
 * and this page reads the new ad.
 */
import { quoted } from '@catalyst/api-client'
import type {
  EditingComment,
  EditingDrawingColor,
  EditingDrawingShape,
  EditingDrawingType,
  EditingReviewVersion,
} from '@catalyst/api-client'
import { formatDate } from '@catalyst/client-view'
import { CommentComposer, DrawingTools, ReviewPlayer, canAdd } from '@catalyst/client-view/player'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import '@/styles/ads.css'
import { adsApi, type AdCard, type AdComment, type AdItem } from '@/api/adsApi'
import { clipLength, decidable, shownDecision } from '@/ads/adFormat'
import AdConversation from '@/ads/AdConversation.vue'
import AdsFooter from '@/ads/AdsFooter.vue'
import DecisionPanel from '@/ads/DecisionPanel.vue'
import { adsErrorKey, portalPlayerApi, toComment } from '@/ads/portalPlayerApi'
import { useAdBatch } from '@/ads/useAdBatch'
import { usePlayerStrings } from '@/ads/usePlayerStrings'
import PortalShell from '@/components/PortalShell.vue'

const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const key = String(route.params['key'])
const batch = String(route.params['batch'])
const itemId = computed(() => String(route.params['item']))
const { overview, load: loadOverview, submit, submitting, submitError } = useAdBatch(key, batch)
const strings = usePlayerStrings()

const item = ref<AdItem | null>(null)
const comments = ref<AdComment[]>([])
const state = ref<'loading' | 'ready' | 'error' | 'gone'>('loading')
const tab = ref<'comments' | 'script' | 'details'>('comments')
const scriptLang = ref<string>('both')

const player = ref<InstanceType<typeof ReviewPlayer> | null>(null)
const nowMs = ref(0)
const paused = ref(true)
const drawMode = ref(false)
const draft = ref<EditingDrawingShape[]>([])
const tool = ref<EditingDrawingType>('pen')
const color = ref<EditingDrawingColor>('red')
const width = ref(2)

// Drawing needs a computer: hidden at phone width (plan §7, 390 px).
const wide = ref(true)
let media: MediaQueryList | null = null
function onMedia(): void {
  wide.value = media?.matches ?? true
}

const submitted = computed(() => overview.value?.submitted ?? false)
const open = computed(() => item.value !== null && decidable(item.value, submitted.value))
const playerComments = computed<EditingComment[]>(() => comments.value.map(toComment))
const liveCount = computed(() => comments.value.filter((c) => !c.removed).length)
const version = computed<EditingReviewVersion | null>(() => {
  const i = item.value
  if (i === null) return null
  return {
    id: i.id,
    number: i.version.number ?? 1,
    current: i.live,
    uploaded_at: i.sent_at,
    uploaded_by: null,
    duration_ms: i.details.duration_ms ?? i.version.duration_ms,
    width: i.details.width,
    height: i.details.height,
    container: i.details.container,
    comment_count: liveCount.value,
    thumbnail_url: null,
  }
})
const agency = computed(() => item.value?.batch.from.name ?? t('ads.yourAgency'))
const languages = computed(() => item.value?.script?.languages ?? [])
function textOf(texts: Record<string, string | null> | [] | undefined, lang: string): string {
  return Array.isArray(texts) || texts === undefined ? '' : (texts[lang] ?? '')
}
/** The hook's parts that have words in at least one shown language: spoken first, then on screen (the package's labels). */
const hookParts = computed(() => {
  const h = item.value?.script?.hook
  if (h === null || h === undefined) return []
  return (['audio', 'overlay'] as const)
    .map((part) => ({ part, texts: h.texts[part] }))
    .filter((p) => shownLangs.value.some((l) => textOf(p.texts, l).trim() !== ''))
})
const shownLangs = computed(() =>
  scriptLang.value === 'both' ? languages.value : [scriptLang.value],
)
const hookText = computed(() => {
  const h = item.value?.script?.hook
  const first = languages.value[0]
  return h === null || h === undefined || first === undefined ? '' : textOf(h.texts.audio, first)
})

/** R.6.11: the creator's ads in this batch, Hook A, B, C. A failed read leaves the strip out; the ad itself stays usable. */
const ads = ref<AdCard[]>([])
async function loadAds(creator: string): Promise<void> {
  const f = await adsApi.folder(batch, creator).catch(() => null)
  if (f !== null) ads.value = f.items
}
function openAd(id: string): void {
  if (id !== itemId.value)
    void router.replace({ name: 'ads-item', params: { key, batch, item: id } })
}
function adPill(c: AdCard): string {
  const d = shownDecision(c)
  return d === 'approved' ? 'ads-pill--ok' : d === 'changes_requested' ? 'ads-pill--warn' : ''
}
function adDecision(c: AdCard): string {
  const d = shownDecision(c)
  return d === 'approved'
    ? t('ads.decision.approved')
    : d === 'changes_requested'
      ? t('ads.decision.changes')
      : t('ads.decision.none')
}

/** Staging walk C14: the agency's newest reply on the page is read once the conversation is drawn. A failed call only leaves the mark. */
function markRead(id: string): void {
  const newest = comments.value
    .flatMap((c) => c.replies)
    .filter((r) => r.author.kind === 'agency' && !r.removed)
    .sort((a, b) => a.created_at.localeCompare(b.created_at) || a.id.localeCompare(b.id))
    .at(-1)
  if (newest && item.value?.replies?.unread !== false)
    void adsApi.repliesRead(id, newest.id).catch(() => undefined)
}

async function load(): Promise<void> {
  const id = itemId.value
  try {
    const [i, c] = await Promise.all([
      adsApi.item(id),
      adsApi.comments(id),
      loadOverview(),
      strings,
    ])
    if (id !== itemId.value) return
    item.value = i
    comments.value = c.comments
    state.value = 'ready'
    markRead(id)
    void loadAds(i.creator.id)
  } catch (e) {
    if (id !== itemId.value) return
    state.value = adsErrorKey(e) === 'ads.errors.gone' ? 'gone' : 'error'
  }
}

async function refresh(): Promise<void> {
  const id = itemId.value
  try {
    const [i, c] = await Promise.all([adsApi.item(id), adsApi.comments(id), loadOverview()])
    if (id !== itemId.value) return
    item.value = i
    comments.value = c.comments
    markRead(id)
    void loadAds(i.creator.id)
  } catch {
    // the page keeps what it has; the next action reads again
  }
}

function addShape(shape: EditingDrawingShape): void {
  if (canAdd(draft.value, shape)) draft.value = [...draft.value, shape]
}
function seek(ms: number): void {
  player.value?.seek(ms)
}
function onSent(): void {
  draft.value = []
  void refresh()
}
function goLive(): void {
  const live = item.value?.live_item
  if (live) void router.replace({ name: 'ads-item', params: { key, batch, item: live } })
}

/** Another ad (the strip, "Open the newer version"): nothing of the ad before it stays, least of all an unsent drawing. */
watch(itemId, () => {
  drawMode.value = false
  draft.value = []
  nowMs.value = 0
  void load()
})

onMounted(() => {
  media = window.matchMedia('(min-width: 761px)')
  onMedia()
  media.addEventListener('change', onMedia)
  void load()
})
onBeforeUnmount(() => media?.removeEventListener('change', onMedia))
</script>

<template>
  <PortalShell>
    <v-skeleton-loader
      v-if="state === 'loading'"
      type="image, article"
      data-test="ads-item-loading"
    />
    <section v-else-if="state === 'gone'" class="portal-empty" data-test="ads-item-gone">
      <p class="text-subtitle-1 mb-2">{{ t('ads.errors.gone') }}</p>
      <v-btn
        variant="outlined"
        class="text-none"
        :to="{ name: 'ads-batch', params: { key, batch } }"
        >{{ t('ads.backToBatch') }}</v-btn
      >
    </section>
    <section
      v-else-if="state === 'error' || item === null"
      class="portal-empty"
      data-test="ads-item-error"
    >
      <p class="text-subtitle-1 mb-2">{{ t('ads.errors.generic') }}</p>
      <v-btn variant="outlined" class="text-none" @click="load">{{ t('ads.retry') }}</v-btn>
    </section>
    <template v-else>
      <router-link
        class="ads-back"
        :to="{ name: 'ads-folder', params: { key, batch, creator: item.creator.id } }"
        data-test="ads-item-back"
        >{{ item.creator.name ?? t('ads.creatorGone') }}</router-link
      >
      <p v-if="item.live_item" class="ads-note" data-test="ads-item-newer">
        <span>{{ t('ads.item.newer') }}</span>
        <v-btn size="small" variant="tonal" class="text-none" @click="goLive">{{
          t('ads.item.openNewer')
        }}</v-btn>
      </p>
      <nav
        v-if="ads.length > 1"
        class="item__ads"
        :aria-label="item.creator.name ?? t('ads.creatorGone')"
        data-test="ads-item-strip"
      >
        <button
          v-for="a in ads"
          :key="a.id"
          type="button"
          class="item__ad"
          :class="{ 'item__ad--on': a.id === item.id }"
          :aria-current="a.id === item.id ? 'true' : undefined"
          :data-test="`ads-item-strip-${a.id}`"
          @click="openAd(a.id)"
        >
          <span>{{ a.label }}</span>
          <span class="ads-pill" :class="adPill(a)">{{ adDecision(a) }}</span>
        </button>
      </nav>
      <div class="item">
        <div class="item__stage">
          <h1 class="item__title" data-test="ads-item-title">{{ item.label }}</h1>
          <ReviewPlayer
            ref="player"
            :api="portalPlayerApi"
            :version="version"
            :comments="playerComments"
            :draw-mode="drawMode && wide && open"
            :draft="draft"
            :tool="tool"
            :color="color"
            :width="width"
            :can-download="item.downloadable"
            for-client
            @time="(ms: number) => (nowMs = ms)"
            @paused="(p: boolean) => (paused = p)"
            @add-shape="addShape"
            @jump="(c: EditingComment) => seek(c.at_ms)"
          >
            <template #below>
              <DrawingTools
                v-if="drawMode && wide && open"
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
          <p v-if="!wide && open" class="item__phone" data-test="ads-item-draw-phone">
            {{ t('ads.item.drawPhone') }}
          </p>
        </div>

        <aside class="item__side">
          <DecisionPanel
            :item="item"
            :submitted="submitted"
            :comment-count="liveCount"
            @changed="refresh"
          />
          <v-tabs v-model="tab" density="compact" class="item__tabs" data-test="ads-item-tabs">
            <v-tab value="comments" class="text-none" data-test="ads-item-tab-comments"
              >{{ t('ads.item.comments') }} <span class="item__count">{{ liveCount }}</span></v-tab
            >
            <v-tab value="script" class="text-none" data-test="ads-item-tab-script">{{
              t('ads.item.script')
            }}</v-tab>
            <v-tab value="details" class="text-none" data-test="ads-item-tab-details">{{
              t('ads.item.details')
            }}</v-tab>
          </v-tabs>

          <div v-if="tab === 'comments'" class="item__panel" data-test="ads-item-panel-comments">
            <AdConversation :comments="comments" @seek="seek" @changed="refresh" />
            <CommentComposer
              v-if="open"
              :key="item.id"
              v-model:draw-mode="drawMode"
              :api="portalPlayerApi"
              :version-id="item.id"
              :at-ms="nowMs"
              :paused="paused"
              :shapes="draft"
              :can-draw="wide"
              @sent="onSent"
            />
            <p v-else class="item__closed" data-test="ads-item-comments-closed">
              {{ t('ads.item.commentsClosed') }}
            </p>
          </div>

          <div v-else-if="tab === 'script'" class="item__panel" data-test="ads-item-panel-script">
            <p v-if="item.script === null" class="item__closed" data-test="ads-item-script-none">
              {{ t('ads.item.noScript') }}
            </p>
            <template v-else>
              <v-btn-toggle
                v-if="languages.length > 1"
                v-model="scriptLang"
                density="compact"
                variant="outlined"
                mandatory
                divided
                class="mb-3"
                data-test="ads-item-script-lang"
              >
                <v-btn v-for="l in languages" :key="l" :value="l" size="small">{{
                  l.toUpperCase()
                }}</v-btn>
                <v-btn value="both" size="small" class="text-none">{{ t('ads.item.both') }}</v-btn>
              </v-btn-toggle>
              <article v-if="item.script.hook" class="item__line" data-test="ads-item-script-hook">
                <p class="item__linehead">
                  {{ t('ads.item.hook', { letter: item.script.hook.letter ?? '' }) }}
                </p>
                <template v-for="p in hookParts" :key="p.part">
                  <p class="item__lang" :data-test="`ads-item-script-hook-${p.part}`">
                    {{ t(`cv.script.${p.part}`) }}
                  </p>
                  <p v-for="l in shownLangs" :key="l" class="item__linetext">
                    <span v-if="shownLangs.length > 1" class="item__lang">{{
                      l.toUpperCase()
                    }}</span
                    >{{ textOf(p.texts, l) }}
                  </p>
                </template>
              </article>
              <article
                v-for="(line, n) in item.script.lines"
                :key="n"
                class="item__line"
                :data-test="`ads-item-script-line-${n}`"
              >
                <p class="item__linehead">{{ t('ads.item.line', { n: n + 1 }) }}</p>
                <p v-for="l in shownLangs" :key="l" class="item__linetext">
                  <span v-if="shownLangs.length > 1" class="item__lang">{{ l.toUpperCase() }}</span
                  >{{ textOf(line.texts, l) }}
                </p>
              </article>
            </template>
          </div>

          <dl v-else class="item__panel item__details" data-test="ads-item-panel-details">
            <dt>{{ t('ads.details.ad') }}</dt>
            <dd data-test="ads-item-detail-label">{{ item.label }}</dd>
            <dt>{{ t('ads.details.creator') }}</dt>
            <dd data-test="ads-item-detail-creator">
              {{ item.creator.name ?? t('ads.creatorGone') }}
            </dd>
            <template v-if="item.creator.market">
              <dt>{{ t('ads.details.market') }}</dt>
              <dd data-test="ads-item-detail-market">
                {{ item.creator.market.name }} ({{ item.creator.market.code }})
              </dd>
            </template>
            <template v-if="item.script?.hook">
              <dt>{{ t('ads.details.hook') }}</dt>
              <dd data-test="ads-item-detail-hook">
                {{ t('ads.item.hook', { letter: item.script.hook.letter ?? '' })
                }}<template v-if="hookText"> — {{ quoted(hookText) }}</template>
              </dd>
            </template>
            <dt>{{ t('ads.details.version') }}</dt>
            <dd data-test="ads-item-detail-version">V{{ item.version.number ?? 1 }}</dd>
            <template v-if="clipLength(version?.duration_ms ?? null)">
              <dt>{{ t('ads.details.length') }}</dt>
              <dd data-test="ads-item-detail-length">
                {{ clipLength(version?.duration_ms ?? null) }}
              </dd>
            </template>
            <dt>{{ t('ads.details.sent') }}</dt>
            <dd data-test="ads-item-detail-sent">
              {{ t('ads.details.sentBy', { agency, when: formatDate(item.sent_at, locale) }) }}
            </dd>
          </dl>
        </aside>
      </div>
      <AdsFooter
        v-if="overview"
        :overview="overview"
        :submitting="submitting"
        :error="submitError"
        @submit="submit"
      />
    </template>
  </PortalShell>
</template>

<style scoped>
.ads-back {
  display: inline-block;
  margin-bottom: 12px;
  font-size: 13px;
  color: rgb(var(--v-theme-primary));
  text-decoration: none;
}
.item__ads {
  display: flex;
  gap: 8px;
  margin-bottom: 16px;
  padding: 1px 1px 4px;
  overflow-x: auto;
}
.item__ad {
  display: inline-flex;
  flex: none;
  align-items: center;
  gap: 8px;
  padding: 8px 12px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 10px;
  background: rgb(var(--v-theme-surface));
  color: inherit;
  font-size: 13px;
  font-weight: 500;
  cursor: pointer;
}
.item__ad--on {
  border-color: rgb(var(--v-theme-primary));
  box-shadow: 0 0 0 1px rgb(var(--v-theme-primary));
}
.item {
  /* R.6.11: the row of ads sits above the player and the Submit bar below it: the timeline and the buttons stay in sight. */
  --review-player-height: calc(100vh - 425px);
  display: grid;
  grid-template-columns: minmax(0, 1fr) 384px;
  gap: 24px;
  align-items: start;
}
.item__title {
  margin: 0 0 12px;
  font-size: 18px;
  font-weight: 500;
}
.item__side {
  display: flex;
  flex-direction: column;
  gap: 14px;
  min-width: 0;
}
.item__count {
  margin-left: 6px;
  padding: 0 6px;
  border-radius: 999px;
  font-size: 11px;
  background: rgba(var(--v-theme-success), 0.16);
  color: rgb(var(--v-theme-success));
}
.item__panel {
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.item__closed,
.item__phone {
  margin: 0;
  font-size: 13px;
  color: rgb(var(--v-theme-text-tertiary));
}
.item__phone {
  margin-top: 8px;
}
.item__line {
  padding: 10px 12px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 10px;
  background: rgb(var(--v-theme-surface));
}
.item__linehead {
  margin: 0 0 4px;
  font-size: 12px;
  font-weight: 600;
}
.item__linetext {
  margin: 0;
  font-size: 14px;
}
.item__lang {
  margin-right: 6px;
  font-size: 11px;
  color: rgb(var(--v-theme-text-tertiary));
}
.item__details {
  display: grid;
  grid-template-columns: 110px 1fr;
  gap: 8px 12px;
  margin: 0;
  font-size: 13px;
}
.item__details dt {
  color: rgb(var(--v-theme-text-tertiary));
}
.item__details dd {
  margin: 0;
  overflow-wrap: anywhere;
}
@media (max-width: 760px) {
  .item {
    --review-player-height: 62vh;
    grid-template-columns: 1fr;
  }
}
</style>
