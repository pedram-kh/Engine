<script setup lang="ts">
/**
 * PL-8 Session B (i, frame 14) — one creator's ads in the batch: the picture with play, the length and the version, the neutral label
 * (never a file name), "<agency> · date", the comment count, the decision menu (Approved / Changes requested / Not reviewed) while the
 * sending is open, and Download when the ad is downloadable (sent as approved and the batch's switch on). The footer as on the overview.
 *
 * Walk rulings of 2026-12-12: the date stays whole, only the agency's name is shortened (R.6.12); where the batch has this one creator
 * there is no page in between (R.6.13), so this page carries the agency's note, the downloads, and the way back to the list; a draft
 * decision says who set it, and their note (R.6.14).
 */
import { SignedThumb } from '@catalyst/client-view/player'
import { formatDate } from '@catalyst/client-view'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import '@/styles/ads.css'
import { adsApi, type AdCard, type AdDecision, type AdFolder } from '@/api/adsApi'
import { clipLength, decidable, shownDecision } from '@/ads/adFormat'
import AdsFooter from '@/ads/AdsFooter.vue'
import ApprovedDownloads from '@/ads/ApprovedDownloads.vue'
import DraftBy from '@/ads/DraftBy.vue'
import { adsErrorKey, openDownload } from '@/ads/portalPlayerApi'
import { useAdBatch } from '@/ads/useAdBatch'
import PortalShell from '@/components/PortalShell.vue'

const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const key = String(route.params['key'])
const batch = String(route.params['batch'])
const creator = String(route.params['creator'])
const { overview, load: loadOverview, submit, submitting, submitError } = useAdBatch(key, batch)

const folder = ref<AdFolder | null>(null)
const state = ref<'loading' | 'ready' | 'error' | 'gone'>('loading')
const failure = ref<string | null>(null)
const busy = ref<string | null>(null)

const agency = computed(() => folder.value?.batch.from.name ?? t('ads.yourAgency'))
const submitted = computed(() => overview.value?.submitted ?? false)
/** R.6.13: this creator is the whole batch. */
const alone = computed(() => overview.value?.creators.length === 1)
const choices = computed(() => [
  { title: t('ads.decision.approved'), value: 'approved' },
  { title: t('ads.decision.changes'), value: 'changes_requested' },
  { title: t('ads.decision.none'), value: 'none' },
])

async function load(): Promise<void> {
  try {
    const [f] = await Promise.all([adsApi.folder(batch, creator), loadOverview()])
    folder.value = f
    state.value = 'ready'
  } catch (e) {
    state.value = adsErrorKey(e) === 'ads.errors.gone' ? 'gone' : 'error'
  }
}

async function decide(card: AdCard, value: string): Promise<void> {
  failure.value = null
  busy.value = card.id
  const decision: AdDecision | null = value === 'none' ? null : (value as AdDecision)
  try {
    const out = await adsApi.decide(
      card.id,
      decision,
      card.draft?.note ?? null,
      card.draft?.revision ?? 0,
    )
    card.draft = out.draft
    await loadOverview()
  } catch (e) {
    failure.value = adsErrorKey(e)
    await load()
  } finally {
    busy.value = null
  }
}

async function download(card: AdCard): Promise<void> {
  failure.value = null
  try {
    openDownload((await adsApi.download(card.id)).url)
  } catch (e) {
    failure.value = adsErrorKey(e)
  }
}

function openItem(card: AdCard): void {
  void router.push({ name: 'ads-item', params: { key, batch, item: card.id } })
}
function pill(card: AdCard): string {
  const d = shownDecision(card)
  return d === 'approved' ? 'ads-pill--ok' : d === 'changes_requested' ? 'ads-pill--warn' : ''
}
function decisionText(card: AdCard): string {
  const d = shownDecision(card)
  return d === 'approved'
    ? t('ads.decision.approved')
    : d === 'changes_requested'
      ? t('ads.decision.changes')
      : t('ads.decision.none')
}
onMounted(load)
</script>

<template>
  <PortalShell>
    <v-skeleton-loader
      v-if="state === 'loading'"
      type="heading, card@3"
      data-test="ads-folder-loading"
    />
    <section v-else-if="state === 'gone'" class="portal-empty" data-test="ads-folder-gone">
      <p class="text-subtitle-1 mb-2">{{ t('ads.errors.gone') }}</p>
      <v-btn
        variant="outlined"
        class="text-none"
        :to="{ name: 'ads-batch', params: { key, batch } }"
        >{{ t('ads.backToBatch') }}</v-btn
      >
    </section>
    <section
      v-else-if="state === 'error' || folder === null"
      class="portal-empty"
      data-test="ads-folder-error"
    >
      <p class="text-subtitle-1 mb-2">{{ t('ads.errors.generic') }}</p>
      <v-btn variant="outlined" class="text-none" @click="load">{{ t('ads.retry') }}</v-btn>
    </section>
    <template v-else>
      <router-link
        class="ads-back"
        :to="
          alone
            ? { name: 'ads', params: { key }, query: { all: '1' } }
            : { name: 'ads-batch', params: { key, batch } }
        "
        data-test="ads-folder-back"
        >{{ alone ? t('ads.allAds') : folder.batch.name }}</router-link
      >
      <div class="ads-head">
        <h1 data-test="ads-folder-title">{{ folder.creator.name ?? t('ads.creatorGone') }}</h1>
        <p>
          <template v-if="alone">{{ folder.batch.name }} · </template>
          <template v-if="folder.creator.market">{{ folder.creator.market.name }} · </template
          >{{ t('ads.count.ads', { count: folder.items.length }, folder.items.length) }}
        </p>
      </div>
      <div v-if="alone && folder.batch.note" class="ads-note" data-test="ads-folder-note">
        <v-icon icon="mdi-message-text-outline" size="18" aria-hidden="true" />
        <span>{{ folder.batch.note }}</span>
      </div>
      <ApprovedDownloads v-if="alone && overview" :ads="overview.downloads" />
      <div class="ads-grid" data-test="ads-cards">
        <article
          v-for="c in folder.items"
          :key="c.id"
          class="ads-card ad-card"
          :data-test="`ads-card-${c.id}`"
        >
          <button
            type="button"
            class="ad-card__pic"
            :aria-label="t('ads.play', { ad: c.label })"
            @click="openItem(c)"
          >
            <span class="ad-card__thumb"
              ><SignedThumb :url="c.thumbnail_url" :label="c.label"
            /></span>
            <span class="ad-card__play" aria-hidden="true"
              ><v-icon icon="mdi-play" size="20"
            /></span>
            <span class="ad-card__v">V{{ c.version.number ?? 1 }}</span>
            <span v-if="clipLength(c.version.duration_ms)" class="ad-card__len">{{
              clipLength(c.version.duration_ms)
            }}</span>
          </button>
          <div class="ad-card__body">
            <p class="ad-card__label" :data-test="`ads-card-label-${c.id}`">{{ c.label }}</p>
            <p class="ad-card__meta">
              <span class="ad-card__from" :title="agency">{{ agency }}</span>
              <span class="ad-card__date" :data-test="`ads-card-date-${c.id}`"
                >· {{ formatDate(c.sent_at, locale) }}</span
              >
              <span class="ad-card__icons">
                <span
                  :aria-label="t('ads.commentCount', { count: c.comment_count }, c.comment_count)"
                  ><v-icon icon="mdi-comment-outline" size="14" /> {{ c.comment_count }}</span
                >
                <v-btn
                  v-for="d in c.downloadable ? [c] : []"
                  :key="d.id"
                  icon="mdi-download"
                  size="x-small"
                  variant="text"
                  :aria-label="t('ads.download', { ad: c.label })"
                  :data-test="`ads-card-download-${c.id}`"
                  @click="download(c)"
                />
              </span>
            </p>
            <button
              v-for="r in c.replies && c.replies.count > 0 ? [c.replies] : []"
              :key="r.count"
              type="button"
              class="ad-card__replied"
              :data-test="`ads-card-replied-${c.id}`"
              @click="openItem(c)"
            >
              <span
                v-if="r.unread"
                class="ad-card__new"
                role="img"
                :aria-label="t('ads.newReply')"
                :data-test="`ads-card-unread-${c.id}`"
              ></span
              >{{ t('ads.replied', { count: c.comment_count, agency }, c.comment_count) }}
            </button>
            <v-select
              v-if="decidable(c, submitted)"
              :model-value="shownDecision(c) ?? 'none'"
              :items="choices"
              :label="t('ads.decision.label')"
              :loading="busy === c.id"
              density="compact"
              variant="outlined"
              hide-details
              :data-test="`ads-card-decision-${c.id}`"
              @update:model-value="(v: string) => decide(c, v)"
            />
            <span v-else class="ads-pill" :class="pill(c)" :data-test="`ads-card-sent-${c.id}`">{{
              decisionText(c)
            }}</span>
            <DraftBy v-if="decidable(c, submitted) && c.draft" :draft="c.draft" />
          </div>
        </article>
      </div>
      <p
        v-if="failure"
        class="text-error text-body-2 mt-3"
        role="alert"
        data-test="ads-folder-failure"
      >
        {{ t(failure) }}
      </p>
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
.ad-card__pic {
  position: relative;
  display: block;
  width: 100%;
  border: 0;
  padding: 0;
  background: #000;
  cursor: pointer;
}
.ad-card__thumb {
  display: block;
  width: 58%;
  margin: 0 auto;
}
.ad-card__play {
  position: absolute;
  inset: 50% auto auto 50%;
  transform: translate(-50%, -50%);
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border-radius: 50%;
  background: rgba(0, 0, 0, 0.55);
  color: #fff;
}
.ad-card__v,
.ad-card__len {
  position: absolute;
  padding: 1px 5px;
  border-radius: 4px;
  background: rgba(0, 0, 0, 0.7);
  color: #fff;
  font-size: 11px;
  font-weight: 600;
}
.ad-card__v {
  top: 8px;
  right: 8px;
}
.ad-card__len {
  right: 8px;
  bottom: 8px;
}
.ad-card__body {
  display: flex;
  flex-direction: column;
  gap: 6px;
  padding: 10px 12px 12px;
}
.ad-card__label {
  margin: 0;
  font-size: 13px;
  font-weight: 500;
}
.ad-card__replied {
  display: flex;
  align-items: center;
  gap: 6px;
  max-width: 100%;
  margin: 0 0 10px;
  padding: 0;
  border: 0;
  background: none;
  font: inherit;
  font-size: 13px;
  text-align: left;
  overflow-wrap: anywhere;
  color: rgb(var(--v-theme-primary));
  cursor: pointer;
}
.ad-card__new {
  flex: none;
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: currentColor;
}
.ad-card__meta {
  display: flex;
  align-items: center;
  margin: 0;
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
/* One line: a long agency name ends in "…" (full text on hover); the date, the comment count and Download never shrink (R.6.12: the
   date was cut off with the name). */
.ad-card__meta {
  gap: 4px;
}
.ad-card__date {
  flex-shrink: 0;
  white-space: nowrap;
}
.ad-card__from {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.ad-card__icons {
  display: inline-flex;
  flex-shrink: 0;
  align-items: center;
  margin-left: auto;
  gap: 6px;
  white-space: nowrap;
}
.ad-card__body .v-select {
  margin-top: 6px;
}
.ad-card .ads-pill {
  align-self: flex-start;
}
</style>
