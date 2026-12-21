<script setup lang="ts">
/**
 * PL-8 Stage 2 Session B (2b, 2c) — one client batch, agency side (no frame: built from plan §8 "Batch states" and "Feedback view").
 *
 * The batch: its state, its counts, the message the brand sees, "Allow downloads", Withdraw (only while no Submit exists, R.5.9) and
 * Send again (once the brand answered and a newer version exists). Per creator and ad: what the client has, the brand's decision and
 * the marks: "A newer version exists than the one the client has", R.5.13 "The hook words changed after this was sent", R.5.14
 * "Retired".
 *
 * The feedback: every Submit, newest first, with per ad the brand's decision, the person's name, the time and the note; and "Send to
 * editor" with an optional note per ad. Admin and manager act; staff read. With `features.client_ad_review` off the page leaves for the
 * wave before any request.
 *
 * Walk rulings of 2026-12-12: the steps row on top with the next action lit (R.6.5); both conversations of an ad open on the ad's own
 * page, in the player on the version the brand judged (R.6.2, `ClientBatchAdPage`); "Preview as client" (R.6.9).
 */
import { computed, nextTick, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { formatDateTime } from '@catalyst/api-client'

import { useAgencyStore } from '@/core/stores/useAgencyStore'
import AgencyPageHeader from '@/modules/agency/components/AgencyPageHeader.vue'
import AgencyStatusPill from '@/modules/agency/components/AgencyStatusPill.vue'
import { useAuthStore } from '@/modules/auth/stores/useAuthStore'
import {
  clientReviewApi,
  type ClientBatch,
  type ClientBatchItem,
  type ClientFeedback,
  type ClientFeedbackItem,
  type ClientFeedbackSubmission,
  type ClientPreview,
} from '@/modules/editing/api/clientReview.api'
import {
  batchStatusLabel,
  batchStepLabel,
  batchSteps,
  canSendAgain,
  countWords,
  canWithdraw,
  CLIENT_BATCH_TONES,
  decisionCounts,
  decisionTone,
} from '@/modules/editing/clientBatchView'
import ClientAdPreview from '@/modules/editing/components/ClientAdPreview.vue'
import { editingErrorKey } from '@/modules/editing/editingErrors'
import '@/modules/editing/editing.css'

const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const agencyStore = useAgencyStore()
const authStore = useAuthStore()

const brandUlid = route.params.ulid as string
const waveUlid = route.params.waveUlid as string
const batchUlid = route.params.batchUlid as string

const on = computed(() => authStore.user?.attributes.features?.client_ad_review === true)
const canAct = computed(
  () => agencyStore.currentRole === 'agency_admin' || agencyStore.currentRole === 'agency_manager',
)

const batch = ref<ClientBatch | null>(null)
const feedback = ref<ClientFeedback | null>(null)
const state = ref<'loading' | 'ready' | 'error'>('loading')
const busy = ref<string | null>(null)
const failure = ref<string | null>(null)
const confirmWithdraw = ref(false)
const previewOpen = ref(false)

/** Send to editor: one optional note per ad, keyed by the batch item id. */
const forwardOpen = ref<string | null>(null)
const forwardNotes = reactive<Record<string, string>>({})

function agencyId(): string | null {
  return agencyStore.currentAgencyId
}

async function load(): Promise<void> {
  const a = agencyId()
  if (a === null) return
  state.value = 'loading'
  try {
    const [b, f] = await Promise.all([
      clientReviewApi.batch(a, batchUlid),
      clientReviewApi.feedback(a, batchUlid),
    ])
    batch.value = b
    feedback.value = f
    state.value = 'ready'
  } catch {
    state.value = 'error'
  }
}

interface Group {
  creator: string
  items: ClientBatchItem[]
}
const groups = computed<Group[]>(() => {
  const out: Group[] = []
  for (const i of batch.value?.items ?? []) {
    const name = i.creator.name ?? t('app.editing.creatorGone')
    const g = out.find((x) => x.creator === name)
    if (g === undefined) out.push({ creator: name, items: [i] })
    else g.items.push(i)
  }
  return out
})

const status = computed(() => batch.value?.status ?? null)
const steps = computed(() => (status.value === null ? [] : batchSteps(status.value)))
const counts = computed(() => (batch.value === null ? null : decisionCounts(batch.value)))

function decisionLabel(decision: ClientBatchItem['client_decision']): string {
  return decision === null
    ? t('app.editing.client.decision.none')
    : t(`app.editing.client.decision.${decision}`)
}

function when(iso: string | null): string {
  return iso === null ? '' : formatDateTime(iso, locale.value)
}

async function act(
  key: 'withdraw' | 'again' | 'downloads',
  run: (a: string) => Promise<ClientBatch>,
): Promise<void> {
  const a = agencyId()
  if (a === null) return
  busy.value = key
  failure.value = null
  try {
    batch.value = await run(a)
    feedback.value = await clientReviewApi.feedback(a, batchUlid)
  } catch (e) {
    failure.value = t(editingErrorKey(e))
  } finally {
    busy.value = null
  }
}

async function withdraw(): Promise<void> {
  confirmWithdraw.value = false
  await act('withdraw', (a) => clientReviewApi.withdraw(a, batchUlid))
}
async function sendAgain(): Promise<void> {
  await act('again', (a) => clientReviewApi.sendAgain(a, batchUlid))
}
async function setDownloads(v: boolean | null): Promise<void> {
  const b = batch.value
  if (b === null || v === null) return
  await act('downloads', (a) => clientReviewApi.setDownloads(a, batchUlid, v, b.revision))
}

/** Feedback items of one Submit, grouped by creator. */
function feedbackGroups(
  s: ClientFeedbackSubmission,
): Array<{ creator: string; items: ClientFeedbackItem[] }> {
  const out: Array<{ creator: string; items: ClientFeedbackItem[] }> = []
  for (const i of s.items) {
    const name = i.creator.name ?? t('app.editing.creatorGone')
    const g = out.find((x) => x.creator === name)
    if (g === undefined) out.push({ creator: name, items: [i] })
    else g.items.push(i)
  }
  return out
}

/** An ad of the batch on its own page: the sent version in the player, with the conversation asked for in view. */
function adPage(itemId: string, talk?: 'client' | 'internal') {
  return {
    name: 'waves.client-batch.ad',
    params: { ulid: brandUlid, waveUlid, batchUlid, itemUlid: itemId },
    query: talk === undefined ? {} : { talk },
  }
}

function readPreview(): Promise<ClientPreview> {
  return clientReviewApi.preview(agencyId() ?? '', batchUlid)
}

/** R.X.2: the note boxes open inside the ads' cards, far above the button: go to the first one and put the cursor in it. */
async function openForward(s: ClientFeedbackSubmission): Promise<void> {
  forwardOpen.value = s.id
  await nextTick()
  const first = feedbackGroups(s)
    .flatMap((g) => g.items)
    .find((i) => i.decision === 'changes_requested')
  if (first === undefined) return
  const box = document.querySelector<HTMLTextAreaElement>(
    `[data-test="client-forward-note-${first.item}"] textarea:not([aria-hidden="true"])`,
  )
  if (box === null) return
  box.scrollIntoView?.({ behavior: 'smooth', block: 'center' })
  box.focus({ preventScroll: true })
}

async function sendToEditor(s: ClientFeedbackSubmission): Promise<void> {
  const a = agencyId()
  if (a === null) return
  busy.value = `forward-${s.id}`
  failure.value = null
  const notes: Record<string, string> = {}
  for (const i of s.items) {
    const n = (forwardNotes[i.item] ?? '').trim()
    if (i.decision === 'changes_requested' && n !== '') notes[i.item] = n
  }
  try {
    await clientReviewApi.sendToEditor(a, s.id, notes)
    forwardOpen.value = null
    await load()
  } catch (e) {
    failure.value = t(editingErrorKey(e))
  } finally {
    busy.value = null
  }
}

onMounted(async () => {
  if (!on.value) {
    await router.replace({ name: 'waves.detail', params: { ulid: brandUlid, waveUlid } })
    return
  }
  await load()
})
</script>

<template>
  <div v-if="on" class="agency-page agency-page--snug" data-test="client-batch-page">
    <AgencyPageHeader
      :title="
        batch
          ? t('app.editing.client.batch.pageTitle', { batch: batch.name })
          : t('app.editing.client.batch.title')
      "
      :subtitle="t('app.editing.client.batch.sub')"
      title-test="client-batch-heading"
    >
      <template #leading>
        <v-btn
          icon="mdi-arrow-left"
          variant="text"
          :to="{ name: 'waves.deliverables', params: { ulid: brandUlid, waveUlid } }"
          class="agency-icon-square"
          :aria-label="t('app.editing.client.batch.back')"
          data-test="client-batch-back"
        />
      </template>
    </AgencyPageHeader>

    <v-skeleton-loader
      v-if="state === 'loading'"
      type="card, card"
      class="mt-6"
      data-test="client-batch-loading"
    />
    <div
      v-else-if="state === 'error'"
      class="text-body-2 mt-6"
      role="alert"
      data-test="client-batch-error"
    >
      {{ t('app.editing.errors.load') }}
      <v-btn variant="text" size="small" class="text-none" @click="load">{{
        t('app.editing.tryAgain')
      }}</v-btn>
    </div>

    <ol
      v-if="state === 'ready' && steps.length > 0"
      class="cb__steps mt-4"
      :aria-label="t('app.editing.client.steps.label')"
      data-test="client-batch-steps"
    >
      <li
        v-for="(s, n) in steps"
        :key="s.key"
        class="cb__step"
        :class="{ 'cb__step--done': s.done, 'cb__step--now': s.current }"
        :aria-current="s.current ? 'step' : undefined"
        :data-test="`client-batch-step-${s.key}`"
      >
        <span class="cb__step-dot">
          <v-icon v-if="s.done" icon="mdi-check" size="14" />
          <template v-else>{{ n + 1 }}</template>
        </span>
        {{ batchStepLabel(t, s.key, batch?.send_count ?? 1) }}
      </li>
    </ol>

    <div v-if="state === 'ready' && batch && status && counts" class="cb mt-4">
      <section class="cb__main">
        <div class="editing-surface cb__card" data-test="client-batch-summary">
          <div class="cb__row">
            <AgencyStatusPill
              :tone="CLIENT_BATCH_TONES[status]"
              :label="batchStatusLabel(t, batch)"
              data-test="client-batch-status"
            />
            <span class="text-body-2 editing-text-secondary" data-test="client-batch-counts">{{
              t(
                'app.editing.client.rail.counts',
                countWords(t, {
                  total: counts.total,
                  approved: counts.approved,
                  changes: counts.changes,
                }),
              )
            }}</span>
          </div>
          <p class="text-caption editing-text-secondary mb-0 mt-2" data-test="client-batch-sent">
            <!-- R.X.5: the date of the sending the client has now. -->
            {{
              batch.last_sent_at
                ? t('app.editing.client.batch.sentAgainLine', {
                    when: when(batch.last_sent_at),
                    who: batch.last_sent_by?.name ?? t('app.editing.formerMember'),
                  })
                : t('app.editing.client.batch.sentLine', {
                    when: when(batch.sent_at),
                    who: batch.sent_by?.name ?? t('app.editing.formerMember'),
                  })
            }}
          </p>
          <p
            v-if="batch.state === 'withdrawn'"
            class="text-caption editing-text-secondary mb-0"
            data-test="client-batch-withdrawn"
          >
            {{
              t('app.editing.client.batch.withdrawnLine', {
                when: when(batch.withdrawn_at),
                who: batch.withdrawn_by?.name ?? t('app.editing.formerMember'),
              })
            }}
          </p>
          <div v-if="batch.note" class="cb__note" data-test="client-batch-note">
            <p class="cb__label">{{ t('app.editing.client.batch.note') }}</p>
            <p class="mb-0 cb__pre">{{ batch.note }}</p>
          </div>
          <p
            v-if="failure"
            class="text-error text-body-2 mt-3 mb-0"
            role="alert"
            data-test="client-batch-failure"
          >
            {{ failure }}
          </p>
        </div>

        <div
          v-if="groups.length === 0"
          class="editing-surface cb__card text-body-2 editing-text-secondary"
          data-test="client-batch-empty"
        >
          {{ t('app.editing.client.batch.empty') }}
        </div>
        <section
          v-for="(g, gi) in groups"
          :key="g.creator"
          class="editing-surface cb__card"
          :data-test="`client-batch-creator-${gi}`"
        >
          <h2 class="cb__h2">{{ g.creator }}</h2>
          <ul class="cb__items">
            <li
              v-for="i in g.items"
              :key="i.id"
              class="cb__item"
              :data-test="`client-batch-item-${i.id}`"
            >
              <div class="cb__item-head">
                <span class="cb__item-label">{{ i.label }}</span>
                <span class="text-caption editing-text-secondary">{{
                  t('app.editing.client.batch.version', { n: i.sent_version?.number ?? '—' })
                }}</span>
                <AgencyStatusPill
                  v-if="i.retired"
                  tone="neutral"
                  :label="t('app.editing.client.batch.retired')"
                  :data-test="`client-batch-retired-${i.id}`"
                />
                <AgencyStatusPill
                  v-else
                  :tone="decisionTone(i.client_decision)"
                  :label="decisionLabel(i.client_decision)"
                />
                <v-spacer />
                <v-btn
                  variant="text"
                  size="small"
                  class="text-none px-1"
                  prepend-icon="mdi-play-circle-outline"
                  :to="adPage(i.id)"
                  :aria-label="`${t('app.editing.client.batch.openAd')}: ${g.creator}, ${i.label}`"
                  :data-test="`client-batch-open-${i.id}`"
                  >{{ t('app.editing.client.batch.openAd') }}</v-btn
                >
              </div>
              <p v-if="i.retired" class="cb__mark editing-text-secondary">
                {{ t('app.editing.client.batch.retiredLine') }}
              </p>
              <p
                v-if="i.hook_changed"
                class="cb__mark cb__mark--warn"
                :data-test="`client-batch-hook-changed-${i.id}`"
              >
                <v-icon icon="mdi-alert-outline" size="14" class="mr-1" />{{
                  t('app.editing.client.batch.hookChanged')
                }}
              </p>
              <p
                v-if="i.newer_version && !i.retired"
                class="cb__mark cb__mark--warn"
                :data-test="`client-batch-newer-${i.id}`"
              >
                {{ t('app.editing.client.batch.newer', { n: i.current_version?.number ?? '—' }) }}
              </p>
            </li>
          </ul>
        </section>

        <!-- 2c: the brand's feedback, every Submit newest first. -->
        <h2 class="cb__h1 mt-6" data-test="client-feedback-heading">
          {{ t('app.editing.client.feedback.title') }}
        </h2>
        <p
          v-if="(feedback?.submissions.length ?? 0) === 0"
          class="text-body-2 editing-text-secondary"
          data-test="client-feedback-empty"
        >
          {{ t('app.editing.client.feedback.empty') }}
        </p>
        <section
          v-for="s in feedback?.submissions ?? []"
          :key="s.id"
          class="editing-surface cb__card"
          :data-test="`client-feedback-${s.id}`"
        >
          <div class="cb__row">
            <strong>{{ t('app.editing.client.feedback.sending', { n: s.send_number }) }}</strong>
            <span class="text-body-2 editing-text-secondary">{{
              t('app.editing.client.feedback.by', {
                who: s.by?.name ?? t('app.editing.client.formerClient'),
                when: when(s.submitted_at),
              })
            }}</span>
          </div>
          <p class="text-caption editing-text-secondary mb-2">
            {{
              t(
                'app.editing.client.feedback.counts',
                countWords(t, {
                  approved: s.counts.approved,
                  changes: s.counts.changes_requested,
                  comments: s.counts.comments,
                }),
              )
            }}
          </p>
          <p
            v-if="s.forwarded_at"
            class="text-caption mb-2"
            :data-test="`client-feedback-forwarded-${s.id}`"
          >
            {{
              t('app.editing.client.feedback.forwarded', {
                when: when(s.forwarded_at),
                who: s.forwarded_by?.name ?? t('app.editing.formerMember'),
              })
            }}
          </p>

          <div v-for="g in feedbackGroups(s)" :key="g.creator" class="cb__fgroup">
            <h3 class="cb__h3">{{ g.creator }}</h3>
            <div
              v-for="i in g.items"
              :key="i.item"
              class="cb__fitem"
              :data-test="`client-feedback-item-${i.item}`"
            >
              <div class="cb__item-head">
                <span class="cb__item-label">{{ i.label }}</span>
                <span class="text-caption editing-text-secondary">{{
                  t('app.editing.client.batch.version', { n: i.version_number ?? '—' })
                }}</span>
                <AgencyStatusPill
                  :tone="decisionTone(i.decision)"
                  :label="decisionLabel(i.decision)"
                />
              </div>
              <p v-if="i.by" class="text-caption editing-text-secondary mb-1">
                {{
                  t('app.editing.client.feedback.decidedBy', {
                    who: i.by.name,
                    when: when(s.submitted_at),
                  })
                }}
              </p>
              <p
                v-if="i.note"
                class="cb__pre text-body-2 mb-1"
                :data-test="`client-feedback-note-${i.item}`"
              >
                {{ i.note }}
              </p>
              <div class="cb__links">
                <v-btn
                  variant="text"
                  size="small"
                  class="text-none px-1"
                  prepend-icon="mdi-message-outline"
                  :to="adPage(i.item, 'client')"
                  :data-test="`client-feedback-thread-${i.item}`"
                >
                  {{
                    t(
                      'app.editing.client.feedback.conversation',
                      { count: i.comment_count },
                      i.comment_count,
                    )
                  }}
                </v-btn>
                <v-btn
                  variant="text"
                  size="small"
                  class="text-none px-1"
                  prepend-icon="mdi-lock-outline"
                  :to="adPage(i.item, 'internal')"
                  :data-test="`client-feedback-internal-${i.item}`"
                >
                  {{ t('app.editing.client.feedback.internal') }}
                </v-btn>
              </div>

              <v-textarea
                v-if="forwardOpen === s.id && i.decision === 'changes_requested'"
                v-model="forwardNotes[i.item]"
                :label="t('app.editing.client.feedback.editorNote')"
                rows="2"
                auto-grow
                density="compact"
                variant="outlined"
                hide-details
                maxlength="2000"
                class="mt-2"
                :data-test="`client-forward-note-${i.item}`"
              />
            </div>
          </div>

          <div v-if="canAct && s.can_send_to_editor" class="cb__forward">
            <template v-if="forwardOpen === s.id">
              <p class="text-caption editing-text-secondary mb-2">
                {{ t('app.editing.client.feedback.forwardHint') }}
              </p>
              <v-btn variant="text" class="text-none" @click="forwardOpen = null">{{
                t('app.editing.client.cancel')
              }}</v-btn>
              <v-btn
                color="primary"
                variant="flat"
                class="text-none"
                :loading="busy === `forward-${s.id}`"
                :data-test="`client-forward-send-${s.id}`"
                @click="sendToEditor(s)"
              >
                {{ t('app.editing.client.feedback.forwardSend') }}
              </v-btn>
            </template>
            <v-btn
              v-else
              color="primary"
              variant="flat"
              class="text-none"
              prepend-icon="mdi-send-outline"
              :data-test="`client-forward-open-${s.id}`"
              @click="openForward(s)"
            >
              {{ t('app.editing.client.feedback.forward') }}
            </v-btn>
          </div>
        </section>
      </section>

      <aside class="cb__rail">
        <div class="editing-surface cb__card" data-test="client-batch-actions">
          <v-switch
            :model-value="batch.downloads_enabled"
            color="primary"
            density="compact"
            hide-details
            inset
            :disabled="!canAct || batch.state === 'withdrawn' || busy !== null"
            :label="t('app.editing.client.send.downloads')"
            data-test="client-batch-downloads"
            @update:model-value="setDownloads"
          />
          <v-btn
            v-if="batch.state === 'sent'"
            variant="outlined"
            block
            class="text-none mt-3"
            prepend-icon="mdi-eye-outline"
            data-test="client-batch-preview"
            @click="previewOpen = true"
          >
            {{ t('app.clientShare.preview.button') }}
          </v-btn>
          <v-btn
            v-if="canAct && canSendAgain(batch)"
            color="primary"
            variant="flat"
            block
            class="text-none mt-3"
            :loading="busy === 'again'"
            data-test="client-batch-send-again"
            @click="sendAgain"
          >
            {{ t('app.editing.client.batch.sendAgain') }}
          </v-btn>
          <v-btn
            v-if="canAct && canWithdraw(batch)"
            variant="outlined"
            color="error"
            block
            class="text-none mt-3"
            :loading="busy === 'withdraw'"
            data-test="client-batch-withdraw"
            @click="confirmWithdraw = true"
          >
            {{ t('app.editing.client.batch.withdraw') }}
          </v-btn>
          <p
            v-if="!canAct"
            class="text-caption editing-text-secondary mt-3 mb-0"
            data-test="client-batch-staff"
          >
            {{ t('app.editing.client.batch.staffLine') }}
          </p>
        </div>
      </aside>
    </div>

    <ClientAdPreview
      v-if="previewOpen"
      v-model="previewOpen"
      :agency-id="agencyId() ?? ''"
      :read="readPreview"
    />

    <v-dialog v-model="confirmWithdraw" max-width="440">
      <v-card data-test="client-batch-withdraw-dialog">
        <v-card-title class="text-h6 pa-4">{{
          t('app.editing.client.batch.withdrawTitle')
        }}</v-card-title>
        <v-card-text class="px-4">{{ t('app.editing.client.batch.withdrawBody') }}</v-card-text>
        <v-card-actions class="pa-4">
          <v-spacer />
          <v-btn variant="text" class="text-none" @click="confirmWithdraw = false">{{
            t('app.editing.client.cancel')
          }}</v-btn>
          <v-btn
            color="error"
            variant="flat"
            class="text-none"
            data-test="client-batch-withdraw-confirm"
            @click="withdraw"
          >
            {{ t('app.editing.client.batch.withdraw') }}
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<style scoped>
.cb {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 320px;
  gap: 24px;
  align-items: start;
}
@media (max-width: 960px) {
  .cb {
    grid-template-columns: minmax(0, 1fr);
  }
  .cb__rail {
    order: -1;
  }
}
.cb__main {
  display: grid;
  gap: 16px;
  min-width: 0;
}
.cb__card {
  padding: 16px;
}
.cb__row {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 12px;
  align-items: center;
}
.cb__note {
  margin-top: 12px;
  padding: 12px;
  border-radius: 8px;
  background: rgba(var(--v-theme-on-surface), 0.04);
}
.cb__label {
  font-size: 12px;
  font-weight: 600;
  margin: 0 0 4px;
}
.cb__pre {
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.cb__h1 {
  font-size: 18px;
  font-weight: 600;
  margin: 0;
}
.cb__h2 {
  font-size: 15px;
  font-weight: 600;
  margin: 0 0 8px;
}
.cb__h3 {
  font-size: 14px;
  font-weight: 600;
  margin: 12px 0 6px;
}
.cb__items {
  list-style: none;
  padding: 0;
  margin: 0;
  display: grid;
  gap: 8px;
}
.cb__item,
.cb__fitem {
  padding: 10px 12px;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
  border-radius: 8px;
  margin-bottom: 8px;
}
.cb__item-head {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 10px;
  align-items: center;
}
.cb__item-label {
  font-weight: 600;
}
.cb__mark {
  font-size: 12px;
  margin: 6px 0 0;
}
.cb__mark--warn {
  color: rgb(var(--v-theme-warning));
}
.cb__links {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}
.cb__steps {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
.cb__step {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 6px 14px 6px 6px;
  border-radius: 999px;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
  font-size: 13px;
  color: rgb(var(--v-theme-text-tertiary));
}
.cb__step-dot {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 22px;
  height: 22px;
  border-radius: 50%;
  font-size: 12px;
  font-weight: 600;
  background: rgba(var(--v-theme-on-surface), 0.08);
}
.cb__step--done {
  color: inherit;
}
.cb__step--done .cb__step-dot {
  color: rgb(var(--v-theme-success));
  background: rgba(var(--v-theme-success), 0.16);
}
.cb__step--now {
  color: inherit;
  font-weight: 600;
  border-color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.1);
}
.cb__step--now:not(.cb__step--done) .cb__step-dot {
  color: rgb(var(--v-theme-on-primary));
  background: rgb(var(--v-theme-primary));
}
.cb__forward {
  margin-top: 12px;
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
}
</style>
