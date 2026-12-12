<script setup lang="ts">
/**
 * PL-8 Session B (g) — the Ads tab: the batches the agency sent to this brand (one batch opens directly, unless the person came back
 * here on purpose with `?all=1`), and the Library (m). Only reachable while the waves read says `X-Portal-Ads: review` (the router).
 *
 * Walk rulings of 2026-12-12: each batch says where it stands, the ones to review first (R.6.10, the server's order); two tabs, Batches
 * and Library (`?tab=library`), each read only when it is opened (R.6.16).
 */
import { formatDate } from '@catalyst/client-view'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import '@/styles/ads.css'
import { adsApi, type AdBatchRow, type AdBatchStatus } from '@/api/adsApi'
import AdLibrarySection from '@/ads/AdLibrarySection.vue'
import PortalShell from '@/components/PortalShell.vue'

const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const key = String(route.params['key'])
const rows = ref<AdBatchRow[]>([])
const state = ref<'loading' | 'ready' | 'error'>('loading')
const tab = computed(() => (route.query['tab'] === 'library' ? 'library' : 'batches'))
const PILLS: Readonly<Record<AdBatchStatus, string>> = {
  to_review: 'ads-pill--warn',
  new_version: 'ads-pill--warn',
  feedback_sent: '',
  approved: 'ads-pill--ok',
}
const WORDS: Readonly<Record<AdBatchStatus, string>> = {
  to_review: 'ads.status.to_review',
  new_version: 'ads.status.new_version',
  feedback_sent: 'ads.status.feedback_sent',
  approved: 'ads.status.approved',
}

async function pick(next: unknown): Promise<void> {
  if (next === tab.value) return
  await router.replace({
    name: 'ads',
    params: { key },
    query: next === 'library' ? { tab: 'library' } : { all: '1' },
  })
  if (next !== 'library' && rows.value.length === 0) await load()
}

async function load(): Promise<void> {
  state.value = 'loading'
  try {
    rows.value = (await adsApi.batches()).batches
    const only = rows.value[0]
    if (rows.value.length === 1 && only !== undefined && route.query['all'] === undefined) {
      await router.replace({ name: 'ads-batch', params: { key, batch: only.id } })
      return
    }
    state.value = 'ready'
  } catch {
    state.value = 'error'
  }
}
function open(id: string): void {
  void router.push({ name: 'ads-batch', params: { key, batch: id } })
}
onMounted(() => {
  if (tab.value === 'batches') void load()
})
</script>

<template>
  <PortalShell>
    <div class="ads-head">
      <h1 data-test="ads-heading">{{ t('ads.list.title') }}</h1>
      <p>{{ t('ads.list.sub') }}</p>
    </div>
    <v-tabs
      :model-value="tab"
      density="compact"
      class="ads-tabs"
      data-test="ads-tabs"
      @update:model-value="pick"
    >
      <v-tab value="batches" class="text-none" data-test="ads-tab-batches">{{
        t('ads.tabs.batches')
      }}</v-tab>
      <v-tab value="library" class="text-none" data-test="ads-tab-library">{{
        t('ads.library.title')
      }}</v-tab>
    </v-tabs>
    <AdLibrarySection v-if="tab === 'library'" />
    <v-skeleton-loader
      v-else-if="state === 'loading'"
      type="list-item-two-line@2"
      data-test="ads-loading"
    />
    <section v-else-if="state === 'error'" class="portal-empty" data-test="ads-error">
      <p class="text-subtitle-1 mb-2">{{ t('ads.errors.generic') }}</p>
      <v-btn variant="outlined" class="text-none" data-test="ads-retry" @click="load">{{
        t('ads.retry')
      }}</v-btn>
    </section>
    <template v-else>
      <p v-if="rows.length === 0" class="ads-empty text-body-2" data-test="ads-empty">
        {{ t('ads.list.empty') }}
      </p>
      <div v-else class="ads-list" data-test="ads-batches">
        <article
          v-for="b in rows"
          :key="b.id"
          class="ads-card ads-list__row"
          :data-test="`ads-batch-${b.id}`"
        >
          <div>
            <h2 class="ads-list__name">{{ b.name }}</h2>
            <p class="ads-list__meta">
              <template v-if="b.wave.name">{{ b.wave.name }} · </template
              >{{
                t('ads.list.meta', {
                  ads: t('ads.count.ads', b.item_count),
                  creators: t('ads.count.creators', b.creator_count),
                })
              }}
              ·
              {{ formatDate(b.sent_at, locale) }}
            </p>
            <span
              class="ads-pill ads-list__status"
              :class="PILLS[b.status]"
              :data-test="`ads-batch-status-${b.id}`"
              >{{ t(WORDS[b.status]) }}</span
            >
          </div>
          <v-btn
            color="primary"
            variant="flat"
            class="text-none"
            :data-test="`ads-batch-open-${b.id}`"
            @click="open(b.id)"
            >{{ t('ads.list.open') }}</v-btn
          >
        </article>
      </div>
    </template>
  </PortalShell>
</template>

<style scoped>
.ads-tabs {
  margin-bottom: 20px;
}
.ads-list__status {
  margin-top: 8px;
}
.ads-list {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.ads-list__row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  padding: 16px 20px;
}
.ads-list__name {
  font-size: 16px;
  font-weight: 500;
  margin: 0;
}
.ads-list__meta {
  margin: 2px 0 0;
  font-size: 13px;
  color: rgb(var(--v-theme-on-surface-variant));
}
</style>
