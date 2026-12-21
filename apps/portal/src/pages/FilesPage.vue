<script setup lang="ts">
/**
 * Files (PL-6X.2): the files this brand's own people sent to the agency (name, size, who, when), open requests from the agency on top, upload
 * straight to the store in parts (the questionnaire's upload code; up to 300 MB; a dropped connection continues where it stopped), download by a
 * short link, and removal by the person who uploaded the file. The agency's own files are never listed here. With the onboarding features off the
 * server answers 404 and this is the neutral "not available" page.
 */
import { formatDate } from '@catalyst/client-view'
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import { filesApi, type PortalFiles } from '@/api/filesApi'
import { OnboardingHttpError } from '@/api/portalApi'
import { QuestionnaireError } from '@/api/questionnaireApi'
import PortalShell from '@/components/PortalShell.vue'
import { MAX_FILE_BYTES } from '@/questionnaire/definition'
import { forgetUpload, rememberedUpload, UploadRefused, uploadWith } from '@/questionnaire/upload'
import { session, setOnboarding } from '@/stores/session'
import { resetWaves } from '@/stores/waves'

const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const key = String(route.params['key'])
const person = computed(() => session.person)

const data = ref<PortalFiles | null>(null)
const state = ref<'loading' | 'ready' | 'error'>('loading')
/** The request chosen on Home (or by "Upload for this request"): it is highlighted, and the next upload from its button answers it. */
const chosen = ref<string | null>(
  typeof route.query['request'] === 'string' ? route.query['request'] : null,
)
const picker = ref<HTMLInputElement | null>(null)
let pickFor: string | null = null

interface UploadRow {
  id: number
  name: string
  size: number
  request: string | null
  /** The note typed for this upload (trimmed; empty when none), sent when the file is finished. */
  note: string
  progress: number
  status: 'sending' | 'failed' | 'done'
  refusal: string | null
  retryable: boolean
  /** The file itself, kept in memory only so a failed upload can be retried and resumed with the same bytes. */
  file: File
  controller: AbortController | null
}
const rows = reactive<UploadRow[]>([])
/** A3: the optional note for the agency, typed before the files are chosen; one note for every file chosen in one go. One box per kind of upload. */
const NOTE_MAX = 500
const noteOther = ref('')
const noteRequest = ref('')
const noteFulfilled = ref('')
const note = ref<string | null>(null)
const removing = ref<string | null>(null)
const failure = ref<string | null>(null)
let seq = 0

const MAX_MB = Math.round(MAX_FILE_BYTES / (1024 * 1024))

async function leave(to: 'unavailable' | 'sign-in'): Promise<void> {
  if (to === 'sign-in') {
    session.person = null
    resetWaves()
    await router.replace({ name: 'sign-in', params: { key }, query: { ended: '1' } })
    return
  }
  setOnboarding(false)
  await router.replace({ name: 'unavailable', params: { pathMatch: [''] } })
}

function statusOf(e: unknown): number | null {
  if (e instanceof QuestionnaireError) return e.status
  if (e instanceof OnboardingHttpError) return e.status
  return null
}

async function load(quiet = false): Promise<void> {
  if (!quiet) state.value = 'loading'
  try {
    data.value = await filesApi.load()
    setOnboarding(true)
    state.value = 'ready'
  } catch (e) {
    if (statusOf(e) === 404) return leave('unavailable')
    if (statusOf(e) === 401) return leave('sign-in')
    if (!quiet) state.value = 'error'
  }
}

function sizeWords(bytes: number): string {
  if (bytes < 1024 * 1024) return `${Math.max(1, Math.round(bytes / 1024))} KB`
  return `${(bytes / (1024 * 1024)).toFixed(bytes < 10 * 1024 * 1024 ? 1 : 0)} MB`
}

function refusalWords(e: unknown): string {
  if (e instanceof UploadRefused) {
    switch (e.reason) {
      case 'tooLarge':
        return t('q.files.refusal.tooLarge', { mb: MAX_MB })
      case 'empty':
        return t('q.files.refusal.empty')
      case 'type':
        return t('q.files.refusal.type')
      case 'blocked':
        return t('q.files.refusal.blocked')
      case 'storage':
        return t('q.files.refusal.storage')
      case 'limit':
        return t('files.refusal.limit')
      case 'tooMany':
        return t('files.refusal.tooMany')
      case 'closed':
        return t('files.refusal.closed')
      default:
        return t('q.files.refusal.failed')
    }
  }
  return t('q.files.refusal.failed')
}

const memoryOf = (r: UploadRow): string => `files.${r.request ?? '-'}.${r.size}.${r.name}`

async function run(row: UploadRow): Promise<void> {
  row.status = 'sending'
  row.refusal = null
  row.retryable = false
  row.controller = new AbortController()
  try {
    const done = await uploadWith(
      memoryOf(row),
      {
        start: (f) => filesApi.start(f.name, f.size, f.type || null, row.request),
        resume: (u) => filesApi.resume(u),
        signParts: (u, parts) => filesApi.signParts(u, parts),
        complete: (u) => filesApi.complete(u, row.note === '' ? null : row.note),
      },
      row.file,
      (f) => {
        row.progress = f
      },
      row.controller.signal,
    )
    row.status = 'done'
    if (done.request_closed === true) note.value = t('files.keptNote')
    if (chosen.value === row.request) chosen.value = null
    await load(true)
    const at = rows.indexOf(row)
    if (at >= 0) rows.splice(at, 1)
  } catch (e) {
    if (e instanceof DOMException && e.name === 'AbortError') return
    if (statusOf(e) === 401) return leave('sign-in')
    if (statusOf(e) === 404) return leave('unavailable')
    row.status = 'failed'
    row.refusal = refusalWords(e)
    row.retryable =
      !(e instanceof UploadRefused) ||
      ['storage', 'blocked', 'failed', 'tooMany'].includes(e.reason)
  } finally {
    row.controller = null
  }
}

function add(files: FileList | null, request: string | null): void {
  note.value = null
  const answered = request !== null && (data.value?.fulfilled ?? []).some((r) => r.id === request)
  const box = request === null ? noteOther : answered ? noteFulfilled : noteRequest
  const text = box.value.trim().slice(0, NOTE_MAX)
  const chosenFiles = Array.from(files ?? [])
  if (chosenFiles.length > 0) box.value = ''
  for (const file of chosenFiles) {
    const row = reactive<UploadRow>({
      id: ++seq,
      name: file.name,
      size: file.size,
      request,
      note: text,
      progress: 0,
      status: 'sending',
      refusal: null,
      retryable: false,
      file,
      controller: null,
    })
    rows.push(row)
    void run(row)
  }
}

function choose(request: string | null): void {
  pickFor = request
  picker.value?.click()
}
function picked(ev: Event): void {
  const input = ev.target as HTMLInputElement
  add(input.files, pickFor)
  input.value = ''
}

/** Stop a running upload, tell the server so the slot is free at once, and drop the row. A failed row is simply dropped (its remembered parts stay for a retry by choosing the file again). */
async function cancel(row: UploadRow): Promise<void> {
  row.controller?.abort()
  const pending = rememberedUpload(memoryOf(row))
  if (pending !== null) {
    await filesApi.abort(pending.upload).catch(() => undefined)
    forgetUpload(memoryOf(row))
  }
  const at = rows.indexOf(row)
  if (at >= 0) rows.splice(at, 1)
}

async function download(id: string): Promise<void> {
  failure.value = null
  try {
    const { url } = await filesApi.download(id)
    window.location.assign(url)
  } catch (e) {
    if (statusOf(e) === 401) return leave('sign-in')
    failure.value = t('q.files.refusal.failed')
    await load(true)
  }
}

async function remove(id: string): Promise<void> {
  failure.value = null
  try {
    await filesApi.remove(id)
  } catch (e) {
    if (statusOf(e) === 401) return leave('sign-in')
    failure.value = t('q.files.refusal.failed')
  } finally {
    removing.value = null
  }
  await load(true)
}

const when = (iso: string): string => formatDate(iso, locale.value)

onMounted(() => void load())
onBeforeUnmount(() => {
  for (const r of rows) r.controller?.abort()
})
</script>

<template>
  <PortalShell>
    <div v-if="person" class="files" data-test="files-page">
      <h1 class="text-h5 mb-1" data-test="files-heading">{{ t('files.title') }}</h1>
      <p class="files__intro">{{ t('files.intro') }}</p>

      <v-skeleton-loader
        v-if="state === 'loading'"
        type="list-item-two-line@3"
        data-test="files-loading"
      />
      <section v-else-if="state === 'error'" class="files__box" data-test="files-error">
        <p class="text-subtitle-1 mb-3">{{ t('cv.state.error') }}</p>
        <v-btn variant="outlined" data-test="files-retry" @click="load()">{{
          t('cv.state.retry')
        }}</v-btn>
      </section>
      <template v-else-if="data">
        <section
          v-if="data.requests.length > 0"
          class="files__box files__box--ask"
          data-test="files-requests"
        >
          <h2 class="files__h2" data-test="files-requests-title">{{ t('files.requested') }}</h2>
          <p class="files__line" data-test="files-requests-line">{{ t('files.requestedLine') }}</p>
          <label class="files__field">
            <span>{{ t('files.noteLabel') }}</span>
            <textarea
              v-model="noteRequest"
              class="files__textarea"
              rows="2"
              :maxlength="NOTE_MAX"
              data-test="files-note-request"
            ></textarea>
            <span class="files__count" data-test="files-note-request-count"
              >{{ noteRequest.length }} / {{ NOTE_MAX }}</span
            >
          </label>
          <ul class="files__list">
            <li
              v-for="r in data.requests"
              :key="r.id"
              class="files__row"
              :class="{ 'files__row--chosen': chosen === r.id }"
              :data-test="`files-request-${r.id}`"
            >
              <span class="files__main">
                <span class="files__name">{{ r.title }}</span>
                <span class="files__meta">{{ when(r.requested_at) }}</span>
              </span>
              <v-btn
                variant="flat"
                color="primary"
                size="small"
                :data-test="`files-request-upload-${r.id}`"
                @click="choose(r.id)"
                >{{ t('files.uploadFor') }}</v-btn
              >
            </li>
          </ul>
        </section>

        <section v-if="data.fulfilled.length > 0" class="files__box" data-test="files-fulfilled">
          <h2 class="files__h2" data-test="files-fulfilled-title">
            {{ t('files.fulfilledTitle') }}
          </h2>
          <label class="files__field">
            <span>{{ t('files.noteLabel') }}</span>
            <textarea
              v-model="noteFulfilled"
              class="files__textarea"
              rows="2"
              :maxlength="NOTE_MAX"
              data-test="files-note-fulfilled"
            ></textarea>
            <span class="files__count" data-test="files-note-fulfilled-count"
              >{{ noteFulfilled.length }} / {{ NOTE_MAX }}</span
            >
          </label>
          <ul class="files__list">
            <li
              v-for="r in data.fulfilled"
              :key="r.id"
              class="files__row"
              :data-test="`files-fulfilled-${r.id}`"
            >
              <span class="files__main">
                <span class="files__name">{{ r.title }}</span>
                <span v-if="r.fulfilled_at" class="files__meta">{{
                  t('files.fulfilledOn', { date: when(r.fulfilled_at) })
                }}</span>
              </span>
              <v-btn
                variant="outlined"
                size="small"
                :data-test="`files-fulfilled-add-${r.id}`"
                @click="choose(r.id)"
                >{{ t('files.addAnother') }}</v-btn
              >
            </li>
          </ul>
        </section>

        <section class="files__box" data-test="files-uploader">
          <h2 class="files__h2" data-test="files-uploader-title">{{ t('files.otherTitle') }}</h2>
          <p class="files__line" data-test="files-uploader-line">{{ t('files.otherLine') }}</p>
          <label class="files__field">
            <span>{{ t('files.noteLabel') }}</span>
            <textarea
              v-model="noteOther"
              class="files__textarea"
              rows="2"
              :maxlength="NOTE_MAX"
              data-test="files-note-other"
            ></textarea>
            <span class="files__count" data-test="files-note-other-count"
              >{{ noteOther.length }} / {{ NOTE_MAX }}</span
            >
          </label>
          <div class="files__bar">
            <div>
              <v-btn
                variant="flat"
                color="primary"
                data-test="files-upload"
                @click="choose(null)"
                >{{ t('files.upload') }}</v-btn
              >
            </div>
            <p class="files__meta files__bar-text">
              {{ t('q.files.types', { mb: MAX_MB }) }}. {{ t('files.keepOpen') }}
            </p>
          </div>
          <input
            ref="picker"
            type="file"
            multiple
            class="files__picker"
            tabindex="-1"
            aria-hidden="true"
            data-test="files-input"
            @change="picked"
          />
          <p v-if="note" class="files__note" role="status" data-test="files-note">{{ note }}</p>
          <ul v-if="rows.length > 0" class="files__list files__list--sending">
            <li
              v-for="r in rows"
              :key="r.id"
              class="files__row"
              :data-test="`files-sending-${r.id}`"
            >
              <span class="files__main">
                <span class="files__name">{{ t('q.files.sending', { name: r.name }) }}</span>
                <span v-if="r.status === 'sending'" class="files__meta">
                  <progress
                    class="files__progress"
                    max="100"
                    :value="Math.round(r.progress * 100)"
                    :aria-label="r.name"
                  ></progress>
                  {{ Math.round(r.progress * 100) }}%
                </span>
                <span
                  v-else-if="r.refusal"
                  class="files__refusal"
                  role="alert"
                  :data-test="`files-refusal-${r.id}`"
                  >{{ r.refusal }}</span
                >
              </span>
              <v-btn
                v-if="r.status === 'failed' && r.retryable"
                variant="outlined"
                size="small"
                :data-test="`files-retry-${r.id}`"
                @click="run(r)"
                >{{ t('cv.state.retry') }}</v-btn
              >
              <v-btn
                variant="text"
                size="small"
                :data-test="`files-cancel-${r.id}`"
                @click="cancel(r)"
                >{{ t('q.files.cancel') }}</v-btn
              >
            </li>
          </ul>
        </section>

        <section class="files__box" data-test="files-list">
          <h2 class="files__h2" data-test="files-list-title">{{ t('files.sentTitle') }}</h2>
          <p v-if="failure" class="files__refusal" role="alert" data-test="files-failure">
            {{ failure }}
          </p>
          <p v-if="data.files.length === 0" class="files__empty" data-test="files-empty">
            {{ t('files.empty') }}
          </p>
          <ul v-else class="files__list">
            <li
              v-for="f in data.files"
              :key="f.id"
              class="files__row"
              :data-test="`files-file-${f.id}`"
            >
              <span class="files__main">
                <span class="files__name">{{ f.name }}</span>
                <span class="files__meta">
                  {{
                    t('files.uploadedBy', {
                      name: f.former_contact ? t('files.former') : (f.uploaded_by ?? ''),
                    })
                  }}
                  · {{ when(f.added_at) }} · {{ sizeWords(f.size_bytes) }}
                </span>
                <span
                  v-if="f.note"
                  class="files__filenote"
                  :data-test="`files-file-note-${f.id}`"
                  >{{ f.note }}</span
                >
              </span>
              <v-btn
                variant="outlined"
                size="small"
                :data-test="`files-download-${f.id}`"
                @click="download(f.id)"
                >{{ t('files.download') }}</v-btn
              >
              <template v-if="f.can_remove">
                <template v-if="removing === f.id">
                  <span class="files__meta">{{ t('files.removeAsk') }}</span>
                  <v-btn
                    variant="flat"
                    color="error"
                    size="small"
                    :data-test="`files-remove-yes-${f.id}`"
                    @click="remove(f.id)"
                    >{{ t('files.removeYes') }}</v-btn
                  >
                  <v-btn variant="text" size="small" @click="removing = null">{{
                    t('q.files.cancel')
                  }}</v-btn>
                </template>
                <v-btn
                  v-else
                  variant="text"
                  size="small"
                  :data-test="`files-remove-${f.id}`"
                  @click="removing = f.id"
                  >{{ t('files.remove') }}</v-btn
                >
              </template>
            </li>
          </ul>
        </section>
      </template>
    </div>
  </PortalShell>
</template>

<style scoped>
.files__intro {
  margin: 0 0 16px;
  color: rgb(var(--v-theme-on-surface-variant));
  font-size: 14px;
}
.files__box {
  margin-bottom: 16px;
  padding: 20px 24px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: var(--radius-xl, 10px);
  background: rgb(var(--v-theme-surface));
}
.files__box--ask {
  border-color: rgb(var(--v-theme-warning));
}
.files__h2 {
  margin: 0 0 8px;
  font-size: 17px;
  font-weight: 600;
}
.files__line {
  margin: 0 0 12px;
  font-size: 14px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.files__field {
  display: grid;
  gap: 4px;
  margin-bottom: 12px;
  font-size: 13px;
}
.files__textarea {
  min-height: 56px;
  padding: 8px 12px;
  border: 1px solid rgb(var(--v-theme-outline));
  border-radius: 8px;
  background: transparent;
  color: inherit;
  font: inherit;
  font-size: 14px;
  resize: vertical;
}
.files__textarea:focus-visible {
  outline: 2px solid rgb(var(--v-theme-primary));
}
.files__count {
  justify-self: end;
  color: rgb(var(--v-theme-on-surface-variant));
}
.files__filenote {
  margin-top: 2px;
  font-size: 13px;
  white-space: pre-line;
  overflow-wrap: anywhere;
}
.files__bar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px 16px;
}
.files__bar-text {
  margin: 0;
}
.files__picker {
  position: absolute;
  width: 1px;
  height: 1px;
  opacity: 0;
  pointer-events: none;
}
.files__list {
  margin: 0;
  padding: 0;
  list-style: none;
}
.files__list--sending {
  margin-top: 12px;
}
.files__row {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 10px 0;
  border-bottom: 1px solid rgb(var(--v-theme-border-color));
}
.files__row:last-child {
  border-bottom: 0;
}
.files__row--chosen {
  background: rgba(var(--v-theme-warning), 0.08);
}
.files__main {
  display: grid;
  min-width: 0;
  flex: 1 1 auto;
}
.files__name {
  font-size: 14px;
  font-weight: 500;
  overflow-wrap: anywhere;
}
.files__meta {
  font-size: 13px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.files__progress {
  width: 160px;
  max-width: 100%;
  vertical-align: middle;
}
.files__refusal {
  font-size: 14px;
  color: rgb(var(--v-theme-error));
}
.files__note {
  margin: 12px 0 0;
  font-size: 14px;
}
.files__empty {
  margin: 0;
  font-size: 14px;
  color: rgb(var(--v-theme-on-surface-variant));
}
@media (max-width: 760px) {
  .files__box {
    padding: 16px;
  }
  .files__row {
    flex-wrap: wrap;
  }
  .files__main {
    flex-basis: 100%;
  }
}
</style>
