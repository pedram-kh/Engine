<script setup lang="ts">
/**
 * PL-7.2 — the deliverables of one wave (frame 05 where it applies), shared by the agency's wave page and the editor's read-only
 * "Deliverables" page. Ads grouped by creator, each with its thumbnail (or the placeholder), its state and its current version; the
 * counts; "Ready for the client" shown as not yet, with the honest reason; Play and Download where this reader may open the job's
 * versions (`can_open`: the team everywhere, an editor on their own job). Nothing here changes anything: there is no button that writes.
 *
 * Left out of frame 05 (later sprints): the agent's line and flags (PL-9), "Send batch to client" and "Preview as client" (PL-8),
 * "Download all" and "Go to open items".
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { RouteLocationRaw } from 'vue-router'
import type {
  EditingDeliverableAd,
  EditingDeliverableJob,
  EditingDeliverables,
} from '@catalyst/api-client'
import { vSignedSrc } from '@catalyst/client-view/player'

import AgencyStatusPill from '@/modules/agency/components/AgencyStatusPill.vue'
import AdThumb from '@/modules/editing/components/AdThumb.vue'
import EditingJobPill from '@/modules/editing/components/EditingJobPill.vue'
import { editingApi } from '@/modules/editing/api/editing.api'
import { editingErrorKey } from '@/modules/editing/editingErrors'
import { AD_STATE_TONES, reviewLineParts, uploadedOfTotal } from '@/modules/editing/adView'
import { followLink } from '@/modules/editing/jobView'
import '@/modules/editing/editing.css'

const props = defineProps<{
  agencyId: string
  data: EditingDeliverables
  /**
   * PL-7.3: where a job's "Review ads" (the agency) or "Revision round" (the editor) leads; null for no link. The page decides, so
   * this view keeps no route of its own.
   */
  jobLink?: (job: EditingDeliverableJob) => { to: RouteLocationRaw; label: string } | null
  /**
   * PL-8 Session B: true only while `features.client_ad_review` is on (the agency's page). Then the two "comes in a later update"
   * lines go (sending is here) and the page's `rail` slot holds the Client batches card. Unset, the view renders as before.
   */
  clientReview?: boolean
}>()

const { t } = useI18n()

const STATES = ['empty', 'uploaded', 'in_review', 'changes_requested', 'approved'] as const

const tally = computed(() => uploadedOfTotal(props.data.counts))

/** PL-7.3: the job's review line ("2 approved · 1 sent back · Round 2") as a zero-or-one list: nothing decided, no node. */
function reviewLines(job: EditingDeliverableJob): string[] {
  const parts = reviewLineParts(job.counts, job.round)
  return parts.length === 0 ? [] : [parts.map((p) => t(p.key, p.values)).join(' · ')]
}
/** The wave's creators (the server's total: an editor's list holds only their own jobs, walk fix B3). */
const creatorCount = computed(() => props.data.counts.creators)
/**
 * One segment per ad, coloured by its state (frame 05's bar). The team: in creator order, from the list. An editor (walk fix B3):
 * the list holds only their own jobs, so the bar is drawn from the wave's totals, state by state.
 */
const segments = computed(() =>
  props.data.read_only
    ? STATES.flatMap((s) => Array.from({ length: props.data.counts[s] }, () => s))
    : props.data.creators.flatMap((g) => g.jobs.flatMap((j) => j.ads.map((a) => a.state))),
)

const playing = ref<{ url: string; label: string } | null>(null)
const cannotPlay = ref(false)
const busy = ref<string | null>(null)
const failure = ref<string | null>(null)

function adLabel(ad: EditingDeliverableAd): string {
  return t('app.editing.ads.hookCode', { code: ad.code ?? ad.position })
}

/** Zero or one link for a job (a list, so no link adds no node). */
function linksFor(job: EditingDeliverableJob): Array<{ to: RouteLocationRaw; label: string }> {
  const l = props.jobLink?.(job) ?? null
  return l === null ? [] : [l]
}

function canOpen(job: EditingDeliverableJob, ad: EditingDeliverableAd): boolean {
  return job.can_open === true && ad.current_version !== null
}

async function play(ad: EditingDeliverableAd): Promise<void> {
  const v = ad.current_version
  if (v === null) return
  busy.value = `play-${v.id}`
  failure.value = null
  cannotPlay.value = false
  try {
    const url = (await editingApi.play(props.agencyId, v.id)).url
    playing.value = { url, label: `${adLabel(ad)} · V${v.number}` }
  } catch (e) {
    failure.value = t(editingErrorKey(e))
  } finally {
    busy.value = null
  }
}

async function download(ad: EditingDeliverableAd): Promise<void> {
  const v = ad.current_version
  if (v === null) return
  busy.value = `dl-${v.id}`
  failure.value = null
  try {
    followLink((await editingApi.download(props.agencyId, v.id)).url)
  } catch (e) {
    failure.value = t(editingErrorKey(e))
  } finally {
    busy.value = null
  }
}

function noPicture(e: Event): void {
  const v = e.target as HTMLVideoElement | null
  if (v !== null && v.videoWidth === 0) playFailed()
}

function playFailed(): void {
  cannotPlay.value = true
}

function closePlayer(): void {
  playing.value = null
  cannotPlay.value = false
}
</script>

<template>
  <div class="dlv" data-test="deliverables-view">
    <div
      v-if="!data.ready_for_client"
      class="dlv__notice"
      role="status"
      data-test="deliverables-not-ready"
    >
      <v-icon icon="mdi-lock-outline" size="18" class="dlv__notice-icon" />
      <div>
        <p class="dlv__notice-title">{{ t('app.editing.deliverables.notReadyTitle') }}</p>
        <p class="dlv__notice-body editing-text-secondary">
          {{
            data.not_ready_reason === 'no_ads'
              ? t('app.editing.deliverables.reasonNoAds')
              : t('app.editing.deliverables.reasonNotApproved', data.approved_of_total)
          }}
          <template v-if="!clientReview">{{ t('app.editing.deliverables.reasonLater') }}</template>
        </p>
      </div>
    </div>

    <p
      v-if="data.read_only"
      class="dlv__ro editing-text-secondary"
      data-test="deliverables-read-only"
    >
      <v-icon icon="mdi-eye-outline" size="16" class="mr-1" />{{
        t('app.editing.deliverables.readOnly')
      }}
    </p>

    <p v-if="failure" class="dlv__error" role="alert" data-test="deliverables-error">
      {{ failure }}
    </p>

    <div class="dlv__body">
      <div class="dlv__groups">
        <p
          v-if="data.creators.length === 0"
          class="pa-6 text-body-2 text-medium-emphasis editing-surface mb-0"
          data-test="deliverables-empty"
        >
          {{ t('app.editing.deliverables.empty') }}
        </p>
        <section
          v-for="(g, gi) in data.creators"
          :key="gi"
          class="dlv__group editing-surface"
          :data-test="`deliverables-creator-${gi}`"
        >
          <template v-for="job in g.jobs" :key="job.id">
            <header class="dlv__ghead">
              <div class="dlv__who">
                <span class="dlv__creator">{{
                  g.creator.name ?? t('app.editing.creatorGone')
                }}</span>
                <span v-if="g.creator.market" class="dlv__market">{{ g.creator.market.code }}</span>
                <span class="d-block w-100 text-caption editing-text-secondary">
                  {{ t('app.editing.deliverables.script', { n: job.script_number }) }} ·
                  {{
                    job.editor
                      ? t('app.editing.deliverables.editedBy', { name: job.editor.name })
                      : t('app.editing.deliverables.noEditor')
                  }}
                </span>
              </div>
              <div class="dlv__jobside">
                <EditingJobPill :job="job" />
                <span class="dlv__count" :data-test="`deliverables-job-count-${job.id}`">
                  <strong>{{ uploadedOfTotal(job.counts).uploaded }}</strong
                  ><span class="editing-text-tertiary">{{
                    t('app.editing.deliverables.ofUploaded', { total: job.counts.total })
                  }}</span>
                </span>
                <span
                  v-for="line in reviewLines(job)"
                  :key="`review-${job.id}-${line}`"
                  class="text-caption editing-text-secondary"
                  :data-test="`deliverables-job-review-${job.id}`"
                >
                  {{ line }}
                </span>
                <v-btn
                  v-for="l in linksFor(job)"
                  :key="`link-${job.id}-${l.label}`"
                  :to="l.to"
                  size="small"
                  variant="outlined"
                  class="text-none"
                  :data-test="`deliverables-job-link-${job.id}`"
                >
                  {{ l.label }}
                </v-btn>
              </div>
            </header>
            <div class="dlv__ads">
              <div
                v-for="(ad, i) in job.ads"
                :key="`${job.id}-${ad.position}`"
                class="dlv__ad editing-surface--sunken"
                :data-test="`deliverables-ad-${job.id}-${ad.position}`"
              >
                <AdThumb
                  :url="ad.current_version?.thumbnail_url ?? null"
                  :label="t('app.editing.ads.thumbLabel', { n: i + 1 })"
                  :width="54"
                  :height="96"
                />
                <div class="dlv__adtext">
                  <span class="dlv__adname">{{ adLabel(ad) }}</span>
                  <span class="text-caption editing-text-tertiary">
                    {{
                      ad.current_version
                        ? t('app.editing.deliverables.current', { v: ad.current_version.number })
                        : t('app.editing.ads.noFile')
                    }}
                  </span>
                  <AgencyStatusPill
                    :tone="AD_STATE_TONES[ad.state] ?? 'neutral'"
                    :label="t(`app.editing.ads.state.${ad.state}`)"
                  />
                  <span v-if="canOpen(job, ad)" class="dlv__actions">
                    <v-btn
                      size="x-small"
                      variant="text"
                      icon="mdi-play"
                      :aria-label="
                        t('app.editing.ads.play', { n: i + 1, v: ad.current_version?.number })
                      "
                      :loading="busy === `play-${ad.current_version?.id}`"
                      :data-test="`deliverables-play-${ad.current_version?.id}`"
                      @click="play(ad)"
                    />
                    <v-btn
                      size="x-small"
                      variant="text"
                      icon="mdi-download"
                      :aria-label="
                        t('app.editing.ads.download', {
                          n: i + 1,
                          v: ad.current_version?.number,
                        })
                      "
                      :loading="busy === `dl-${ad.current_version?.id}`"
                      :data-test="`deliverables-download-${ad.current_version?.id}`"
                      @click="download(ad)"
                    />
                  </span>
                </div>
              </div>
            </div>
          </template>
        </section>
      </div>

      <aside class="dlv__rail">
        <div class="dlv__card editing-surface" data-test="deliverables-counts">
          <h2 class="dlv__h2">{{ t('app.editing.deliverables.batch') }}</h2>
          <p class="dlv__big">
            <span class="dlv__bignum">{{ tally.uploaded }}</span>
            <!-- C4: "1 creators" was one string with the count inside; the creators now take the language's plural form. -->
            <span class="editing-text-secondary" data-test="deliverables-tally"
              >{{ t('app.editing.deliverables.ofAds', { total: tally.total }) }} ·
              {{
                t('app.editing.deliverables.creatorCount', { count: creatorCount }, creatorCount)
              }}</span
            >
          </p>
          <div v-if="segments.length > 0" class="dlv__bar" aria-hidden="true">
            <span
              v-for="(s, i) in segments"
              :key="i"
              class="dlv__seg"
              :class="`dlv__seg--${AD_STATE_TONES[s] ?? 'neutral'}`"
            />
          </div>
          <ul class="dlv__states">
            <li v-for="s in STATES" :key="s" :data-test="`deliverables-count-${s}`">
              <AgencyStatusPill
                :tone="AD_STATE_TONES[s] ?? 'neutral'"
                :label="t(`app.editing.ads.state.${s}`)"
              />
              <span>{{ data.counts[s] }}</span>
            </li>
            <li data-test="deliverables-count-jobs-in-review">
              <span class="editing-text-secondary">{{
                t('app.editing.deliverables.jobsInReview')
              }}</span>
              <span>{{ data.counts.jobs_in_review }} / {{ data.counts.jobs }}</span>
            </li>
            <li data-test="deliverables-count-jobs-changes">
              <span class="editing-text-secondary">{{
                t('app.editing.deliverables.jobsChanges')
              }}</span>
              <span>{{ data.counts.jobs_changes_requested ?? 0 }} / {{ data.counts.jobs }}</span>
            </li>
            <li data-test="deliverables-count-jobs-approved">
              <span class="editing-text-secondary">{{
                t('app.editing.deliverables.jobsApproved')
              }}</span>
              <span>{{ data.counts.jobs_approved ?? 0 }} / {{ data.counts.jobs }}</span>
            </li>
          </ul>
          <v-divider class="my-2" />
          <div
            class="dlv__ready"
            data-test="deliverables-ready"
            :data-ready="data.ready_for_client ? 'yes' : 'no'"
          >
            <v-icon
              :icon="data.ready_for_client ? 'mdi-check-circle-outline' : 'mdi-lock-outline'"
              size="16"
            />
            <span>{{ t('app.editing.deliverables.readyLabel') }}</span>
            <strong>{{
              data.ready_for_client
                ? t('app.editing.deliverables.readyYes')
                : t('app.editing.deliverables.readyNo')
            }}</strong>
          </div>
          <p
            v-if="data.ready_for_client && !clientReview"
            class="text-caption editing-text-secondary mt-2 mb-0"
            data-test="deliverables-ready-later"
          >
            {{ t('app.editing.deliverables.readyLater') }}
          </p>
        </div>
        <slot name="rail" />
      </aside>
    </div>

    <v-dialog :model-value="playing !== null" max-width="520" @update:model-value="closePlayer">
      <v-card v-if="playing" class="pa-4" data-test="deliverables-player">
        <div class="d-flex align-center mb-3">
          <span class="dlv__adname">{{ playing.label }}</span>
          <v-spacer />
          <v-btn
            icon="mdi-close"
            size="small"
            variant="text"
            :aria-label="t('app.editing.deliverables.close')"
            @click="closePlayer"
          />
        </div>
        <p v-if="cannotPlay" class="text-body-2" role="status" data-test="deliverables-cannot-play">
          {{ t('app.editing.job.cannotPlay') }}
        </p>
        <video
          v-else
          v-signed-src="playing.url"
          controls
          autoplay
          playsinline
          class="dlv__video"
          @loadedmetadata="noPicture"
          @error="playFailed"
        />
      </v-card>
    </v-dialog>
  </div>
</template>

<style scoped>
.dlv {
  display: flex;
  flex-direction: column;
  gap: 20px;
}
/* Frame 05 notice: warning tint, 10px radius, 13/19 semibold title, 12/16 line. */
.dlv__notice {
  display: flex;
  gap: 12px;
  align-items: center;
  padding: 12px 16px;
  border-radius: 10px;
  background: rgba(var(--v-theme-warning), 0.08);
  border: 1px solid rgba(var(--v-theme-warning), 0.4);
}
.dlv__notice-icon {
  color: rgb(var(--v-theme-warning));
}
.dlv__notice-title {
  margin: 0;
  font-size: 13px;
  font-weight: 600;
  line-height: 19px;
  color: rgb(var(--v-theme-warning));
}
.dlv__notice-body {
  margin: 0;
  font-size: 12px;
  line-height: 16px;
}
.dlv__ro {
  margin: 0;
  font-size: 13px;
  display: flex;
  align-items: center;
}
.dlv__error {
  margin: 0;
  color: rgb(var(--v-theme-error));
  font-size: 13px;
}
.dlv__body {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 340px;
  gap: 24px;
  align-items: start;
}
/* R.X.4: "This wave" and the page's own card ("Client batches") with the page's gap between them. */
.dlv__rail {
  display: flex;
  flex-direction: column;
  gap: 16px;
}
.dlv__groups {
  display: flex;
  flex-direction: column;
  gap: 16px;
  min-width: 0;
}
.dlv__group {
  padding-bottom: 18px;
}
.dlv__ghead {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
  padding: 16px 20px;
}
.dlv__who {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  min-width: 0;
}
.dlv__creator {
  font-size: 15px;
  font-weight: 600;
  line-height: 20px;
}
.dlv__market {
  font-size: 10.5px;
  font-weight: 700;
  line-height: 14px;
  padding: 2px 6px;
  border-radius: 4px;
  color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.16);
}
.dlv__jobside {
  display: flex;
  flex-wrap: wrap; /* PL-7.3 browser pass at 390: the review line and the Review ads link go to a second line, not off the page */
  align-items: center;
  gap: 8px 12px;
  min-width: 0;
}
.dlv__count {
  font-size: 13px;
  line-height: 19px;
}
.dlv__ads {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(230px, 1fr));
  gap: 12px;
  padding: 0 20px;
}
.dlv__ad {
  display: flex;
  gap: 12px;
  align-items: center;
  padding: 12px;
  border-radius: 10px;
}
.dlv__adtext {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 6px;
  min-width: 0;
}
.dlv__adname {
  font-size: 13px;
  font-weight: 500;
  line-height: 19px;
}
.dlv__actions {
  display: flex;
  gap: 2px;
}
.dlv__card {
  padding: 20px 24px;
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.dlv__h2 {
  margin: 0;
  font-size: 15px;
  font-weight: 600;
  line-height: 20px;
}
.dlv__big {
  margin: 0;
  display: flex;
  align-items: flex-end;
  gap: 10px;
  font-size: 14px;
}
.dlv__bignum {
  font-size: 36px;
  font-weight: 500;
  line-height: 40px;
}
.dlv__bar {
  display: flex;
  gap: 4px;
  flex-wrap: wrap;
}
.dlv__seg {
  width: 12px;
  height: 5px;
  border-radius: 999px;
  background: rgb(var(--v-theme-border-color));
}
.dlv__seg--success {
  background: rgb(var(--v-theme-success));
}
.dlv__seg--info {
  background: rgb(var(--v-theme-info));
}
.dlv__seg--danger {
  background: rgb(var(--v-theme-error));
}
.dlv__seg--warning {
  background: rgb(var(--v-theme-warning));
}
.dlv__states {
  list-style: none;
  margin: 0;
  padding: 0;
}
.dlv__states li {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 8px 0;
  font-size: 13px;
}
.dlv__ready {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 13px;
  color: rgb(var(--v-theme-text-tertiary));
}
.dlv__ready strong {
  margin-left: auto;
}
.dlv__video {
  width: 100%;
  max-height: 70vh;
  background: rgb(var(--v-theme-background));
  border-radius: 8px;
}
@media (max-width: 1100px) {
  .dlv__body {
    grid-template-columns: minmax(0, 1fr);
  }
}
@media (max-width: 600px) {
  .dlv__ads {
    grid-template-columns: minmax(0, 1fr);
    padding: 0 12px;
  }
  .dlv__ghead {
    padding: 12px;
  }
}
</style>
