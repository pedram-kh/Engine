<script setup lang="ts">
/**
 * PL-8 walk ruling R.6.9 (F9) — "Preview as client" for ads: what the brand sees of a batch, read only. The content is the portal's own
 * payload (the server builds it with the portal's own builders); this draws it the way the portal does: the batch's name and message,
 * one block per creator with its ads, and for the ad picked the video, the script and the two answers the brand can give (shown,
 * not working here). The brand's unsent decisions are never in it. A full-screen dialog, so the page under it keeps its state.
 *
 * `read` makes the one request (a sent batch, or the creators ticked in the Send dialog); nothing is asked for until it opens. The
 * video's link goes on the element by script and is never in the markup.
 *
 * PL-8X walk ruling R.X.7 (A): the pictures look and work as the portal's own cards (a play mark, the version, the length; pressing one
 * plays it), the message stands where the brand reads it (with one creator: under that creator's name, as the portal opens that page
 * directly), and a batch with no name says "(no name yet)". The portal's pages themselves are not shared: this app never imports from
 * the portal's app, and moving them is recorded in the review with its cost.
 */
import { computed, nextTick, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { clearMediaSrc, setMediaSrc, SignedThumb } from '@catalyst/client-view/player'

import type { ClientPreview, ClientPreviewCard } from '@/modules/editing/api/clientReview.api'
import { editingApi } from '@/modules/editing/api/editing.api'
import { formatLength } from '@/modules/editing/adView'
import { editingErrorKey } from '@/modules/editing/editingErrors'

const open = defineModel<boolean>({ required: true })
const props = defineProps<{ agencyId: string; read: () => Promise<ClientPreview> }>()

const { t } = useI18n()

const data = ref<ClientPreview | null>(null)
const failure = ref<string | null>(null)
const picked = ref<ClientPreviewCard | null>(null)
const pickedCreator = ref<string | null>(null)
const cannotPlay = ref(false)
const video = ref<HTMLVideoElement | null>(null)

const batch = computed(() => data.value?.preview.batch ?? null)
const creators = computed(() => data.value?.preview.creators ?? [])
const adCount = computed(() => creators.value.reduce((n, c) => n + c.items.length, 0))
/** The portal opens a batch with one creator on that creator's page (R.6.13), so the preview shows that page. */
const alone = computed(() => (creators.value.length === 1 ? (creators.value[0] ?? null) : null))
const batchName = computed(() => {
  const name = batch.value?.name.trim() ?? ''
  return name === '' ? t('app.editing.client.preview.noName') : name
})
/** The line under the batch's name: wave, ads, agency (the portal's overview). */
const subLine = computed(() =>
  [
    batch.value?.wave.name,
    t('app.editing.client.count.ads', { count: adCount.value }, adCount.value),
    batch.value?.from.name,
  ]
    .filter(Boolean)
    .join(' · '),
)

function words(texts: Record<string, string | null> | [] | undefined): string[] {
  if (texts === undefined || Array.isArray(texts)) return []
  return (picked.value?.script?.languages ?? [])
    .map((l) => texts[l] ?? '')
    .filter((w) => w.trim() !== '')
}

async function load(): Promise<void> {
  data.value = null
  failure.value = null
  picked.value = null
  try {
    data.value = await props.read()
  } catch (e) {
    failure.value = t(editingErrorKey(e))
  }
}

async function pick(card: ClientPreviewCard, creator: string | null): Promise<void> {
  if (video.value !== null) clearMediaSrc(video.value)
  picked.value = card
  pickedCreator.value = creator
  cannotPlay.value = false
  const version = data.value?.play[card.id]
  if (version === undefined || version === '') return
  try {
    const link = await editingApi.play(props.agencyId, version)
    await nextTick()
    const el = video.value
    if (picked.value?.id !== card.id || el === null) return
    setMediaSrc(el, link.url)
    // The picture pressed carries a play mark, so it plays. A browser that refuses leaves the video paused with its own controls.
    void Promise.resolve(el.play?.()).catch(() => undefined)
  } catch {
    cannotPlay.value = true
  }
}

watch(
  open,
  (v) => {
    if (v) void load()
    else if (video.value !== null) clearMediaSrc(video.value)
  },
  { immediate: true },
)
</script>

<template>
  <v-dialog v-model="open" fullscreen transition="fade-transition">
    <v-card class="cap" data-test="client-ad-preview">
      <div class="cap__banner" role="status" data-test="client-ad-preview-banner">
        <v-icon icon="mdi-eye-outline" size="18" />
        <strong>{{ t('app.clientShare.preview.button') }}</strong>
        <span>{{ t('app.editing.client.preview.banner') }}</span>
        <v-spacer />
        <v-btn
          variant="outlined"
          size="small"
          class="text-none"
          data-test="client-ad-preview-close"
          @click="open = false"
          >{{ t('app.editing.client.close') }}</v-btn
        >
      </div>

      <div class="cap__body">
        <p
          v-if="failure"
          class="text-error text-body-2"
          role="alert"
          data-test="client-ad-preview-error"
        >
          {{ failure }}
        </p>
        <v-skeleton-loader
          v-else-if="data === null"
          type="heading, image, list-item@2"
          data-test="client-ad-preview-loading"
        />

        <!-- One ad, as the brand opens it. -->
        <template v-else-if="picked">
          <button
            type="button"
            class="cap__back"
            data-test="client-ad-preview-back"
            @click="picked = null"
          >
            <v-icon icon="mdi-arrow-left" size="16" />
            {{ pickedCreator ?? t('app.editing.creatorGone') }}
          </button>
          <h2 class="cap__h" data-test="client-ad-preview-ad">
            {{
              t('app.editing.client.library.label', {
                ad: picked.label,
                n: picked.version.number ?? 1,
              })
            }}
          </h2>
          <div class="cap__item">
            <div class="cap__stage">
              <video
                v-show="!cannotPlay"
                ref="video"
                class="cap__video"
                controls
                playsinline
                preload="metadata"
                data-test="client-ad-preview-video"
                @error="cannotPlay = true"
              />
              <p v-if="cannotPlay" class="cap__muted pa-6">{{ t('app.editing.job.cannotPlay') }}</p>
            </div>
            <aside class="cap__side">
              <p class="cap__label">{{ t('app.editing.client.preview.decision') }}</p>
              <div class="cap__buttons">
                <v-btn variant="outlined" color="success" class="text-none" disabled>{{
                  t('app.editing.client.preview.approve')
                }}</v-btn>
                <v-btn variant="outlined" color="warning" class="text-none" disabled>{{
                  t('app.editing.client.preview.changes')
                }}</v-btn>
              </div>
              <template v-if="picked.script">
                <p class="cap__label mt-2">{{ t('app.editing.review.tabs.script') }}</p>
                <div v-if="picked.script.hook" class="cap__line" data-test="client-ad-preview-hook">
                  <strong>{{
                    t('app.editing.job.hook', { letter: picked.script.hook.letter ?? '' })
                  }}</strong>
                  <p v-for="w in words(picked.script.hook.texts.audio)" :key="`a-${w}`">{{ w }}</p>
                  <p v-for="w in words(picked.script.hook.texts.overlay)" :key="`o-${w}`">
                    {{ w }}
                  </p>
                </div>
                <div v-for="(l, n) in picked.script.lines" :key="n" class="cap__line">
                  <strong>{{ t('app.editing.job.line', { number: n + 1 }) }}</strong>
                  <p v-for="w in words(l.texts)" :key="w">{{ w }}</p>
                </div>
              </template>
            </aside>
          </div>
        </template>

        <!-- The batch, as the brand opens it. -->
        <template v-else-if="batch">
          <template v-if="alone">
            <h2 class="cap__h" data-test="client-ad-preview-creator-name">
              {{ alone.name ?? t('app.editing.creatorGone') }}
            </h2>
            <p class="cap__muted">
              <span data-test="client-ad-preview-name">{{ batchName }}</span>
              <template v-if="alone.market"> · {{ alone.market.name }}</template>
              ·
              <span data-test="client-ad-preview-counts">{{
                t('app.editing.client.count.ads', { count: adCount }, adCount)
              }}</span>
            </p>
          </template>
          <template v-else>
            <h2 class="cap__h" data-test="client-ad-preview-name">{{ batchName }}</h2>
            <p class="cap__muted" data-test="client-ad-preview-counts">{{ subLine }}</p>
          </template>
          <div v-if="batch.note" class="cap__note">
            <v-icon icon="mdi-message-text-outline" size="18" aria-hidden="true" />
            <span data-test="client-ad-preview-note">{{ batch.note }}</span>
          </div>
          <p class="cap__muted" data-test="client-ad-preview-downloads">
            {{
              batch.downloads_enabled
                ? t('app.editing.client.send.downloadsHint')
                : t('app.editing.client.preview.downloadsOff')
            }}
          </p>
          <section
            v-for="c in creators"
            :key="c.id"
            class="cap__creator"
            :data-test="`client-ad-preview-creator-${c.id}`"
          >
            <h3 v-if="!alone" class="cap__h3">
              {{ c.name ?? t('app.editing.creatorGone') }}
              <span v-if="c.market" class="cap__muted">{{ c.market.name }}</span>
            </h3>
            <div class="cap__cards">
              <button
                v-for="i in c.items"
                :key="i.id"
                type="button"
                class="cap__card editing-surface"
                :aria-label="t('app.editing.client.library.play', { ad: i.label })"
                :data-test="`client-ad-preview-card-${i.id}`"
                @click="pick(i, c.name)"
              >
                <span class="cap__pic">
                  <span class="cap__thumb"><SignedThumb :url="i.thumbnail_url" /></span>
                  <span class="cap__play" aria-hidden="true"
                    ><v-icon icon="mdi-play" size="20"
                  /></span>
                  <span class="cap__mark cap__mark--v">V{{ i.version.number ?? 1 }}</span>
                  <span
                    v-if="formatLength(i.version.duration_ms)"
                    class="cap__mark cap__mark--len"
                    >{{ formatLength(i.version.duration_ms) }}</span
                  >
                </span>
                <span class="cap__cardname">{{ i.label }}</span>
              </button>
            </div>
          </section>
        </template>
      </div>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.cap {
  overflow-y: auto;
}
.cap__banner {
  position: sticky;
  top: 0;
  z-index: 2;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  padding: 10px 24px;
  font-size: 13px;
  color: rgb(var(--v-theme-on-surface));
  background: rgb(var(--v-theme-surface));
  border-bottom: 2px solid rgb(var(--v-theme-warning));
}
.cap__body {
  width: 100%;
  max-width: 1120px;
  margin: 0 auto;
  padding: 24px;
}
.cap__h {
  margin: 0 0 4px;
  font-size: 22px;
  font-weight: 600;
}
.cap__h3 {
  margin: 24px 0 10px;
  font-size: 15px;
  font-weight: 600;
}
.cap__muted {
  margin: 4px 0 0;
  font-size: 13px;
  color: rgb(var(--v-theme-text-tertiary));
}
/* Drawn like the portal's own note and cards (its ads.css and AdFolderPage), so the agency sees the brand's page. */
.cap__note {
  display: flex;
  gap: 10px;
  margin: 16px 0 0;
  padding: 12px 16px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 10px;
  background: rgb(var(--v-theme-surface));
  font-size: 14px;
  white-space: pre-line;
  overflow-wrap: anywhere;
}
.cap__cards {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
  gap: 16px;
  margin-top: 16px;
}
.cap__card {
  display: flex;
  flex-direction: column;
  padding: 0;
  overflow: hidden;
  text-align: start;
  cursor: pointer;
  color: inherit;
}
.cap__pic {
  position: relative;
  display: block;
  background: rgb(var(--v-theme-background));
}
.cap__thumb {
  display: block;
  width: 58%;
  margin: 0 auto;
}
.cap__play {
  position: absolute;
  inset: 50% auto auto 50%;
  transform: translate(-50%, -50%);
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border-radius: 50%;
  background: rgba(var(--v-theme-background), 0.55);
  color: rgb(var(--v-theme-on-surface));
}
.cap__mark {
  position: absolute;
  right: 8px;
  padding: 1px 5px;
  border-radius: 4px;
  background: rgba(var(--v-theme-background), 0.75);
  color: rgb(var(--v-theme-on-surface));
  font-size: 11px;
  font-weight: 600;
}
.cap__mark--v {
  top: 8px;
}
.cap__mark--len {
  bottom: 8px;
}
.cap__cardname {
  padding: 10px 12px 12px;
  font-size: 13px;
  font-weight: 500;
}
.cap__back {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  margin-bottom: 12px;
  border: 0;
  padding: 0;
  background: none;
  cursor: pointer;
  font-size: 13px;
  color: rgb(var(--v-theme-primary));
}
.cap__item {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 380px;
  gap: 24px;
  align-items: start;
  margin-top: 12px;
}
.cap__stage {
  border-radius: 12px;
  overflow: hidden;
  background: rgb(var(--v-theme-background));
}
.cap__video {
  display: block;
  width: 100%;
  max-height: 72vh;
}
.cap__side {
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.cap__label {
  margin: 0;
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: rgb(var(--v-theme-text-tertiary));
}
.cap__buttons {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 8px;
}
.cap__line {
  padding: 10px 12px;
  border-radius: 10px;
  border: 1px solid rgb(var(--v-theme-border-color));
  font-size: 13px;
}
.cap__line p {
  margin: 2px 0 0;
}
@media (max-width: 959px) {
  .cap__item {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
