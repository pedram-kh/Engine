<script setup lang="ts">
/**
 * PL-9.1 — before an AI draft is asked for: what is sent, in plain words; for the USPs one optional PDF, picked by a person each time
 * (ruling Q13); and, in the same place, why it cannot be asked now. No frame draws this dialog; it uses the module's dialog.
 *
 * The state of the budget is read when the dialog opens, so it is never older than the question. Staff get no amounts: the server does
 * not send them.
 */
import { uploadToPresignedUrl, type AiStatus, type BrandFileResource } from '@catalyst/api-client'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { brandFilesApi } from '@/modules/brands/api/brandFiles.api'
import { aiApi } from '../api/ai.api'
import { aiErrorMessage, blockedBy, dollars, reasonText } from '../aiLogic'
import type { AiDrafts } from '../composables/useAiDrafts'
import { MENU_PROPS } from '../constants'

const props = defineProps<{
  modelValue: boolean
  ai: AiDrafts
  /** The matrix only: the market's name, for the title. */
  market?: string
}>()
const emit = defineEmits<{
  'update:modelValue': [value: boolean]
  asked: []
}>()

const { t, locale } = useI18n()
const ai = props.ai
const matrix = ai.kind === 'matrix'
const PDF = 'application/pdf'
const MB = 1024 * 1024

const status = ref<AiStatus | null>(null)
const loading = ref(false)
const asking = ref(false)
const error = ref<string | null>(null)

const files = ref<BrandFileResource[]>([])
const picked = ref<string | null>(null)
const uploading = ref<number | null>(null)
const fileError = ref<string | null>(null)
/** Bumped on every open: an answer for a dialog that was closed must not fill the next one. */
let session = 0

const maxBytes = computed(() => status.value?.file_max_bytes ?? 20 * MB)
const fileItems = computed(() =>
  files.value.map((f) => ({
    value: f.id,
    title: `${f.attributes.original_filename} (${size(f.attributes.size_bytes)})`,
  })),
)
function size(bytes: number): string {
  return new Intl.NumberFormat(locale.value, {
    style: 'unit',
    unit: 'megabyte',
    maximumFractionDigits: 1,
  }).format(Math.max(bytes / MB, 0.1))
}

const blocked = computed(() => {
  const code = blockedBy(status.value, ai.approved.value)
  return code === null ? null : reasonText(code, t, locale.value)
})
const used = computed(() => {
  const b = status.value?.budget
  return b === undefined || b.used_cents === null || b.limit_cents === null
    ? null
    : t('app.strategy.ai.ask.used', {
        used: dollars(b.used_cents, locale.value),
        limit: dollars(b.limit_cents, locale.value),
      })
})
const sent = computed(() =>
  matrix ? ['matrixUsps', 'personas', 'redLines'] : ['brand', 'answers', 'usps', 'file'],
)

async function load(): Promise<void> {
  const s = ai.scope.value
  if (s === null) return
  const mine = ++session
  loading.value = true
  try {
    const answer = (await aiApi.status(s)).data
    if (mine === session) status.value = answer
  } catch (err) {
    if (mine === session) error.value = aiErrorMessage(err, t, locale.value)
  } finally {
    if (mine === session) loading.value = false
  }
  if (matrix || mine !== session) return
  try {
    const list = (await brandFilesApi.list(s.agencyId, s.brandId, { per_page: 100 })).data
    if (mine === session) files.value = list.filter((f) => f.attributes.mime_type === PDF)
  } catch {
    // The list of files is a help: without it a PDF can still be uploaded, or none sent.
  }
}

watch(
  () => props.modelValue,
  (open) => {
    if (!open) {
      session++
      return
    }
    status.value = null
    error.value = null
    fileError.value = null
    files.value = []
    picked.value = null
    uploading.value = null
    asking.value = false
    void load()
  },
  { immediate: true },
)

/** The PDF goes to the brand's files first (the same three steps as the files page), and is picked from there. */
async function upload(file: File | null | undefined): Promise<void> {
  const s = ai.scope.value
  if (file === null || file === undefined || s === null) return
  fileError.value = null
  if (file.type !== PDF) {
    fileError.value = reasonText('file_not_pdf', t, locale.value)
    return
  }
  if (file.size > maxBytes.value) {
    fileError.value = reasonText('file_too_large', t, locale.value)
    return
  }
  const mine = session
  uploading.value = 0
  try {
    const init = await brandFilesApi.initUpload(s.agencyId, s.brandId, {
      mime_type: PDF,
      declared_bytes: file.size,
      file_type: 'brief',
    })
    await uploadToPresignedUrl(init.data.upload_url, file, {
      contentType: PDF,
      onProgress: (percent) => {
        if (mine === session) uploading.value = percent
      },
    })
    const done = (
      await brandFilesApi.completeUpload(s.agencyId, s.brandId, {
        upload_id: init.data.upload_id,
        original_filename: file.name,
        file_type: 'brief',
      })
    ).data
    if (mine !== session) return
    files.value = [done, ...files.value]
    picked.value = done.id
  } catch {
    if (mine === session)
      fileError.value = t('app.brandFiles.errors.uploadFailed', { name: file.name })
  } finally {
    if (mine === session) uploading.value = null
  }
}
function onChosen(e: Event): void {
  const input = e.target as HTMLInputElement
  void upload(input.files?.[0])
  input.value = ''
}

async function submit(): Promise<void> {
  if (asking.value) return
  asking.value = true
  error.value = null
  try {
    await ai.ask(picked.value)
    emit('asked')
    emit('update:modelValue', false)
  } catch (err) {
    error.value = aiErrorMessage(err, t, locale.value)
  } finally {
    asking.value = false
  }
}
function close(): void {
  if (!asking.value) emit('update:modelValue', false)
}

defineExpose({ upload })
</script>

<template>
  <v-dialog
    :model-value="modelValue"
    max-width="560"
    scrollable
    data-test="ai-ask-dialog"
    @update:model-value="
      (v: boolean) => {
        if (!v) close()
      }
    "
  >
    <v-card>
      <v-card-title class="text-h6 text-wrap text-break pt-4 px-6" data-test="ai-ask-title">
        {{
          matrix
            ? t('app.strategy.ai.ask.titleMatrix', { market: market ?? '' })
            : t('app.strategy.ai.ask.titleUsps')
        }}
      </v-card-title>
      <v-card-text class="ai-ask px-6">
        <p class="ai-ask__p">
          {{ matrix ? t('app.strategy.ai.ask.introMatrix') : t('app.strategy.ai.ask.introUsps') }}
        </p>

        <div>
          <h3 class="ai-ask__h">{{ t('app.strategy.ai.ask.sentTitle') }}</h3>
          <ul class="ai-ask__list" data-test="ai-ask-sent">
            <li v-for="key in sent" :key="key">{{ t(`app.strategy.ai.ask.sent.${key}`) }}</li>
          </ul>
          <p class="ai-ask__p ai-ask__p--small">{{ t('app.strategy.ai.ask.notSent') }}</p>
        </div>

        <div v-if="!matrix" class="ai-ask__file">
          <div class="ai-ask__file-row">
            <v-select
              v-model="picked"
              :items="fileItems"
              item-title="title"
              item-value="value"
              :label="t('app.strategy.ai.ask.file')"
              :no-data-text="t('app.strategy.ai.ask.noFiles')"
              variant="outlined"
              density="comfortable"
              clearable
              hide-details
              :disabled="uploading !== null"
              :menu-props="MENU_PROPS"
              data-test="ai-ask-file"
            />
            <label class="ai-ask__upload" :class="{ 'ai-ask__upload--off': uploading !== null }">
              <v-icon icon="mdi-upload" size="16" aria-hidden="true" />
              <span data-test="ai-ask-upload-label">{{
                uploading === null
                  ? t('app.strategy.ai.ask.upload')
                  : t('app.strategy.ai.ask.uploading', { percent: uploading })
              }}</span>
              <input
                type="file"
                accept="application/pdf"
                class="ai-ask__input"
                :disabled="uploading !== null"
                data-test="ai-ask-upload"
                @change="onChosen"
              />
            </label>
          </div>
          <p class="ai-ask__goes" data-test="ai-ask-file-goes">
            <v-icon icon="mdi-arrow-top-right" size="14" aria-hidden="true" />
            {{ t('app.strategy.ai.ask.fileGoes') }}
          </p>
          <p class="ai-ask__p ai-ask__p--small">{{ t('app.strategy.ai.ask.fileKept') }}</p>
          <p v-if="fileError" class="ai-ask__error" role="alert" data-test="ai-ask-file-error">
            {{ fileError }}
          </p>
        </div>

        <p v-if="ai.drafts.value.length > 0" class="ai-ask__p" data-test="ai-ask-replaces">
          {{ t('app.strategy.ai.ask.replaces') }}
        </p>
        <p v-if="used" class="ai-ask__p ai-ask__p--small" data-test="ai-ask-used">{{ used }}</p>
      </v-card-text>

      <v-alert
        v-if="error ?? blocked"
        class="mx-6 mb-3 ai-ask__alert"
        type="warning"
        variant="tonal"
        density="compact"
        data-test="ai-ask-refused"
      >
        {{ error ?? blocked }}
      </v-alert>
      <v-alert
        v-else-if="status?.budget.nearly_used"
        class="mx-6 mb-3 ai-ask__alert"
        type="info"
        variant="tonal"
        density="compact"
        data-test="ai-ask-nearly"
      >
        {{ t('app.strategy.ai.ask.nearlyUsed') }}
      </v-alert>
      <v-card-actions class="px-6 pb-4">
        <v-spacer />
        <v-btn variant="text" :disabled="asking" data-test="ai-ask-cancel" @click="close">
          {{ t('app.strategy.cancel') }}
        </v-btn>
        <v-btn
          color="primary"
          variant="flat"
          prepend-icon="mdi-creation-outline"
          :loading="asking"
          :disabled="loading || blocked !== null || uploading !== null || status === null"
          data-test="ai-ask-submit"
          @click="submit"
        >
          {{ t('app.strategy.ai.ask.submit') }}
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.ai-ask {
  display: flex;
  flex-direction: column;
  gap: 16px;
}
.ai-ask__p {
  margin: 0;
  font-size: 14px;
  line-height: 20px;
}
.ai-ask__p--small {
  font-size: 12px;
  line-height: 17px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.ai-ask__h {
  margin: 0 0 6px;
  font-size: 13px;
  font-weight: 600;
}
.ai-ask__list {
  margin: 0 0 8px;
  padding-left: 18px;
  font-size: 13px;
  line-height: 20px;
}
.ai-ask__file {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.ai-ask__file-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
}
.ai-ask__file-row > :first-child {
  flex: 1 1 260px;
  min-width: 0;
}
.ai-ask__upload {
  position: relative;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 8px 12px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 8px;
  font-size: 13px;
  font-weight: 500;
  cursor: pointer;
}
.ai-ask__upload:focus-within {
  outline: 2px solid rgb(var(--v-theme-primary));
  outline-offset: 1px;
}
.ai-ask__upload--off {
  cursor: default;
  opacity: 0.6;
}
/* The whole label is the button; the file input lies over it, unseen but reachable with the keyboard. */
.ai-ask__input {
  position: absolute;
  inset: 0;
  opacity: 0;
  cursor: inherit;
}
.ai-ask__goes {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: 13px;
  font-weight: 600;
}
.ai-ask__goes .v-icon {
  color: var(--agency-brand-violet);
}
.ai-ask__error {
  margin: 0;
  font-size: 13px;
  color: rgb(var(--v-theme-error));
}
.ai-ask__alert {
  flex: 0 0 auto;
}
</style>
