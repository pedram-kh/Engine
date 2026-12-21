<script setup lang="ts">
/**
 * PL-8 Session B (h, frames 12 and 16) — one batch: its name, wave and counts, the agency's note at the top (RQ4), a folder card per
 * creator (name, market, ads, how many are reviewed), the hint, and the footer with progress and Submit. Retired ads are not here and
 * not counted (R.5.14: the server leaves them out).
 *
 * Walk rulings of 2026-12-12: a batch with ONE creator opens that creator's ads directly (R.6.13; the folder page then carries the
 * note and the downloads); "Download N approved ads" once the feedback is sent and downloads are on (R.6.15).
 */
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import '@/styles/ads.css'
import AdsFooter from '@/ads/AdsFooter.vue'
import ApprovedDownloads from '@/ads/ApprovedDownloads.vue'
import { useAdBatch } from '@/ads/useAdBatch'
import PortalShell from '@/components/PortalShell.vue'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const key = String(route.params['key'])
const batch = String(route.params['batch'])
const { overview, state, load, submit, submitting, submitError } = useAdBatch(key, batch)

const agency = computed(() => overview.value?.batch.from.name ?? t('ads.yourAgency'))

function folder(id: string): void {
  void router.push({ name: 'ads-folder', params: { key, batch, creator: id } })
}
/** Kept on the loading state until the one creator's page is open, so the folder grid never flashes. */
const opening = ref(true)
async function start(): Promise<void> {
  opening.value = true
  await load()
  const only = overview.value?.creators
  if (state.value === 'ready' && only?.length === 1 && only[0] !== undefined) {
    await router.replace({ name: 'ads-folder', params: { key, batch, creator: only[0].id } })
    return
  }
  opening.value = false
}
onMounted(start)
</script>

<template>
  <PortalShell>
    <v-skeleton-loader
      v-if="state === 'loading' || opening"
      type="heading, card@3"
      data-test="ads-batch-loading"
    />
    <section v-else-if="state === 'gone'" class="portal-empty" data-test="ads-batch-gone">
      <p class="text-subtitle-1 mb-2">{{ t('ads.errors.gone') }}</p>
      <v-btn
        variant="outlined"
        class="text-none"
        :to="{ name: 'ads', params: { key }, query: { all: '1' } }"
        >{{ t('ads.backToAds') }}</v-btn
      >
    </section>
    <section
      v-else-if="state === 'error' || overview === null"
      class="portal-empty"
      data-test="ads-batch-error"
    >
      <p class="text-subtitle-1 mb-2">{{ t('ads.errors.generic') }}</p>
      <v-btn variant="outlined" class="text-none" @click="start">{{ t('ads.retry') }}</v-btn>
    </section>
    <template v-else>
      <router-link
        class="ads-back"
        :to="{ name: 'ads', params: { key }, query: { all: '1' } }"
        data-test="ads-batch-all"
        >{{ t('ads.allAds') }}</router-link
      >
      <div class="ads-head">
        <h1 data-test="ads-batch-title">{{ overview.batch.name }}</h1>
        <p data-test="ads-batch-sub">
          <template v-if="overview.batch.wave.name">{{ overview.batch.wave.name }} · </template
          >{{
            t('ads.batch.sub', {
              ads: t('ads.count.ads', overview.counts.items),
              creators: t('ads.count.creators', overview.creators.length),
              agency,
            })
          }}
        </p>
      </div>
      <div v-if="overview.batch.note" class="ads-note" data-test="ads-batch-note">
        <v-icon icon="mdi-message-text-outline" size="18" aria-hidden="true" />
        <span>{{ overview.batch.note }}</span>
      </div>
      <ApprovedDownloads :ads="overview.downloads" />
      <p
        v-if="overview.creators.length === 0"
        class="ads-empty text-body-2"
        data-test="ads-batch-empty"
      >
        {{ t('ads.batch.empty') }}
      </p>
      <div v-else class="ads-grid" data-test="ads-folders">
        <button
          v-for="c in overview.creators"
          :key="c.id"
          type="button"
          class="ads-card ads-folder"
          :data-test="`ads-folder-${c.id}`"
          @click="folder(c.id)"
        >
          <span class="ads-folder__pic" aria-hidden="true"
            ><v-icon icon="mdi-folder-play-outline" size="40"
          /></span>
          <span class="ads-folder__row">
            <span class="ads-folder__name">{{ c.name ?? t('ads.creatorGone') }}</span>
            <span v-if="c.market" class="ads-folder__market">{{ c.market.code }}</span>
          </span>
          <span class="ads-folder__count">{{
            t('ads.count.ads', { count: c.item_count }, c.item_count)
          }}</span>
          <span
            class="ads-pill"
            :class="{ 'ads-pill--ok': c.decided_count === c.item_count && c.item_count > 0 }"
            :data-test="`ads-folder-state-${c.id}`"
            >{{
              c.decided_count === 0
                ? t('ads.decision.none')
                : t('ads.batch.folderReviewed', { n: c.decided_count, total: c.item_count })
            }}</span
          >
          <span
            v-if="(c.unread_replies ?? 0) > 0"
            class="ads-pill ads-pill--new"
            :data-test="`ads-folder-replies-${c.id}`"
            >{{ t('ads.newReply') }}</span
          >
        </button>
      </div>
      <p class="ads-hint">
        <v-icon icon="mdi-comment-outline" size="18" aria-hidden="true" />{{ t('ads.batch.hint') }}
      </p>
      <AdsFooter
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
.ads-folder {
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 6px;
  padding: 8px 8px 14px;
  text-align: left;
  cursor: pointer;
  color: inherit;
  font: inherit;
}
.ads-folder__pic {
  display: grid;
  place-items: center;
  aspect-ratio: 16 / 10;
  border-radius: 8px;
  background: rgba(var(--v-theme-primary), 0.1);
  color: rgb(var(--v-theme-primary));
}
.ads-folder__row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 4px 6px 0;
}
.ads-folder__name {
  font-size: 14px;
  font-weight: 500;
}
.ads-folder__market {
  padding: 1px 6px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 5px;
  font-size: 11px;
  font-weight: 600;
}
.ads-folder__count {
  padding: 0 6px;
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.ads-folder .ads-pill {
  align-self: flex-start;
  margin-left: 6px;
}
</style>
