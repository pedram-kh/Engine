<script setup lang="ts">
/**
 * PL-8 Session B (k, frame 17) — after Submit: "Thanks <first name> — feedback sent", the counts, "What happens next" WITHOUT dates (plan
 * §7), "View my comments" and "Download <n> approved ads" when downloads are allowed. Left out of frame 17 (plan Q6): the copy of the
 * feedback by mail and the person's address. Downloads go one after another with a visible progress line (R7); each signed link is
 * used once and never written into the page.
 */
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import '@/styles/ads.css'
import { adsApi, type AdCard } from '@/api/adsApi'
import { firstName } from '@/ads/adFormat'
import { adsErrorKey, openDownload } from '@/ads/portalPlayerApi'
import { lastSubmission } from '@/ads/submitted'
import { useAdBatch } from '@/ads/useAdBatch'
import PortalShell from '@/components/PortalShell.vue'
import { session } from '@/stores/session'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const key = String(route.params['key'])
const batch = String(route.params['batch'])
const { overview, state, load } = useAdBatch(key, batch)

const cards = ref<AdCard[]>([])
const progress = ref<{ done: number; total: number } | null>(null)
const failure = ref<string | null>(null)

const submission = computed(() =>
  lastSubmission.batch === batch ? lastSubmission.submission : null,
)
const sent = computed(() => cards.value.filter((c) => c.in_sending))
const approved = computed(
  () =>
    submission.value?.counts.approved ?? sent.value.filter((c) => c.decision === 'approved').length,
)
const changes = computed(
  () =>
    submission.value?.counts.changes_requested ??
    sent.value.filter((c) => c.decision === 'changes_requested').length,
)
const comments = computed(() => submission.value?.counts.comments ?? null)
const downloadable = computed(() => cards.value.filter((c) => c.downloadable))
const agency = computed(() => overview.value?.batch.from.name ?? t('ads.yourAgency'))
const name = computed(() => firstName(session.person?.name))

async function loadAll(): Promise<void> {
  await load()
  const o = overview.value
  if (o === null) return
  if (!o.submitted) {
    // Nothing sent yet for this sending: the batch itself is the page to be on.
    await router.replace({ name: 'ads-batch', params: { key, batch } })
    return
  }
  const folders = await Promise.all(
    o.creators.map((c) => adsApi.folder(batch, c.id).catch(() => null)),
  )
  cards.value = folders.flatMap((f) => f?.items ?? [])
}

const wait = (ms: number): Promise<void> => new Promise((r) => window.setTimeout(r, ms))

async function downloadAll(): Promise<void> {
  const list = downloadable.value
  failure.value = null
  progress.value = { done: 0, total: list.length }
  for (const c of list) {
    try {
      openDownload((await adsApi.download(c.id)).url)
    } catch (e) {
      failure.value = adsErrorKey(e)
      break
    }
    progress.value = { done: progress.value.done + 1, total: list.length }
    await wait(1200)
  }
}

onMounted(loadAll)
</script>

<template>
  <PortalShell>
    <v-skeleton-loader
      v-if="state === 'loading'"
      type="heading, paragraph"
      data-test="ads-sent-loading"
    />
    <section
      v-else-if="state !== 'ready' || overview === null"
      class="portal-empty"
      data-test="ads-sent-error"
    >
      <p class="text-subtitle-1 mb-2">{{ t('ads.errors.generic') }}</p>
      <v-btn variant="outlined" class="text-none" @click="loadAll">{{ t('ads.retry') }}</v-btn>
    </section>
    <section v-else class="sent" data-test="ads-sent">
      <span class="sent__tick" aria-hidden="true"><v-icon icon="mdi-check" /></span>
      <h1 class="sent__title" data-test="ads-sent-title">
        {{ name ? t('ads.sent.title', { name }) : t('ads.sent.titleNoName') }}
      </h1>
      <p class="sent__sub">{{ t('ads.sent.sub', { agency }) }}</p>
      <div class="sent__pills" data-test="ads-sent-counts">
        <span class="ads-pill ads-pill--ok">{{
          t('ads.count.approved', { count: approved }, approved)
        }}</span>
        <span class="ads-pill ads-pill--warn">{{
          t('ads.count.changes', { count: changes }, changes)
        }}</span>
        <span v-if="comments !== null" class="ads-pill">{{
          t('ads.count.comments', { count: comments }, comments)
        }}</span>
      </div>
      <div class="ads-card sent__next" data-test="ads-sent-next">
        <h2>{{ t('ads.sent.nextTitle') }}</h2>
        <ol>
          <li class="sent__step sent__step--done">
            <strong>{{ t('ads.sent.step1') }}</strong
            ><span>{{ t('ads.sent.step1Body', { agency }) }}</span>
          </li>
          <li class="sent__step">
            <strong>{{ t('ads.sent.step2', { agency }) }}</strong
            ><span>{{ t('ads.sent.step2Body') }}</span>
          </li>
          <li v-if="changes > 0" class="sent__step">
            <strong>{{ t('ads.sent.step3') }}</strong
            ><span>{{ t('ads.sent.step3Body') }}</span>
          </li>
          <li class="sent__step">
            <strong>{{ t('ads.sent.step4') }}</strong
            ><span>{{ t('ads.sent.step4Body') }}</span>
          </li>
        </ol>
      </div>
      <div class="sent__actions">
        <v-btn
          variant="outlined"
          class="text-none"
          prepend-icon="mdi-comment-outline"
          :to="{ name: 'ads-batch', params: { key, batch } }"
          data-test="ads-sent-comments"
          >{{ t('ads.sent.viewComments') }}</v-btn
        >
        <v-btn
          v-for="n in downloadable.length > 0 ? [downloadable.length] : []"
          :key="n"
          variant="outlined"
          class="text-none"
          prepend-icon="mdi-download"
          :disabled="progress !== null && progress.done < progress.total"
          data-test="ads-sent-download"
          @click="downloadAll"
          >{{ t('ads.sent.download', { count: n }, n) }}</v-btn
        >
      </div>
      <p v-if="progress" class="sent__progress" role="status" data-test="ads-sent-progress">
        {{
          progress.done < progress.total
            ? t('ads.sent.downloading', { n: progress.done + 1, total: progress.total })
            : t('ads.sent.downloaded', { count: progress.total }, progress.total)
        }}
      </p>
      <p v-if="failure" class="text-error text-body-2" role="alert" data-test="ads-sent-failure">
        {{ t(failure) }}
      </p>
    </section>
  </PortalShell>
</template>

<style scoped>
.sent {
  max-width: 480px;
  margin: 48px auto 0;
}
.sent__tick {
  display: grid;
  place-items: center;
  width: 42px;
  height: 42px;
  border-radius: 50%;
  background: rgba(var(--v-theme-success), 0.18);
  color: rgb(var(--v-theme-success));
}
.sent__title {
  margin: 18px 0 4px;
  font-size: 24px;
  font-weight: 500;
}
.sent__sub {
  margin: 0 0 12px;
  font-size: 13px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.sent__pills {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
.sent__next {
  margin-top: 20px;
  padding: 18px 20px;
}
.sent__next h2 {
  margin: 0 0 12px;
  font-size: 14px;
  font-weight: 500;
}
.sent__next ol {
  display: flex;
  flex-direction: column;
  gap: 14px;
  margin: 0;
  padding-left: 20px;
}
.sent__step {
  font-size: 13px;
}
.sent__step strong {
  display: block;
  font-weight: 500;
}
.sent__step span {
  font-size: 12px;
  color: rgb(var(--v-theme-text-tertiary));
}
.sent__step--done::marker {
  color: rgb(var(--v-theme-success));
}
.sent__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  margin-top: 20px;
}
.sent__progress {
  margin-top: 10px;
  font-size: 13px;
}
</style>
