<script setup lang="ts">
/**
 * PL-8 walk ruling R.6.9 (F9) — "Preview as client" for ads: what the brand sees of a batch, read only. The content is the portal's own
 * payload (the server builds it with the portal's own builders); this draws it the way the portal does: the batch's name and message,
 * one block per creator with its ads, and for the ad picked the video, the script and the two answers the brand can give (shown,
 * not working here). The brand's unsent decisions are never in it. A full-screen dialog, so the page under it keeps its state.
 *
 * `read` makes the one request (a sent batch, or the creators ticked in the Send dialog); nothing is asked for until it opens. The
 * video's link goes on the element by script and is never in the markup.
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
    if (picked.value?.id === card.id && video.value !== null) setMediaSrc(video.value, link.url)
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
          <h2 class="cap__h" data-test="client-ad-preview-name">
            {{ batch.name || t('app.editing.client.send.name') }}
          </h2>
          <p class="cap__muted" data-test="client-ad-preview-counts">
            {{
              [batch.from.name, t('app.editing.client.count.ads', { count: adCount }, adCount)]
                .filter(Boolean)
                .join(' · ')
            }}
          </p>
          <blockquote v-if="batch.note" class="cap__note" data-test="client-ad-preview-note">
            {{ batch.note }}
          </blockquote>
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
            <h3 class="cap__h3">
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
                <SignedThumb :url="i.thumbnail_url" />
                <span class="cap__cardname">{{ i.label }}</span>
                <span class="cap__muted">{{
                  [`V${i.version.number ?? 1}`, formatLength(i.version.duration_ms)]
                    .filter(Boolean)
                    .join(' · ')
                }}</span>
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
.cap__note {
  margin: 12px 0 0;
  padding: 12px 14px;
  border-radius: 10px;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
  background: rgba(var(--v-theme-info), 0.1);
}
.cap__cards {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(150px, 170px));
  gap: 12px;
}
.cap__card {
  display: flex;
  flex-direction: column;
  gap: 4px;
  padding: 8px;
  text-align: start;
  cursor: pointer;
  color: inherit;
}
.cap__cardname {
  font-size: 13px;
  font-weight: 600;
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
