<script setup lang="ts">
/**
 * PL-7.1 — the job page (frame 02). What to deliver (the wave's editing spec), the strategist's notes, the approved script in the
 * local language and English with the approved clips beside each hook and line (played in the page where the browser can; the
 * footage rule otherwise) and the creator's "what I actually said" note, the creator's extra files, the brand kit, one link per
 * download made at that moment, "Download everything" one file after another, the "script changed" banner and the "on hold" state,
 * Start (a pool job: the claim, which moves the board card to In edits) and Give back, and the questions thread.
 *
 * Left out by ruling (Q8, Q1): Open in Adobe, the Premiere project, the brief PDF, the "Filmed … iPhone" line, the creator's city,
 * Files and Messages pages. The step bar shows the PL-7 steps. PL-7.2: the Upload step and "Upload final ads" lead to the upload page;
 * once a final ad exists, Give back gives way to the sentence saying why.
 */
import { quoted } from '@catalyst/api-client'
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import {
  formatDate,
  formatFileSize,
  type EditingJob,
  type EditingKitFile,
} from '@catalyst/api-client'

import { useAgencyStore } from '@/core/stores/useAgencyStore'
import EditingClipTile from '@/modules/editing/components/EditingClipTile.vue'
import EditingJobPill from '@/modules/editing/components/EditingJobPill.vue'
import EditingQuestions from '@/modules/editing/components/EditingQuestions.vue'
import { editingApi } from '@/modules/editing/api/editing.api'
import { editingErrorCode, editingErrorKey } from '@/modules/editing/editingErrors'
import { useEditorCounts } from '@/modules/editing/composables/useEditorCounts'
import {
  allFileIds,
  downloadOneByOne,
  followLink,
  formatDay,
  scriptBlocks,
  scriptLanguages,
  totalBytes,
  type ScriptBlockView,
} from '@/modules/editing/jobView'
import { hasCut, uploadedOfTotal } from '@/modules/editing/adView'
import '@/modules/editing/editing.css'

const { t, locale } = useI18n()

/** Frame 02 file rows: a 30px tile with an icon for what the file is (display only). */
const FILE_ICONS: Record<string, string> = {
  music: 'mdi-music-note-outline',
  audio: 'mdi-music-note-outline',
  logo: 'mdi-image-outline',
  photo: 'mdi-image-outline',
  font: 'mdi-format-font',
  end_card: 'mdi-filmstrip',
  video: 'mdi-filmstrip',
}
function fileIcon(kind: string): string {
  return FILE_ICONS[kind] ?? 'mdi-file-outline'
}
const route = useRoute()
const router = useRouter()
const agencyStore = useAgencyStore()
const { load: loadCounts } = useEditorCounts()

const job = ref<EditingJob | null>(null)
const state = ref<'loading' | 'ready' | 'error' | 'missing'>('loading')
const busy = ref<'claim' | 'release' | 'all' | null>(null)
const actionError = ref<string | null>(null)
const progress = ref<{ done: number; total: number } | null>(null)
const lang = ref<string>('en')

const jobId = computed(() => String(route.params.jobUlid ?? ''))

const blocks = computed<ScriptBlockView[]>(() =>
  job.value === null ? [] : scriptBlocks(job.value.script.content, job.value.footage),
)
const languages = computed(() =>
  job.value === null ? ['en'] : scriptLanguages(job.value.script.content),
)
const localLang = computed(() => languages.value.find((l) => l !== 'en') ?? null)

const clipCount = computed(() => job.value?.footage.reduce((n, b) => n + b.files.length, 0) ?? 0)
const fileCount = computed(() =>
  job.value === null ? 0 : allFileIds(job.value).length + job.value.kit.length,
)
const allBytes = computed(() => (job.value === null ? 0 : totalBytes(job.value)))
const isPoolPreview = computed(() => job.value !== null && job.value.can.claim)
const onHold = computed(
  () => job.value !== null && (job.value.state === 'on_hold' || job.value.script_removed),
)
const hookCount = computed(() => blocks.value.filter((b) => b.kind === 'hook').length)

const specLength = computed(() => {
  const s = job.value?.spec
  if (s === undefined) return null
  if (s.min_seconds !== null && s.max_seconds !== null)
    return t('app.editing.spec.lengthRange', { min: s.min_seconds, max: s.max_seconds })
  if (s.max_seconds !== null) return t('app.editing.spec.lengthMax', { max: s.max_seconds })
  if (s.min_seconds !== null) return t('app.editing.spec.lengthMin', { min: s.min_seconds })
  return null
})

async function load(): Promise<void> {
  const agencyId = agencyStore.currentAgencyId
  if (agencyId === null || jobId.value === '') return
  state.value = 'loading'
  try {
    job.value = await editingApi.job(agencyId, jobId.value)
    lang.value = localLang.value ?? 'en'
    state.value = 'ready'
  } catch (e) {
    state.value = editingErrorCode(e) === 'not_found' ? 'missing' : 'error'
  }
}

async function claim(): Promise<void> {
  const agencyId = agencyStore.currentAgencyId
  if (agencyId === null || job.value === null) return
  busy.value = 'claim'
  actionError.value = null
  try {
    job.value = await editingApi.claim(agencyId, job.value.id)
    void loadCounts()
  } catch (e) {
    actionError.value = t(editingErrorKey(e))
    if (editingErrorCode(e) === 'editing.already_taken') void reloadQuietly()
  } finally {
    busy.value = null
  }
}

async function release(): Promise<void> {
  const agencyId = agencyStore.currentAgencyId
  if (agencyId === null || job.value === null) return
  busy.value = 'release'
  actionError.value = null
  try {
    await editingApi.unassign(agencyId, job.value.id, job.value.revision)
    void loadCounts()
    await router.push({ name: 'editor.jobs' })
  } catch (e) {
    actionError.value = t(editingErrorKey(e))
  } finally {
    busy.value = null
  }
}

async function reloadQuietly(): Promise<void> {
  const agencyId = agencyStore.currentAgencyId
  if (agencyId === null) return
  try {
    job.value = await editingApi.job(agencyId, jobId.value)
  } catch {
    state.value = 'missing'
  }
}

async function fileLink(fileId: string): Promise<string> {
  const agencyId = agencyStore.currentAgencyId
  if (agencyId === null || job.value === null) throw new Error('no agency')
  const [link] = await editingApi.footageLinks(agencyId, job.value.id, [fileId])
  if (link === undefined) throw new Error('no link')
  return link.url
}

async function kitLink(fileId: string): Promise<string> {
  const agencyId = agencyStore.currentAgencyId
  if (agencyId === null) throw new Error('no agency')
  return (await editingApi.kitLink(agencyId, fileId)).url
}

async function downloadFile(fileId: string): Promise<void> {
  actionError.value = null
  try {
    followLink(await fileLink(fileId))
  } catch (e) {
    actionError.value = t(editingErrorKey(e))
  }
}

async function downloadKit(file: EditingKitFile): Promise<void> {
  actionError.value = null
  try {
    followLink(await kitLink(file.id))
  } catch (e) {
    actionError.value = t(editingErrorKey(e))
  }
}

async function downloadBlock(block: ScriptBlockView): Promise<void> {
  await runQueue(block.files.map((f) => ({ id: f.id, kit: false })))
}

async function downloadAll(): Promise<void> {
  if (job.value === null) return
  await runQueue([
    ...allFileIds(job.value).map((id) => ({ id, kit: false })),
    ...job.value.kit.map((k) => ({ id: k.id, kit: true })),
  ])
}

async function runQueue(items: Array<{ id: string; kit: boolean }>): Promise<void> {
  if (items.length === 0 || busy.value !== null) return
  busy.value = 'all'
  actionError.value = null
  progress.value = { done: 0, total: items.length }
  const result = await downloadOneByOne(
    items,
    (item) => (item.kit ? kitLink(item.id) : fileLink(item.id)),
    (done) => (progress.value = { done, total: items.length }),
  )
  if (result.failed)
    actionError.value = t('app.editing.job.queueStopped', {
      done: result.done,
      total: items.length,
    })
  busy.value = null
  if (!result.failed) setTimeout(() => (progress.value = null), 4000)
}

function blockTitle(b: ScriptBlockView): string {
  if (b.kind === 'hook') return t('app.editing.job.hook', { letter: b.code })
  if (b.kind === 'broll') return t('app.editing.job.broll', { code: b.code })
  return b.cta
    ? t('app.editing.job.lineCta', { number: b.code })
    : t('app.editing.job.line', { number: b.code })
}

function clipLabel(b: ScriptBlockView, index: number): string {
  const base = b.kind === 'hook' ? `Hook${b.code}` : b.kind === 'broll' ? b.code : `Line${b.code}`
  return b.files.length > 1 ? `${base}_${index + 1}` : base
}

function textIn(texts: Record<string, string>, l: string): string | null {
  const v = texts[l]
  return typeof v === 'string' && v.trim() !== '' ? v : null
}

/** PL-7.2: the job's own editor goes on to the upload page (the page itself says why when uploads are closed). */
const canGoUpload = computed(
  () => job.value !== null && !isPoolPreview.value && job.value.editor !== null && !onHold.value,
)
/** PL-7.2 (Q6): a final ad exists, so the job can no longer be given back; the page says so where the button was. */
const giveBackGone = computed(
  () =>
    job.value !== null && !isPoolPreview.value && !job.value.can.release && hasCut(job.value.ads),
)
const adTally = computed(() =>
  job.value?.ads === undefined ? null : uploadedOfTotal(job.value.ads),
)

const steps = computed(() => {
  const j = job.value
  const editing = j !== null && j.editor !== null
  const cut = hasCut(j?.ads)
  const submitted = j !== null && (j.state === 'in_review' || j.state === 'approved')
  return [
    { key: 'brief', done: true },
    { key: 'footage', done: j !== null && j.state !== 'on_hold' },
    { key: 'edit', done: cut, current: !cut && (editing || isPoolPreview.value) },
    { key: 'upload', done: submitted, current: cut && !submitted },
    { key: 'review', done: j?.state === 'approved', current: j?.state === 'in_review' },
  ]
})

watch(jobId, load)
onMounted(load)
</script>

<template>
  <div class="job" data-test="editor-job-page">
    <div v-if="state === 'loading'" data-test="editor-job-loading">
      <v-skeleton-loader type="heading, paragraph" class="mb-4" />
      <v-skeleton-loader type="card" class="mb-4" />
      <v-skeleton-loader type="card" />
    </div>
    <div
      v-else-if="state === 'missing'"
      class="job__missing"
      role="status"
      data-test="editor-job-missing"
    >
      <p class="text-h6 mb-1">{{ t('app.editing.job.missingTitle') }}</p>
      <p class="text-body-2 text-medium-emphasis">{{ t('app.editing.job.missingBody') }}</p>
      <v-btn :to="{ name: 'editor.jobs' }" variant="outlined" class="text-none">{{
        t('app.editing.notAvailable.back')
      }}</v-btn>
    </div>
    <div
      v-else-if="state === 'error'"
      class="job__missing"
      role="alert"
      data-test="editor-job-error"
    >
      <p class="text-body-2">{{ t('app.editing.errors.load') }}</p>
      <v-btn variant="outlined" class="text-none" @click="load">{{
        t('app.editing.tryAgain')
      }}</v-btn>
    </div>

    <template v-else-if="job">
      <nav class="job__crumbs" :aria-label="t('app.editing.job.breadcrumb')">
        <router-link :to="{ name: 'editor.jobs' }">{{ t('app.editing.nav.jobs') }}</router-link>
        <v-icon icon="mdi-chevron-right" size="12" />
        <span>{{ job.brand?.name }}</span>
        <v-icon icon="mdi-chevron-right" size="12" />
        <span>{{ job.wave?.name }}</span>
        <v-icon icon="mdi-chevron-right" size="12" />
        <span class="job__crumbhere" aria-current="page">{{
          t('app.editing.jobs.jobName', {
            creator: job.creator.name ?? t('app.editing.creatorGone'),
            number: job.script_number,
          })
        }}</span>
      </nav>

      <header class="job__head">
        <div class="job__title">
          <v-btn
            icon="mdi-arrow-left"
            variant="text"
            size="small"
            :to="{ name: isPoolPreview ? 'editor.pool' : 'editor.jobs' }"
            :aria-label="t('app.editing.job.back')"
          />
          <h1 class="job__h1" data-test="editor-job-title">
            {{
              t('app.editing.jobs.jobName', {
                creator: job.creator.name ?? t('app.editing.creatorGone'),
                number: job.script_number,
              })
            }}
          </h1>
          <EditingJobPill :job="job" />
          <!-- R.6.1 (F1): why the job cannot be given back, one quiet line under the title. -->
          <p
            v-if="giveBackGone && !(job.can.release && !isPoolPreview)"
            class="job__gone editing-text-tertiary"
            data-test="editor-job-release-gone"
          >
            {{ t('app.editing.job.giveBackGone') }}
          </p>
        </div>
        <div class="job__actions">
          <v-btn
            v-if="job.can.release && !isPoolPreview"
            variant="text"
            class="text-none"
            :loading="busy === 'release'"
            :disabled="busy !== null"
            data-test="editor-job-release"
            @click="release"
          >
            {{ t('app.editing.job.giveBack') }}
          </v-btn>
          <!-- PL-7.3: a job sent back links to its revision round. -->
          <v-btn
            v-if="job.state === 'changes_requested' && !isPoolPreview"
            color="primary"
            prepend-icon="mdi-movie-edit-outline"
            class="text-none"
            :to="{ name: 'editor.job.revisions', params: { jobUlid: job.id } }"
            data-test="editor-job-revisions"
          >
            {{ t('app.editing.job.openRound') }}
          </v-btn>
          <v-btn
            v-if="canGoUpload"
            :color="job.state === 'changes_requested' ? undefined : 'primary'"
            :variant="job.state === 'changes_requested' ? 'flat' : undefined"
            :class="{ 'editing-btn-quiet': job.state === 'changes_requested' }"
            prepend-icon="mdi-upload"
            class="text-none"
            :to="{ name: 'editor.job.upload', params: { jobUlid: job.id } }"
            data-test="editor-job-upload"
          >
            {{ t('app.editing.job.uploadAds') }}
          </v-btn>
          <!-- Walk fix A5: the page's one "Download everything". PL-8 walk R.6.1 (F1): the queue's hint shows on the button, on hover,
               focus and tap; a screen reader always has it (aria-describedby). -->
          <v-tooltip
            v-if="job.can.download && fileCount > 0"
            location="bottom"
            max-width="320"
            open-on-click
            open-on-focus
          >
            <template #activator="{ props: tip }">
              <v-btn
                v-bind="tip"
                variant="flat"
                prepend-icon="mdi-download"
                class="text-none editing-btn-quiet"
                :loading="busy === 'all'"
                :disabled="busy !== null"
                aria-describedby="editor-job-download-hint"
                data-test="editor-job-download-all"
                @click="downloadAll"
              >
                {{ t('app.editing.job.downloadAll', { size: formatFileSize(allBytes) }) }}
              </v-btn>
            </template>
            <span data-test="editor-job-download-hint">{{ t('app.editing.job.queueHint') }}</span>
          </v-tooltip>
          <span
            v-if="job.can.download && fileCount > 0"
            id="editor-job-download-hint"
            class="d-sr-only"
            >{{ t('app.editing.job.queueHint') }}</span
          >
          <v-btn
            v-if="job.can.claim"
            color="primary"
            prepend-icon="mdi-play"
            class="text-none"
            :loading="busy === 'claim'"
            :disabled="busy !== null"
            data-test="editor-job-start"
            @click="claim"
          >
            {{ t('app.editing.pool.claim') }}
          </v-btn>
        </div>
      </header>

      <!-- R.X.1: a round is open. -->
      <p
        v-if="job.state === 'changes_requested' && !isPoolPreview"
        class="job__alert job__alert--warn"
        role="status"
        data-test="editor-job-round-open"
      >
        <v-icon icon="mdi-movie-edit-outline" size="18" class="mr-1" />
        <router-link :to="{ name: 'editor.job.revisions', params: { jobUlid: job.id } }">{{
          t('app.editing.job.roundOpen', { n: job.round })
        }}</router-link>
      </p>
      <p
        v-if="actionError"
        class="job__alert job__alert--error"
        role="alert"
        data-test="editor-job-action-error"
      >
        {{ actionError }}
      </p>
      <p v-if="progress" class="job__alert" role="status" data-test="editor-job-progress">
        {{ t('app.editing.job.queueProgress', { done: progress.done, total: progress.total }) }}
      </p>
      <p
        v-if="job.script_changed_at && !job.script_removed"
        class="job__alert job__alert--warn"
        role="status"
        data-test="editor-job-script-changed"
      >
        <v-icon icon="mdi-file-document-edit-outline" size="18" class="mr-1" />
        {{
          t('app.editing.job.scriptChanged', { date: formatDate(job.script_changed_at, locale) })
        }}
      </p>
      <p
        v-if="onHold"
        class="job__alert job__alert--hold"
        role="status"
        data-test="editor-job-on-hold"
      >
        <v-icon icon="mdi-pause-circle-outline" size="18" class="mr-1" />
        {{ job.script_removed ? t('app.editing.job.scriptRemoved') : t('app.editing.job.onHold') }}
      </p>
      <p v-if="isPoolPreview" class="job__alert" role="status" data-test="editor-job-preview">
        {{ t('app.editing.job.preview') }}
      </p>

      <ol
        class="job__steps editing-surface editing-surface--sunken"
        :aria-label="t('app.editing.job.steps')"
      >
        <li
          v-for="(s, i) in steps"
          :key="s.key"
          :class="['job__step', { 'job__step--done': s.done, 'job__step--current': s.current }]"
          :aria-current="s.current ? 'step' : undefined"
        >
          <span class="job__stepdot">
            <v-icon v-if="s.done" icon="mdi-check" size="14" />
            <template v-else>{{ i + 1 }}</template>
          </span>
          <span>
            <router-link
              v-if="s.key === 'upload' && canGoUpload"
              :to="{ name: 'editor.job.upload', params: { jobUlid: job.id } }"
              class="d-block job__steptitle job__steplink"
              data-test="editor-job-step-upload"
              >{{ t(`app.editing.step.${s.key}`) }}</router-link
            >
            <span v-else class="d-block job__steptitle">{{ t(`app.editing.step.${s.key}`) }}</span>
            <span v-if="s.key === 'footage'" class="d-block job__stepsub">
              {{ t('app.editing.job.clips', { count: clipCount }) }}
            </span>
            <span v-else-if="s.key === 'edit'" class="d-block job__stepsub">
              {{ t('app.editing.job.adsToDeliver', { count: hookCount }) }}
            </span>
            <span v-else-if="s.key === 'upload' && adTally" class="d-block job__stepsub">
              {{ t('app.editing.job.adsUploaded', adTally) }}
            </span>
          </span>
        </li>
      </ol>

      <div class="job__grid">
        <div class="job__main">
          <v-card variant="flat" class="job__card editing-surface" data-test="editor-job-spec">
            <h2 class="job__h2 mb-4">{{ t('app.editing.spec.title') }}</h2>
            <dl class="job__spec">
              <div>
                <dt class="editing-label">{{ t('app.editing.spec.ads') }}</dt>
                <dd>{{ t('app.editing.spec.adsValue', { count: hookCount }) }}</dd>
              </div>
              <div>
                <dt class="editing-label">{{ t('app.editing.spec.format') }}</dt>
                <dd>
                  {{
                    [job.spec.aspect_ratios.join(' + '), t('app.editing.spec.formatDefault')].join(
                      ' · ',
                    )
                  }}
                </dd>
              </div>
              <div>
                <dt class="editing-label">{{ t('app.editing.spec.length') }}</dt>
                <dd>{{ specLength ?? '—' }}</dd>
              </div>
              <div>
                <dt class="editing-label">{{ t('app.editing.spec.subtitles') }}</dt>
                <dd>{{ job.spec.subtitles ?? '—' }}</dd>
              </div>
              <div>
                <dt class="editing-label">{{ t('app.editing.spec.placement') }}</dt>
                <dd>{{ job.spec.placement ?? '—' }}</dd>
              </div>
              <div>
                <dt class="editing-label">{{ t('app.editing.spec.endCard') }}</dt>
                <dd>{{ job.spec.end_card ?? '—' }}</dd>
              </div>
            </dl>
            <p class="text-caption editing-text-secondary mb-0 mt-3">
              {{ t('app.editing.spec.due', { date: formatDay(job.due_on, locale) ?? '—' }) }}
            </p>
          </v-card>

          <v-card
            v-if="job.notes"
            variant="flat"
            class="job__card editing-surface job__notes"
            data-test="editor-job-notes"
          >
            <h2 class="job__h2 job__notestitle mb-2">
              <v-icon icon="mdi-pencil-outline" size="18" class="mr-1" />{{
                t('app.editing.notes.title')
              }}
            </h2>
            <p class="text-body-2 mb-0 job__pre">{{ job.notes }}</p>
          </v-card>

          <section data-test="editor-job-script">
            <div class="job__scripthead">
              <div>
                <h2 class="job__h2 job__h2--lg">{{ t('app.editing.job.scriptTitle') }}</h2>
                <p class="text-caption editing-text-secondary mb-0">
                  {{ t('app.editing.job.scriptSubtitle', { version: job.script.version }) }}
                </p>
              </div>
              <v-btn-toggle
                v-if="languages.length > 1"
                v-model="lang"
                mandatory
                density="compact"
                variant="outlined"
                divided
                :aria-label="t('app.editing.job.language')"
                data-test="editor-job-language"
              >
                <v-btn v-for="l in languages" :key="l" :value="l" size="small" class="text-none">{{
                  l.toUpperCase()
                }}</v-btn>
              </v-btn-toggle>
            </div>

            <p v-if="blocks.length === 0" class="text-body-2 text-medium-emphasis">
              {{ t('app.editing.job.noScript') }}
            </p>

            <v-card
              v-for="b in blocks"
              :key="b.key"
              variant="flat"
              class="job__block editing-surface editing-surface--sunken"
              :data-test="`editor-block-${b.kind}-${b.code}`"
            >
              <div class="job__blockhead">
                <h3 class="job__h2">
                  {{ blockTitle(b) }}
                  <span class="job__tag">{{
                    b.adNumber !== null
                      ? t('app.editing.job.ad', { number: b.adNumber })
                      : t('app.editing.job.allAds')
                  }}</span>
                </h3>
                <!-- Walk fix A5: one file has only its own Download (on its tile); this is for 2 or more. -->
                <v-btn
                  v-if="job.can.download && b.files.length > 1"
                  size="small"
                  variant="text"
                  prepend-icon="mdi-download"
                  class="text-none editing-text-secondary"
                  :disabled="busy !== null"
                  :data-test="`editor-block-download-${b.code}`"
                  @click="downloadBlock(b)"
                >
                  {{ t('app.editing.job.downloadClips', { count: b.files.length }) }}
                </v-btn>
              </div>
              <div class="job__blockbody">
                <dl class="job__lines">
                  <template v-if="b.kind !== 'broll'">
                    <dt>
                      <v-icon icon="mdi-microphone-outline" size="14" />
                      {{ t('app.editing.job.audio') }}
                    </dt>
                    <dd>
                      <span v-if="textIn(b.texts, lang)" class="d-block">{{
                        quoted(textIn(b.texts, lang) ?? '')
                      }}</span>
                      <span v-else class="d-block text-medium-emphasis">—</span>
                      <span
                        v-if="lang !== 'en' && textIn(b.texts, 'en')"
                        class="d-block text-caption text-medium-emphasis"
                      >
                        EN · {{ textIn(b.texts, 'en') }}
                      </span>
                    </dd>
                  </template>
                  <template v-if="b.visual">
                    <dt>
                      <v-icon icon="mdi-video-outline" size="14" />
                      {{ t('app.editing.job.visual') }}
                    </dt>
                    <dd class="editing-text-secondary">{{ b.visual }}</dd>
                  </template>
                  <template v-if="textIn(b.overlay, lang) || textIn(b.overlay, 'en')">
                    <dt>
                      <v-icon icon="mdi-format-text" size="14" />
                      {{ t('app.editing.job.onScreen') }}
                    </dt>
                    <dd>
                      {{ textIn(b.overlay, lang) ?? textIn(b.overlay, 'en') }}
                      <span
                        v-if="lang !== 'en' && textIn(b.overlay, 'en')"
                        class="d-block text-caption text-medium-emphasis"
                      >
                        EN · {{ textIn(b.overlay, 'en') }}
                      </span>
                    </dd>
                  </template>
                  <template v-if="b.saidText">
                    <dt>
                      <v-icon icon="mdi-comment-quote-outline" size="14" />
                      {{ t('app.editing.job.said') }}
                    </dt>
                    <dd :data-test="`editor-block-said-${b.code}`">{{ quoted(b.saidText) }}</dd>
                  </template>
                </dl>
                <div v-if="b.files.length > 0" class="job__clips">
                  <EditingClipTile
                    v-for="(f, i) in b.files"
                    :key="f.id"
                    :file="f"
                    :label="clipLabel(b, i)"
                    :can-download="job.can.download"
                    :hidden-text="isPoolPreview ? t('app.editing.files.hidden') : undefined"
                    :fetch-link="fileLink"
                    @download="downloadFile"
                  />
                </div>
                <p v-else class="text-caption editing-text-tertiary job__noclip">
                  {{ t('app.editing.job.noClip') }}
                </p>
              </div>
            </v-card>
          </section>
        </div>

        <aside class="job__rail">
          <v-card variant="flat" class="job__card editing-surface" data-test="editor-job-files">
            <h2 class="job__h2 mb-3">{{ t('app.editing.files.title') }}</h2>
            <p v-if="!job.can.download" class="text-caption editing-text-secondary">
              {{ t('app.editing.files.claimFirst') }}
            </p>
            <template v-else>
              <h3 class="editing-label job__fileshead">{{ t('app.editing.files.extras') }}</h3>
              <p v-if="job.extras.length === 0" class="text-caption editing-text-secondary mb-2">
                {{ t('app.editing.files.noExtras') }}
              </p>
              <ul class="job__files">
                <li v-for="e in job.extras" :key="e.id" :data-test="`editor-extra-${e.id}`">
                  <span class="job__fileicon" aria-hidden="true">
                    <v-icon :icon="fileIcon(e.kind)" size="16" />
                  </span>
                  <span class="job__filename">
                    <span class="d-block job__filetitle">{{
                      t(`app.editing.files.extraKind.${e.kind}`)
                    }}</span>
                    <span class="d-block text-caption editing-text-secondary">
                      {{ (e.container ?? '').toUpperCase()
                      }}<template v-if="e.bytes !== null">
                        · {{ formatFileSize(e.bytes) }}</template
                      >
                    </span>
                    <span v-if="e.note" class="d-block text-caption">{{ quoted(e.note) }}</span>
                  </span>
                  <v-btn
                    icon="mdi-download"
                    size="small"
                    variant="text"
                    :aria-label="t('app.editing.job.download')"
                    @click="downloadFile(e.id)"
                  />
                </li>
              </ul>
              <h3 class="editing-label job__fileshead mt-3">{{ t('app.editing.files.kit') }}</h3>
              <p v-if="job.kit.length === 0" class="text-caption editing-text-secondary mb-2">
                {{ t('app.editing.files.noKit') }}
              </p>
              <ul class="job__files">
                <li v-for="k in job.kit" :key="k.id" :data-test="`editor-kit-${k.id}`">
                  <span class="job__fileicon" aria-hidden="true">
                    <v-icon :icon="fileIcon(k.kind)" size="16" />
                  </span>
                  <span class="job__filename">
                    <span class="d-block job__filetitle">{{ k.name }}</span>
                    <span class="d-block text-caption editing-text-secondary">
                      {{ t(`app.editing.kit.kind.${k.kind}`)
                      }}<template v-if="k.bytes !== null">
                        · {{ formatFileSize(k.bytes) }}</template
                      >
                    </span>
                  </span>
                  <v-btn
                    icon="mdi-download"
                    size="small"
                    variant="text"
                    :aria-label="t('app.editing.job.download')"
                    :data-test="`editor-kit-download-${k.id}`"
                    @click="downloadKit(k)"
                  />
                </li>
              </ul>
            </template>
          </v-card>

          <v-card variant="flat" class="job__card editing-surface" data-test="editor-job-creator">
            <h2 class="job__h2 mb-3">{{ t('app.editing.creator.title') }}</h2>
            <p class="job__filetitle mb-0">
              {{ job.creator.name ?? t('app.editing.creatorGone') }}
            </p>
            <p v-if="job.creator.market" class="text-caption editing-text-secondary mb-0">
              {{ job.creator.market.name }} · {{ job.creator.market.code }}
            </p>
          </v-card>

          <!-- PL-7.2 walk fix B1: the questions in the strategy steps' amber Notes panel (it is its own card). -->
          <div v-if="job.can.message" data-test="editor-job-questions">
            <EditingQuestions :job-id="job.id" side="editor" @gone="reloadQuietly" />
            <p class="text-caption editing-text-tertiary mt-2 mb-0">
              {{ t('app.editing.thread.hint') }}
            </p>
          </div>
          <v-card
            v-else
            variant="flat"
            class="job__card editing-surface"
            data-test="editor-job-questions"
          >
            <h2 class="job__h2 mb-1">{{ t('app.editing.thread.title') }}</h2>
            <p class="text-caption editing-text-secondary mb-0">
              {{ t('app.editing.thread.claimFirst') }}
            </p>
          </v-card>
        </aside>
      </div>
    </template>
  </div>
</template>

<style scoped>
.job {
  display: flex;
  flex-direction: column;
  gap: 16px;
}
.job__missing {
  max-width: 480px;
  margin: 48px auto;
  text-align: center;
}
/* Frame 02 breadcrumb: 12/20 secondary, chevrons 12, the job itself 12 medium primary. */
.job__crumbs {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  font-size: 12px;
  line-height: 20px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.job__crumbs a {
  color: inherit;
  text-decoration: none;
}
.job__crumbs a:hover {
  text-decoration: underline;
}
.job__crumbhere {
  font-weight: 500;
  color: rgb(var(--v-theme-on-surface));
}
/* Frame 02 type: title 26/32 medium; card titles 15/20 semibold; the script heading 18/24 semibold. */
.job__h1 {
  margin: 0;
  font-size: 26px;
  font-weight: 500;
  line-height: 32px;
}
.job__h2 {
  margin: 0;
  font-size: 15px;
  font-weight: 600;
  line-height: 20px;
}
.job__h2--lg {
  margin-bottom: 4px;
  font-size: 18px;
  line-height: 24px;
}
.job__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
}
.job__title {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
  min-width: 0;
}
.job__actions {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  flex-wrap: wrap;
}
.job__gone {
  flex: 1 0 100%;
  margin: -4px 0 0 46px;
  font-size: 12px;
  line-height: 16px;
}
.job__alert {
  margin: 0;
  padding: 10px 14px;
  border-radius: 8px;
  background: rgba(var(--v-theme-on-surface), 0.06);
  font-size: 14px;
}
.job__alert a {
  color: inherit;
  text-decoration: underline;
  text-underline-offset: 3px;
}
.job__alert--error {
  background: rgba(var(--v-theme-error), 0.14);
}
.job__alert--warn {
  background: rgba(var(--v-theme-warning), 0.14);
}
.job__alert--hold {
  background: rgba(var(--v-theme-on-surface), 0.1);
}
/* Frame 02 step bar: bg/sidebar, 6px inside; each step 10/16 with a 24px dot; the current step bg/topbar with a primary border. */
.job__steps {
  list-style: none;
  margin: 0;
  padding: 6px;
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: 0;
}
.job__step {
  display: flex;
  align-items: center;
  gap: 12px;
  min-height: 57px;
  padding: 10px 16px;
  border-radius: 8px;
  border: 1px solid transparent;
}
.job__step--current {
  border-color: rgb(var(--v-theme-primary));
  background: rgb(var(--v-theme-topbar));
}
.job__steptitle {
  font-size: 13px;
  font-weight: 500;
  line-height: 19px;
}
.job__steplink {
  color: inherit;
  text-decoration: underline;
  text-underline-offset: 3px;
}
.job__stepsub {
  font-size: 12px;
  line-height: 16px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.job__step--current .job__stepsub {
  color: rgb(var(--v-theme-warning-text));
}
.job__stepdot {
  width: 24px;
  height: 24px;
  border-radius: 12px;
  flex-shrink: 0;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 11px;
  font-weight: 700;
  background: rgb(var(--v-theme-surface-bright));
  color: rgb(var(--v-theme-text-tertiary));
}
.job__step--done .job__stepdot {
  background: rgb(var(--v-theme-primary));
  color: rgb(var(--v-theme-on-primary));
}
.job__step--current .job__stepdot {
  background: rgb(var(--v-theme-warning));
  color: rgb(var(--v-theme-on-warning));
}
/* Frame 02: main column and a 360px rail, 24 apart; 20 between the cards. */
.job__grid {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 360px;
  gap: 24px;
  align-items: start;
}
.job__main,
.job__rail {
  display: flex;
  flex-direction: column;
  gap: 20px;
  min-width: 0;
}
.job__card {
  padding: 20px 24px;
}
.job__spec {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 18px 20px;
  margin: 0;
}
.job__spec dd {
  margin: 4px 0 0;
  font-size: 13px;
  line-height: 19px;
}
.job__notes {
  border-color: rgba(var(--v-theme-warning), 0.4) !important;
  background: rgba(var(--v-theme-warning), 0.06) !important;
}
.job__notestitle {
  color: rgb(var(--v-theme-warning-text));
}
.job__pre {
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.job__scripthead {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
  margin-bottom: 12px;
}
/* Frame 02 script block: bg/sidebar card; head 16 above, 20 at the sides; body 14 above, 18 below; 12 between blocks. */
.job__block {
  margin-bottom: 12px;
}
.job__blockhead {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 8px;
  padding: 16px 20px 0;
}
.job__tag {
  font-size: 12px;
  font-weight: 500;
  line-height: 16px;
  margin-left: 10px;
  padding: 3px 9px;
  border-radius: 999px;
  background: rgb(var(--v-theme-primary-container));
  color: rgb(var(--v-theme-primary-text));
}
.job__blockbody {
  display: flex;
  gap: 24px;
  align-items: flex-start;
  padding: 14px 20px 18px;
}
/* Rows: a 96px label column (14px icon, 12px secondary label), 12 apart; text 13/19. */
.job__lines {
  flex: 1;
  min-width: 0;
  display: grid;
  grid-template-columns: 96px minmax(0, 1fr);
  gap: 12px;
  margin: 0;
  font-size: 13px;
  line-height: 19px;
}
.job__lines dt {
  display: flex;
  align-items: center;
  gap: 6px;
  align-self: start;
  font-size: 12px;
  line-height: 16px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.job__lines dd {
  margin: 0;
  overflow-wrap: anywhere;
}
.job__clips {
  display: flex;
  gap: 10px;
  flex-wrap: wrap;
  justify-content: flex-end;
  max-width: 456px;
}
.job__noclip {
  max-width: 160px;
  margin: 0;
}
/* Frame 02 file rows: 30px tile (bg raised, radius 8, icon 16), name 13 medium, detail 12 secondary, a line above each. */
.job__fileshead {
  margin: 4px 0 6px;
}
.job__files {
  list-style: none;
  padding: 0;
  margin: 0;
}
.job__files li {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px 0;
  border-top: 1px solid rgb(var(--v-theme-border-color));
}
.job__fileicon {
  flex: none;
  width: 30px;
  height: 30px;
  border-radius: 8px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: rgb(var(--v-theme-surface-bright));
  color: rgb(var(--v-theme-on-surface-variant));
}
.job__filename {
  flex: 1;
  min-width: 0;
  overflow-wrap: anywhere;
}
.job__filetitle {
  font-size: 13px;
  font-weight: 500;
  line-height: 19px;
}
@media (max-width: 1200px) {
  .job__grid {
    grid-template-columns: minmax(0, 1fr);
  }
}
@media (max-width: 760px) {
  .job__steps {
    grid-template-columns: minmax(0, 1fr);
  }
  .job__spec {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .job__blockbody {
    flex-direction: column;
  }
  .job__clips {
    justify-content: flex-start;
    max-width: none;
  }
  .job__lines {
    grid-template-columns: minmax(0, 1fr);
    gap: 2px;
  }
  .job__lines dd {
    margin-bottom: 8px;
  }
}
</style>
