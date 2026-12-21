<script setup lang="ts">
/**
 * PL-8 Stage 2 Session B (2a) — "Send to client" on the wave's Deliverables page (frame 07, `209:9858`, without the parts the plan
 * leaves out: the reviewers list and its e-mails (R1: the brand's portal people are the reviewers), the link settings other than
 * downloads, the expiry and the copy link). A batch name, the creators whose ads are all approved (a creator
 * already with the client in another live batch is shown disabled with that batch's name), "Allow downloads of approved ads" (on)
 * and the optional message (RQ4: shown at the top of the batch in the portal, never in a mail).
 *
 * Admin and manager send; staff see the button disabled with a line (the API refuses them anyway: 404).
 *
 * Walk rulings of 2026-12-12: "Preview as client" once a creator is ticked (R.6.9; nothing is sent or saved by it); and when every
 * approved job is already in a batch the button is disabled with that line, instead of a dialog that cannot send (R.6.5 d).
 * Staging walk B9: the same when no job has all its ads approved yet.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { EditingDeliverables } from '@catalyst/api-client'

import {
  clientReviewApi,
  type ClientBatch,
  type ClientBatchDraft,
  type ClientPreview,
} from '@/modules/editing/api/clientReview.api'
import ClientAdPreview from '@/modules/editing/components/ClientAdPreview.vue'
import { editingErrorKey } from '@/modules/editing/editingErrors'

const props = defineProps<{
  agencyId: string
  waveId: string
  data: EditingDeliverables
  /** job id → the name of the live batch that already holds it; null while that is not known yet. */
  heldBy: Record<string, string> | null
  canSend: boolean
}>()
const emit = defineEmits<{ sent: [batch: ClientBatch] }>()

const { t } = useI18n()

const open = ref(false)
const name = ref('')
const picked = ref<string[]>([])
const downloads = ref(true)
const note = ref('')
const sending = ref(false)
const failure = ref<string | null>(null)
const previewOpen = ref(false)
const held = computed<Record<string, string>>(() => props.heldBy ?? {})

interface Choice {
  id: string
  creator: string
  market: string | null
  ads: number
  ready: boolean
}

const choices = computed<Choice[]>(() =>
  props.data.creators.flatMap((g) =>
    g.jobs.map((j) => {
      const ads = j.ads.filter((a) => a.state !== 'retired')
      return {
        id: j.id,
        creator: g.creator.name ?? t('app.editing.creatorGone'),
        market: g.creator.market?.code ?? null,
        ads: ads.length,
        ready:
          ads.length > 0 && ads.every((a) => a.state === 'approved' && a.current_version !== null),
      }
    }),
  ),
)
const ready = computed(() => choices.value.filter((c) => c.ready && held.value[c.id] === undefined))
/** R.6.5 d: there are approved jobs, and every one of them is in a batch. */
const allHeld = computed(
  () => props.heldBy !== null && ready.value.length === 0 && choices.value.some((c) => c.ready),
)
/** Staging walk B9: nothing on the page is fully approved, so the dialog would open with nothing to tick. */
const noneReady = computed(() => !choices.value.some((c) => c.ready))
const adCount = computed(() =>
  choices.value.filter((c) => picked.value.includes(c.id)).reduce((n, c) => n + c.ads, 0),
)
const canSubmit = computed(
  () => name.value.trim() !== '' && picked.value.length > 0 && !sending.value,
)

watch(open, (v) => {
  if (!v) return
  failure.value = null
  name.value = ''
  note.value = ''
  downloads.value = true
  picked.value = ready.value.map((c) => c.id)
})

// Opened before the batches were read: what turns out to be in a batch is unticked.
watch(held, (h) => {
  picked.value = picked.value.filter((id) => h[id] === undefined)
})

function draft(): ClientBatchDraft {
  return {
    name: name.value.trim(),
    jobs: picked.value,
    downloads_enabled: downloads.value,
    note: note.value.trim() === '' ? null : note.value,
  }
}

function readPreview(): Promise<ClientPreview> {
  return clientReviewApi.previewNew(props.agencyId, props.waveId, draft())
}

async function send(): Promise<void> {
  if (!canSubmit.value) return
  sending.value = true
  failure.value = null
  try {
    const batch = await clientReviewApi.send(props.agencyId, props.waveId, draft())
    open.value = false
    emit('sent', batch)
  } catch (e) {
    failure.value = t(editingErrorKey(e))
  } finally {
    sending.value = false
  }
}
</script>

<template>
  <div class="stc" data-test="send-to-client">
    <v-btn
      color="primary"
      variant="flat"
      class="text-none"
      block
      prepend-icon="mdi-send-outline"
      :disabled="!canSend || noneReady || allHeld"
      data-test="send-to-client-open"
      @click="open = true"
    >
      {{ t('app.editing.client.send.open') }}
    </v-btn>
    <p
      v-if="!canSend"
      class="text-caption editing-text-secondary mt-1 mb-0"
      data-test="send-to-client-staff"
    >
      {{ t('app.editing.client.send.staffLine') }}
    </p>
    <p
      v-else-if="allHeld"
      class="text-caption editing-text-secondary mt-1 mb-0"
      data-test="send-to-client-all-held"
    >
      {{ t('app.editing.client.send.allHeld') }}
    </p>

    <p
      v-else-if="noneReady"
      class="text-caption editing-text-secondary mt-1 mb-0"
      data-test="send-to-client-none-ready"
    >
      {{ t('app.editing.client.send.noneReady') }}
    </p>

    <v-dialog v-model="open" max-width="560" scrollable>
      <v-card data-test="send-to-client-dialog">
        <v-card-title class="text-h6 pa-4 pb-1">{{
          t('app.editing.client.send.title')
        }}</v-card-title>
        <v-card-subtitle class="px-4 text-wrap">{{
          t('app.editing.client.send.sub')
        }}</v-card-subtitle>
        <v-card-text class="pa-4">
          <v-text-field
            v-model="name"
            :label="t('app.editing.client.send.name')"
            :placeholder="t('app.editing.client.send.namePlaceholder')"
            maxlength="200"
            density="comfortable"
            variant="outlined"
            data-test="send-to-client-name"
          />

          <p class="stc__label">{{ t('app.editing.client.send.creators') }}</p>
          <p
            v-if="choices.length === 0"
            class="text-body-2 editing-text-secondary"
            data-test="send-to-client-none"
          >
            {{ t('app.editing.client.send.noCreators') }}
          </p>
          <ul v-else class="stc__list">
            <li v-for="c in choices" :key="c.id" :data-test="`send-to-client-job-${c.id}`">
              <v-checkbox
                v-model="picked"
                :value="c.id"
                :disabled="!c.ready || held[c.id] !== undefined"
                density="compact"
                hide-details
              >
                <template #label>
                  <span class="stc__who">
                    <span>{{ c.creator }}</span>
                    <span v-if="c.market" class="stc__market">{{ c.market }}</span>
                    <span class="text-caption editing-text-secondary">{{
                      t('app.editing.client.send.adCount', { count: c.ads }, c.ads)
                    }}</span>
                  </span>
                </template>
              </v-checkbox>
              <p
                v-if="held[c.id] !== undefined"
                class="stc__why text-caption editing-text-secondary"
                :data-test="`send-to-client-held-${c.id}`"
              >
                {{ t('app.editing.client.send.inBatch', { batch: held[c.id] }) }}
              </p>
              <p v-else-if="!c.ready" class="stc__why text-caption editing-text-secondary">
                {{ t('app.editing.client.send.notApproved') }}
              </p>
            </li>
          </ul>

          <v-switch
            v-model="downloads"
            color="primary"
            density="compact"
            hide-details
            inset
            :label="t('app.editing.client.send.downloads')"
            data-test="send-to-client-downloads"
          />
          <p class="text-caption editing-text-secondary mt-0 mb-3">
            {{ t('app.editing.client.send.downloadsHint') }}
          </p>

          <v-textarea
            v-model="note"
            :label="t('app.editing.client.send.note')"
            :hint="t('app.editing.client.send.noteHint')"
            persistent-hint
            rows="3"
            auto-grow
            maxlength="10000"
            variant="outlined"
            data-test="send-to-client-note"
          />
          <p
            v-if="failure"
            class="text-error text-body-2 mt-3 mb-0"
            role="alert"
            data-test="send-to-client-error"
          >
            {{ failure }}
          </p>
        </v-card-text>
        <v-card-actions class="pa-4 pt-0">
          <span class="text-caption editing-text-secondary" data-test="send-to-client-summary">{{
            t('app.editing.client.send.summary', { count: adCount }, adCount)
          }}</span>
          <v-spacer />
          <v-btn
            variant="text"
            class="text-none"
            prepend-icon="mdi-eye-outline"
            :disabled="picked.length === 0"
            data-test="send-to-client-preview"
            @click="previewOpen = true"
            >{{ t('app.clientShare.preview.button') }}</v-btn
          >
          <v-btn variant="text" class="text-none" @click="open = false">{{
            t('app.editing.client.cancel')
          }}</v-btn>
          <v-btn
            color="primary"
            variant="flat"
            class="text-none"
            :disabled="!canSubmit"
            :loading="sending"
            data-test="send-to-client-send"
            @click="send"
          >
            {{ t('app.editing.client.send.send') }}
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
    <ClientAdPreview
      v-if="previewOpen"
      v-model="previewOpen"
      :agency-id="agencyId"
      :read="readPreview"
    />
  </div>
</template>

<style scoped>
.stc__label {
  font-size: 13px;
  font-weight: 600;
  margin: 4px 0 4px;
}
.stc__list {
  list-style: none;
  padding: 0;
  margin: 0 0 12px;
}
.stc__who {
  display: inline-flex;
  gap: 8px;
  align-items: baseline;
  flex-wrap: wrap;
}
.stc__market {
  font-size: 11px;
  font-weight: 600;
  padding: 0 6px;
  border-radius: 4px;
  background: rgba(var(--v-theme-on-surface), 0.08);
}
.stc__why {
  margin: -6px 0 4px 40px;
}
</style>
