<script setup lang="ts">
/**
 * PL-8 Session B (g) — the Ads tab: the batches the agency sent to this brand (one batch opens directly, unless the person came back
 * here on purpose with `?all=1`), and the Library (m). Only reachable while the waves read says `X-Portal-Ads: review` (the router).
 *
 * Walk rulings of 2026-12-12: each batch says where it stands, the ones to review first (R.6.10, the server's order); two tabs, Batches
 * and Library (`?tab=library`), each read only when it is opened (R.6.16).
 *
 * PL-8X walk ruling R.X.12 (K): the batches under three headings with their counts, "To review", "With your agency" and "Approved"; the
 * last two start folded.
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

type GroupKey = 'review' | 'agency' | 'approved'
const GROUP_OF: Readonly<Record<AdBatchStatus, GroupKey>> = {
  to_review: 'review',
  new_version: 'review',
  feedback_sent: 'agency',
  approved: 'approved',
}
const GROUP_WORDS: Readonly<Record<GroupKey, string>> = {
  review: 'ads.list.group.review',
  agency: 'ads.list.group.agency',
  approved: 'ads.list.group.approved',
}
const open = ref<Record<GroupKey, boolean>>({ review: true, agency: false, approved: false })
const groups = computed(() =>
  (['review', 'agency', 'approved'] as const).map((g) => ({
    key: g,
    rows: rows.value.filter((b) => GROUP_OF[b.status] === g),
  })),
)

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
function openBatch(id: string): void {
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
      <div v-else data-test="ads-batches">
        <section
          v-for="g in groups"
          :key="g.key"
          class="ads-group"
          :data-test="`ads-group-${g.key}`"
        >
          <h2 class="ads-group__head">
            <button
              type="button"
              class="ads-group__fold"
              :aria-expanded="open[g.key]"
              :aria-controls="`ads-group-${g.key}`"
              :disabled="g.rows.length === 0"
              :data-test="`ads-group-fold-${g.key}`"
              @click="open[g.key] = !open[g.key]"
            >
              <v-icon :icon="open[g.key] ? 'mdi-chevron-down' : 'mdi-chevron-right'" size="20" />
              {{ t(GROUP_WORDS[g.key]) }}
              <span class="ads-group__n" :data-test="`ads-group-count-${g.key}`">{{
                g.rows.length
              }}</span>
            </button>
          </h2>
          <p
            v-if="g.key === 'review' && g.rows.length === 0"
            class="ads-group__none"
            data-test="ads-group-none"
          >
            {{ t('ads.list.noneToReview') }}
          </p>
          <div v-if="open[g.key] && g.rows.length > 0" :id="`ads-group-${g.key}`" class="ads-list">
            <article
              v-for="b in g.rows"
              :key="b.id"
              class="ads-card ads-list__row"
              :data-test="`ads-batch-${b.id}`"
            >
              <div>
                <h3 class="ads-list__name">{{ b.name }}</h3>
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
                @click="openBatch(b.id)"
                >{{ t('ads.list.open') }}</v-btn
              >
            </article>
          </div>
        </section>
      </div>
    </template>
  </PortalShell>
</template>

<style scoped>
.ads-tabs {
  margin-bottom: 20px;
}
.ads-group + .ads-group {
  margin-top: 20px;
}
.ads-group__head {
  margin: 0 0 8px;
  font-size: 16px;
  font-weight: 500;
}
.ads-group__fold {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 4px 0;
  border: 0;
  background: none;
  color: inherit;
  font: inherit;
  cursor: pointer;
}
.ads-group__fold:disabled {
  cursor: default;
  opacity: 0.6;
}
.ads-group__n {
  min-width: 22px;
  padding: 0 7px;
  border-radius: 999px;
  font-size: 12px;
  line-height: 20px;
  text-align: center;
  background: rgba(var(--v-theme-on-surface), 0.08);
  color: rgb(var(--v-theme-on-surface-variant));
}
.ads-group__none {
  margin: 0;
  font-size: 13px;
  color: rgb(var(--v-theme-on-surface-variant));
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
