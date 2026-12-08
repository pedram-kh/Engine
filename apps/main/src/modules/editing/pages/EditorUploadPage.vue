<script setup lang="ts">
/**
 * PL-7.2 — the editor's upload page of one job (frame 03 without the agent panel and its "Run agent check", which are PL-9; and without
 * "Save & finish later": every finished upload is kept as it arrives, so there is nothing to save).
 *
 * One card per ad (`AdCard`), the wave's spec on the right, "Keep this page open while uploading" while a file is being sent (and the
 * browser's own leave-page question), "Submit for review" enabled only when every ad has a version and no upload is open, with the
 * reason shown beside it when it is not. After submit the page is read-only with the state "In review". An ad whose hook changed is
 * marked on its card; an ad whose hook left the script is listed plainly under the cards with its versions kept.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import {
  formatDate,
  formatDateTime,
  type EditingAdsPage,
  type EditingJob,
} from '@catalyst/api-client'

import { useAgencyStore } from '@/core/stores/useAgencyStore'
import AdCard from '@/modules/editing/components/AdCard.vue'
import AdThumb from '@/modules/editing/components/AdThumb.vue'
import EditingJobPill from '@/modules/editing/components/EditingJobPill.vue'
import { editingApi } from '@/modules/editing/api/editing.api'
import { editingErrorCode, editingErrorKey } from '@/modules/editing/editingErrors'
import { hookText, submitBlock, uploadLock, uploadedOfTotal } from '@/modules/editing/adView'
import { followLink, scriptLanguages } from '@/modules/editing/jobView'
import '@/modules/editing/editing.css'

const { t, locale } = useI18n()
const route = useRoute()
const agencyStore = useAgencyStore()

const job = ref<EditingJob | null>(null)
const page = ref<EditingAdsPage | null>(null)
const state = ref<'loading' | 'ready' | 'error' | 'missing'>('loading')
const busyCards = ref(new Set<string>())
const confirmOpen = ref(false)
const submitting = ref(false)
const actionError = ref<string | null>(null)
const justSubmitted = ref(false)

const jobId = computed(() => String(route.params.jobUlid ?? ''))
const agencyId = computed(() => agencyStore.currentAgencyId)
const uploadingHere = computed(() => busyCards.value.size > 0)
const lang = computed(() => {
  if (job.value === null) return 'en'
  return scriptLanguages(job.value.script.content).find((l) => l !== 'en') ?? 'en'
})
const lock = computed(() => (page.value === null ? null : uploadLock(page.value)))
const block = computed(() =>
  page.value === null ? null : submitBlock(page.value, uploadingHere.value),
)
const tally = computed(() => (page.value === null ? null : uploadedOfTotal(page.value.counts)))
const retired = computed(() => page.value?.retired_ads ?? [])
const specLength = computed(() => {
  const s = page.value?.spec
  if (s === undefined) return null
  if (s.min_seconds !== null && s.max_seconds !== null)
    return t('app.editing.spec.lengthRange', { min: s.min_seconds, max: s.max_seconds })
  if (s.max_seconds !== null) return t('app.editing.spec.lengthMax', { max: s.max_seconds })
  if (s.min_seconds !== null) return t('app.editing.spec.lengthMin', { min: s.min_seconds })
  return null
})
const blockText = computed(() => {
  const b = block.value
  if (b === null || b.reason === 'none') return null
  if (b.reason === 'missing')
    return t('app.editing.ads.submitMissing', {
      ads: b.ads.map((n) => t('app.editing.ads.adNumber', { n })).join(', '),
    })
  if (b.reason === 'uploading') return t('app.editing.ads.submitUploading')
  if (b.reason === 'submitted') return null
  return t('app.editing.ads.submitLocked')
})

async function load(quiet = false): Promise<void> {
  const id = agencyId.value
  if (id === null || jobId.value === '') return
  if (!quiet) state.value = 'loading'
  try {
    const [j, p] = await Promise.all([
      job.value?.id === jobId.value ? Promise.resolve(job.value) : editingApi.job(id, jobId.value),
      editingApi.ads(id, jobId.value),
    ])
    job.value = j
    page.value = p
    state.value = 'ready'
  } catch (e) {
    if (!quiet) state.value = editingErrorCode(e) === 'not_found' ? 'missing' : 'error'
  }
}

function cardBusy(adId: string, on: boolean): void {
  const next = new Set(busyCards.value)
  if (on) next.add(adId)
  else next.delete(adId)
  busyCards.value = next
}

async function submit(): Promise<void> {
  const id = agencyId.value
  if (id === null || page.value === null) return
  submitting.value = true
  actionError.value = null
  try {
    page.value = await editingApi.submit(id, page.value.job.id)
    justSubmitted.value = true
    confirmOpen.value = false
  } catch (e) {
    actionError.value = t(editingErrorKey(e))
    confirmOpen.value = false
    void load(true)
  } finally {
    submitting.value = false
  }
}

async function downloadRetired(versionId: string): Promise<void> {
  const id = agencyId.value
  if (id === null) return
  try {
    followLink((await editingApi.download(id, versionId)).url)
  } catch (e) {
    actionError.value = t(editingErrorKey(e))
  }
}

/** The browser's own "leave this page?" while a file is being sent. */
function beforeUnload(e: BeforeUnloadEvent): void {
  if (!uploadingHere.value) return
  e.preventDefault()
  e.returnValue = ''
}

watch(jobId, () => void load())
onMounted(() => {
  window.addEventListener('beforeunload', beforeUnload)
  void load()
})
onBeforeUnmount(() => window.removeEventListener('beforeunload', beforeUnload))
</script>

<template>
  <div class="up" data-test="editor-upload-page">
    <div v-if="state === 'loading'" data-test="editor-upload-loading">
      <v-skeleton-loader type="heading, paragraph" class="mb-4" />
      <div class="up__cards">
        <v-skeleton-loader v-for="n in 3" :key="n" type="card, image" />
      </div>
    </div>
    <div
      v-else-if="state === 'missing'"
      class="up__missing"
      role="status"
      data-test="editor-upload-missing"
    >
      <p class="text-h6 mb-1">{{ t('app.editing.job.missingTitle') }}</p>
      <p class="text-body-2 text-medium-emphasis">{{ t('app.editing.job.missingBody') }}</p>
      <v-btn :to="{ name: 'editor.jobs' }" variant="outlined" class="text-none">{{
        t('app.editing.notAvailable.back')
      }}</v-btn>
    </div>
    <div
      v-else-if="state === 'error'"
      class="up__missing"
      role="alert"
      data-test="editor-upload-error"
    >
      <p class="text-body-2">{{ t('app.editing.errors.load') }}</p>
      <v-btn variant="outlined" class="text-none" @click="load()">{{
        t('app.editing.tryAgain')
      }}</v-btn>
    </div>

    <template v-else-if="page && job && agencyId">
      <nav class="up__crumbs" :aria-label="t('app.editing.job.breadcrumb')">
        <router-link :to="{ name: 'editor.jobs' }">{{ t('app.editing.nav.jobs') }}</router-link>
        <v-icon icon="mdi-chevron-right" size="12" />
        <span>{{ job.brand?.name }}</span>
        <v-icon icon="mdi-chevron-right" size="12" />
        <span>{{ job.wave?.name }}</span>
        <v-icon icon="mdi-chevron-right" size="12" />
        <router-link :to="{ name: 'editor.job', params: { jobUlid: job.id } }">{{
          t('app.editing.jobs.jobName', {
            creator: job.creator.name ?? t('app.editing.creatorGone'),
            number: job.script_number,
          })
        }}</router-link>
        <v-icon icon="mdi-chevron-right" size="12" />
        <span class="up__crumbhere" aria-current="page">{{ t('app.editing.ads.title') }}</span>
      </nav>

      <header class="up__head">
        <div>
          <div class="up__title">
            <v-btn
              icon="mdi-arrow-left"
              variant="text"
              size="small"
              :to="{ name: 'editor.job', params: { jobUlid: job.id } }"
              :aria-label="t('app.editing.job.back')"
            />
            <h1 class="up__h1" data-test="editor-upload-title">{{ t('app.editing.ads.title') }}</h1>
            <EditingJobPill :job="{ state: page.job.state, script_removed: job.script_removed }" />
          </div>
          <p v-if="tally" class="up__sub editing-text-secondary" data-test="editor-upload-tally">
            {{ t('app.editing.ads.tally', { total: tally.total, uploaded: tally.uploaded }) }}
          </p>
        </div>
        <div v-if="page.job.state === 'editing' && page.can.upload" class="up__submit">
          <v-btn
            color="primary"
            class="text-none"
            prepend-icon="mdi-send-outline"
            :disabled="block?.reason !== 'none' || submitting"
            :loading="submitting"
            data-test="editor-upload-submit"
            @click="confirmOpen = true"
          >
            {{ t('app.editing.ads.submit') }}
          </v-btn>
          <p
            v-if="blockText"
            class="up__why editing-text-tertiary"
            data-test="editor-upload-submit-why"
          >
            {{ blockText }}
          </p>
        </div>
      </header>

      <p
        v-if="uploadingHere"
        class="up__alert up__alert--info"
        role="status"
        data-test="editor-upload-keep-open"
      >
        <v-icon icon="mdi-information-outline" size="18" class="mr-1" />
        {{ t('app.editing.ads.keepOpen') }}
      </p>
      <p
        v-if="actionError"
        class="up__alert up__alert--error"
        role="alert"
        data-test="editor-upload-error-line"
      >
        {{ actionError }}
      </p>
      <p
        v-if="page.job.state === 'in_review'"
        class="up__alert up__alert--review"
        role="status"
        data-test="editor-upload-in-review"
      >
        <v-icon icon="mdi-check-circle-outline" size="18" class="mr-1" />
        {{ justSubmitted ? t('app.editing.ads.sentNow') : t('app.editing.ads.inReview') }}
      </p>
      <p
        v-else-if="lock === 'on_hold'"
        class="up__alert"
        role="status"
        data-test="editor-upload-on-hold"
      >
        {{ job.script_removed ? t('app.editing.job.scriptRemoved') : t('app.editing.job.onHold') }}
      </p>
      <p
        v-else-if="lock === 'not_yours'"
        class="up__alert"
        role="status"
        data-test="editor-upload-not-yours"
      >
        {{ t('app.editing.ads.notYours') }}
      </p>
      <p
        v-if="page.job.script_changed_at && !job.script_removed"
        class="up__alert up__alert--warn"
        role="status"
        data-test="editor-upload-script-changed"
      >
        <v-icon icon="mdi-file-document-edit-outline" size="18" class="mr-1" />
        {{
          t('app.editing.job.scriptChanged', {
            date: formatDate(page.job.script_changed_at, locale),
          })
        }}
      </p>

      <div class="up__grid">
        <div class="up__cards" data-test="editor-upload-cards">
          <AdCard
            v-for="(ad, i) in page.ads"
            :key="ad.id"
            :agency-id="agencyId"
            :ad="ad"
            :number="i + 1"
            :hook="hookText(job.script.content, ad, lang)"
            :spec="page.spec"
            :max-bytes="page.limits.max_bytes"
            :can-upload="page.can.upload"
            @busy="(on) => cardBusy(ad.id, on)"
            @changed="load(true)"
          />
          <p v-if="page.ads.length === 0" class="up__alert" data-test="editor-upload-no-ads">
            {{ t('app.editing.ads.noAds') }}
          </p>
        </div>

        <aside class="up__rail">
          <section class="up__card editing-surface" data-test="editor-upload-spec">
            <h2 class="up__h2">{{ t('app.editing.spec.title') }}</h2>
            <dl class="up__spec">
              <div>
                <dt class="editing-label">{{ t('app.editing.spec.format') }}</dt>
                <dd>
                  {{ page.spec.aspect_ratios.join(' / ') }} ·
                  {{ t('app.editing.spec.formatDefault') }}
                </dd>
              </div>
              <div v-if="specLength">
                <dt class="editing-label">{{ t('app.editing.spec.length') }}</dt>
                <dd>{{ specLength }}</dd>
              </div>
              <div v-if="page.spec.subtitles">
                <dt class="editing-label">{{ t('app.editing.spec.subtitles') }}</dt>
                <dd>{{ page.spec.subtitles }}</dd>
              </div>
              <div v-if="page.spec.placement">
                <dt class="editing-label">{{ t('app.editing.spec.placement') }}</dt>
                <dd>{{ page.spec.placement }}</dd>
              </div>
              <div v-if="page.spec.end_card">
                <dt class="editing-label">{{ t('app.editing.spec.endCard') }}</dt>
                <dd>{{ page.spec.end_card }}</dd>
              </div>
            </dl>
            <p class="up__small editing-text-tertiary">{{ t('app.editing.ads.specInfo') }}</p>
          </section>
          <section class="up__card editing-surface" data-test="editor-upload-naming">
            <h2 class="up__h2">{{ t('app.editing.ads.versionsTitle') }}</h2>
            <p class="up__small editing-text-secondary">{{ t('app.editing.ads.versionsBody') }}</p>
            <p class="up__small editing-text-secondary">{{ t('app.editing.ads.keepOpenHint') }}</p>
          </section>
        </aside>
      </div>

      <section v-if="retired.length > 0" class="up__retired" data-test="editor-upload-retired">
        <h2 class="up__h2">{{ t('app.editing.ads.retiredTitle') }}</h2>
        <p class="up__small editing-text-secondary">{{ t('app.editing.ads.retiredBody') }}</p>
        <ul class="up__rlist">
          <li
            v-for="r in retired"
            :key="r.id"
            class="up__ritem editing-surface"
            :data-test="`editor-upload-retired-${r.id}`"
          >
            <p class="up__rname">
              {{ t('app.editing.ads.hookCode', { code: r.code ?? r.position }) }}
              <span class="editing-text-tertiary">
                ·
                {{
                  r.retired_at
                    ? t('app.editing.ads.retiredOn', { date: formatDate(r.retired_at, locale) })
                    : t('app.editing.ads.retiredPlain')
                }}
              </span>
            </p>
            <div v-for="v in r.versions" :key="v.id" class="up__rversion">
              <AdThumb
                :url="v.thumbnail_url"
                :label="t('app.editing.ads.versionName', { v: v.number })"
                :width="28"
                :height="48"
              />
              <span>{{ t('app.editing.ads.versionName', { v: v.number }) }}</span>
              <span class="editing-text-tertiary">{{
                t('app.editing.ads.byWhen', {
                  who: v.uploaded_by?.name ?? t('app.editing.formerMember'),
                  when: v.uploaded_at ? formatDateTime(v.uploaded_at, locale) : '—',
                })
              }}</span>
              <v-btn
                icon="mdi-download"
                size="x-small"
                variant="text"
                :aria-label="t('app.editing.ads.versionName', { v: v.number })"
                @click="downloadRetired(v.id)"
              />
            </div>
          </li>
        </ul>
      </section>

      <v-dialog v-model="confirmOpen" max-width="440">
        <v-card class="pa-2" data-test="editor-upload-confirm">
          <v-card-title class="text-h6">{{ t('app.editing.ads.confirmTitle') }}</v-card-title>
          <v-card-text>{{ t('app.editing.ads.confirmBody') }}</v-card-text>
          <v-card-actions>
            <v-spacer />
            <v-btn variant="text" class="text-none" @click="confirmOpen = false">{{
              t('app.editing.ads.cancel')
            }}</v-btn>
            <v-btn
              color="primary"
              variant="flat"
              class="text-none"
              :loading="submitting"
              data-test="editor-upload-confirm-send"
              @click="submit"
            >
              {{ t('app.editing.ads.submit') }}
            </v-btn>
          </v-card-actions>
        </v-card>
      </v-dialog>
    </template>
  </div>
</template>

<style scoped>
/* Frame 03: 28px top, 32px sides, 24px between rows; the cards and the 340px rail with 24px between. */
.up {
  padding: 28px 32px 40px;
  max-width: 1300px;
}
.up__crumbs {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  font-size: 12px;
  line-height: 20px;
  color: rgb(var(--v-theme-on-surface-variant));
  margin-bottom: 24px;
}
.up__crumbs a {
  color: inherit;
  text-decoration: none;
}
.up__crumbhere {
  color: rgb(var(--v-theme-on-surface));
  font-weight: 500;
}
.up__head {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 16px;
  flex-wrap: wrap;
  margin-bottom: 20px;
}
.up__title {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}
.up__h1 {
  font-size: 26px;
  font-weight: 500;
  line-height: 32px;
  margin: 0;
}
.up__sub {
  margin: 4px 0 0 44px;
  font-size: 14px;
  line-height: 20px;
}
.up__submit {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: 6px;
  max-width: 340px;
}
.up__why {
  margin: 0;
  font-size: 12px;
  line-height: 16px;
  text-align: right;
}
.up__alert {
  margin: 0 0 16px;
  padding: 10px 14px;
  border-radius: 8px;
  font-size: 13px;
  line-height: 19px;
  background: rgb(var(--v-theme-sidebar));
  display: flex;
  align-items: center;
}
.up__alert--info {
  color: rgb(var(--v-theme-info));
}
.up__alert--warn {
  color: rgb(var(--v-theme-warning));
}
.up__alert--error {
  color: rgb(var(--v-theme-error));
}
.up__alert--review {
  color: rgb(var(--v-theme-success));
}
.up__grid {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 340px;
  gap: 24px;
  align-items: start;
}
.up__cards {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
  gap: 20px;
  align-items: start;
}
.up__rail {
  display: flex;
  flex-direction: column;
  gap: 20px;
}
.up__card {
  padding: 20px 24px;
}
.up__h2 {
  font-size: 15px;
  font-weight: 600;
  line-height: 20px;
  margin: 0 0 10px;
}
.up__spec {
  margin: 0 0 10px;
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.up__spec dd {
  margin: 2px 0 0;
  font-size: 13px;
  line-height: 19px;
  white-space: pre-line;
}
.up__small {
  margin: 0 0 8px;
  font-size: 12px;
  line-height: 16px;
}
.up__retired {
  margin-top: 28px;
}
.up__rlist {
  list-style: none;
  padding: 0;
  margin: 8px 0 0;
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.up__ritem {
  padding: 12px 16px;
}
.up__rname {
  margin: 0 0 6px;
  font-size: 13px;
  font-weight: 500;
}
.up__rversion {
  display: flex;
  align-items: center;
  gap: 10px;
  font-size: 12px;
}
.up__missing {
  padding: 48px 0;
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 8px;
}
@media (max-width: 1100px) {
  .up__grid {
    grid-template-columns: minmax(0, 1fr);
  }
}
@media (max-width: 600px) {
  .up {
    padding: 16px 12px 32px;
  }
  .up__submit {
    align-items: stretch;
    max-width: none;
    width: 100%;
  }
  .up__why {
    text-align: left;
  }
  .up__sub {
    margin-left: 0;
  }
}
</style>
