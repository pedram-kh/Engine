<script setup lang="ts">
/**
 * PL-8 Stage 2 Session B (2a, 2b) — the "Client batches" card on the wave's Deliverables page: "Send to client" and each batch
 * the agency sent for this wave, with its state, its counts and the newer-version line. A batch opens its own page (the batch view
 * with the brand's feedback). Drawn only while `features.client_ad_review` is on: the page puts it in a zero-or-one list.
 */
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import type { EditingDeliverables } from '@catalyst/api-client'

import AgencyStatusPill from '@/modules/agency/components/AgencyStatusPill.vue'
import SendToClientDialog from '@/modules/editing/components/SendToClientDialog.vue'
import {
  clientReviewApi,
  type ClientBatch,
  type ClientBatchRow,
} from '@/modules/editing/api/clientReview.api'
import {
  batchStatus,
  CLIENT_BATCH_TONES,
  countingItems,
  countWords,
  decisionCounts,
} from '@/modules/editing/clientBatchView'

const props = defineProps<{
  agencyId: string
  brandId: string
  waveId: string
  data: EditingDeliverables
  canSend: boolean
}>()

const { t } = useI18n()
const router = useRouter()

const rows = ref<ClientBatchRow[]>([])
const details = ref<Record<string, ClientBatch>>({})
const state = ref<'loading' | 'ready' | 'error'>('loading')

async function load(): Promise<void> {
  state.value = 'loading'
  try {
    const list = await clientReviewApi.batches(props.agencyId, props.waveId)
    rows.value = list.batches
    const out: Record<string, ClientBatch> = {}
    for (const b of list.batches) out[b.id] = await clientReviewApi.batch(props.agencyId, b.id)
    details.value = out
    state.value = 'ready'
  } catch {
    state.value = 'error'
  }
}

function newer(b: ClientBatch): number {
  return countingItems(b).filter((i) => i.newer_version).length
}

async function sent(batch: ClientBatch): Promise<void> {
  await load()
  await router.push({
    name: 'waves.client-batch',
    params: { ulid: props.brandId, waveUlid: props.waveId, batchUlid: batch.id },
  })
}

onMounted(load)
</script>

<template>
  <div class="editing-surface cbr" data-test="client-batches">
    <h2 class="cbr__h2">{{ t('app.editing.client.rail.title') }}</h2>
    <SendToClientDialog
      :agency-id="agencyId"
      :wave-id="waveId"
      :data="data"
      :batches="rows"
      :can-send="canSend"
      @sent="sent"
    />
    <v-skeleton-loader v-if="state === 'loading'" type="list-item-two-line" class="mt-2" />
    <p
      v-else-if="state === 'error'"
      class="text-body-2 mt-2 mb-0"
      role="alert"
      data-test="client-batches-error"
    >
      {{ t('app.editing.errors.load') }}
      <v-btn variant="text" size="small" class="text-none" @click="load">{{
        t('app.editing.tryAgain')
      }}</v-btn>
    </p>
    <p
      v-else-if="rows.length === 0"
      class="text-body-2 editing-text-secondary mt-2 mb-0"
      data-test="client-batches-empty"
    >
      {{ t('app.editing.client.rail.empty') }}
    </p>
    <ul v-else class="cbr__list">
      <li v-for="b in rows" :key="b.id">
        <router-link
          class="cbr__row"
          :to="{
            name: 'waves.client-batch',
            params: { ulid: brandId, waveUlid: waveId, batchUlid: b.id },
          }"
          :data-test="`client-batch-${b.id}`"
        >
          <span class="cbr__name">{{ b.name }}</span>
          <template v-for="d in details[b.id] ? [details[b.id]!] : []" :key="d.id">
            <AgencyStatusPill
              :tone="CLIENT_BATCH_TONES[batchStatus(d)]"
              :label="t(`app.editing.client.status.${batchStatus(d)}`, { n: d.send_count })"
            />
            <span
              class="text-caption editing-text-secondary cbr__counts"
              :data-test="`client-batch-counts-${b.id}`"
              >{{
                t(
                  'app.editing.client.rail.counts',
                  countWords(t, {
                    total: decisionCounts(d).total,
                    approved: decisionCounts(d).approved,
                    changes: decisionCounts(d).changes,
                  }),
                )
              }}</span
            >
            <span
              v-for="n in newer(d) > 0 ? [newer(d)] : []"
              :key="n"
              class="text-caption cbr__newer"
              :data-test="`client-batch-newer-${b.id}`"
              >{{ t('app.editing.client.rail.newer', { count: n }, n) }}</span
            >
          </template>
        </router-link>
      </li>
    </ul>
  </div>
</template>

<style scoped>
/* The card and heading of the "This wave" card, as the rail's own rules: it is slotted in from the page, so DeliverablesView's scoped
   rules never reach it (the walk stack's 1600 px shot showed it without padding). */
.cbr {
  padding: 20px 24px;
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.cbr__h2 {
  margin: 0;
  font-size: 15px;
  font-weight: 600;
  line-height: 20px;
}
.cbr__list {
  list-style: none;
  padding: 0;
  margin: 12px 0 0;
  display: grid;
  gap: 8px;
}
.cbr__row {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 8px;
  align-items: center;
  padding: 10px 12px;
  border-radius: 8px;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
  color: inherit;
  text-decoration: none;
}
.cbr__row:hover {
  background: rgba(var(--v-theme-on-surface), 0.04);
}
.cbr__name {
  font-weight: 600;
  flex: 1 1 100%;
}
.cbr__counts {
  flex: 1 1 100%;
}
.cbr__newer {
  color: rgb(var(--v-theme-warning));
}
</style>
