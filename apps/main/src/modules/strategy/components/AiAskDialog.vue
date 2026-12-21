<script setup lang="ts">
/**
 * PL-9.1, PL-9.2 — before an AI draft is asked for: what is sent and what is never sent, in plain words, and what a person has to say
 * first. For the USPs that is one optional PDF, picked each time (ruling Q13); for a script the concept, the length of a new one and the
 * product; for a translation who speaks (rulings T1 and D4: asked every time) and the product. And, in the same place, why it cannot be
 * asked now. No frame draws this dialog; it uses the module's dialog.
 *
 * The state of the budget is read when the dialog opens, so it is never older than the question. Staff get no amounts: the server does
 * not send them.
 */
import {
  AI_SPEAKERS,
  SCRIPT_DURATIONS,
  uploadToPresignedUrl,
  type AiAskBody,
  type AiSpeaker,
  type AiStatus,
  type BrandFileResource,
  type WaveConceptResource,
} from '@catalyst/api-client'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { brandFilesApi } from '@/modules/brands/api/brandFiles.api'
import { aiApi } from '../api/ai.api'
import { strategyApi } from '../api/strategy.api'
import { aiErrorMessage, blockedBy, closedReason, dollars, reasonText } from '../aiLogic'
import type { AiDrafts } from '../composables/useAiDrafts'
import { MENU_PROPS } from '../constants'
import AiProductField from './AiProductField.vue'

const props = defineProps<{
  modelValue: boolean
  ai: AiDrafts
  /** The matrix and the concepts: the market's name, for the title. */
  market?: string
  /** A script: the market (its ULID) whose concepts can be picked. */
  marketId?: string
  /** A NEW script: the creator's name. Without it the empty parts of the script that is open are asked for. */
  creator?: string | null
  /** The concept the script that is open names: it is used, and not asked for. Null on a script from before concepts. */
  ownConcept?: { id: string; title: string } | null
  /** A translation: the language, by name; whether AI text nobody touched is translated again (ruling D2). */
  language?: string
  again?: boolean
  /** A translation: what was picked last in this visit. The page keeps it in memory and nowhere else (ruling D4). */
  speaker?: AiSpeaker | null
}>()
const emit = defineEmits<{
  'update:modelValue': [value: boolean]
  'update:speaker': [value: AiSpeaker]
  asked: []
}>()

const { t, locale } = useI18n()
const ai = props.ai
const kind = ai.kind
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

// What a person says first (scripts and translations) ------------------------------------------------------------
const concepts = ref<WaveConceptResource[] | null>(null)
const concept = ref<string | null>(null)
const seconds = ref<number>(30)
const who = ref<AiSpeaker | null>(null)
/** The line a person typed; null while the one the page filled in still stands. */
const typed = ref<string | null>(null)
const isNew = computed(() => typeof props.creator === 'string')
const product = computed({
  get: () => {
    if (typed.value !== null) return typed.value
    const own = concepts.value?.find((c) => c.id === concept.value)?.attributes.product
    return own ?? ai.facts.value.product?.line ?? ''
  },
  set: (v: string) => {
    typed.value = v
  },
})
const conceptItems = computed(() =>
  (concepts.value ?? []).map((c) => ({
    value: c.id,
    title: `${c.attributes.number}. ${c.attributes.title} (${c.attributes.persona.code})`,
  })),
)
const secondsItems = computed(() =>
  SCRIPT_DURATIONS.map((n) => ({
    value: n as number,
    title: t('app.strategy.scripts.brief.seconds', { n }),
  })),
)
const missing = computed(() => {
  if (kind === 'scripts') return concept.value === null
  return kind === 'translation' && who.value === null
})

const title = computed(() => {
  switch (kind) {
    case 'usps':
      return t('app.strategy.ai.ask.titleUsps')
    case 'matrix':
      return t('app.strategy.ai.ask.titleMatrix', { market: props.market ?? '' })
    case 'concepts':
      return t('app.strategy.ai.ask.titleConcepts', { market: props.market ?? '' })
    case 'scripts':
      return isNew.value
        ? t('app.strategy.ai.ask.titleScript', { name: props.creator ?? '' })
        : t('app.strategy.ai.ask.titleGaps')
    default:
      return t('app.strategy.ai.ask.titleTranslation', { language: props.language ?? '' })
  }
})
const intro = computed(() => {
  switch (kind) {
    case 'usps':
      return t('app.strategy.ai.ask.introUsps')
    case 'matrix':
      return t('app.strategy.ai.ask.introMatrix')
    case 'concepts':
      return t('app.strategy.ai.ask.introConcepts')
    case 'scripts':
      return isNew.value ? t('app.strategy.ai.ask.introScript') : t('app.strategy.ai.ask.introGaps')
    default:
      return props.again
        ? t('app.strategy.ai.ask.introAgain')
        : t('app.strategy.ai.ask.introTranslation')
  }
})
/** In plain words what `SentFields.php` lists for this kind. */
const sent = computed(() => {
  switch (kind) {
    case 'usps':
      return ['brand', 'answers', 'usps', 'file']
    case 'matrix':
      return ['matrixUsps', 'personas', 'redLines']
    case 'concepts':
      return ['matrixUsps', 'personas', 'matrixCells', 'conceptTitles', 'offers']
    case 'scripts':
      return [
        'concept',
        'conceptPersona',
        'productLine',
        'length',
        ...(isNew.value ? [] : ['scriptSoFar']),
        'legal',
      ]
    default:
      return ['english', 'productLine', 'productNames', 'speaker']
  }
})
const notSent = computed(() => {
  if (kind === 'scripts') return t('app.strategy.ai.ask.notSentScript')
  if (kind === 'translation') return t('app.strategy.ai.ask.notSentTranslation')
  return t('app.strategy.ai.ask.notSent')
})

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
  const code = blockedBy(status.value, closedReason(ai))
  return code === null ? null : reasonText(code, t, locale.value, kind)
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

async function load(): Promise<void> {
  const s = ai.scope.value
  if (s === null) return
  const mine = ++session
  loading.value = true
  try {
    const answer = (await aiApi.status(s)).data
    if (mine === session) status.value = answer
  } catch (err) {
    if (mine === session) error.value = aiErrorMessage(err, t, locale.value, kind)
  } finally {
    if (mine === session) loading.value = false
  }
  if (mine !== session) return
  if (kind === 'usps') {
    try {
      const list = (await brandFilesApi.list(s.agencyId, s.brandId, { per_page: 100 })).data
      if (mine === session) files.value = list.filter((f) => f.attributes.mime_type === PDF)
    } catch {
      // The list of files is a help: without it a PDF can still be uploaded, or none sent.
    }
  }
  if (kind === 'scripts' && props.marketId !== undefined) {
    try {
      const list = (await strategyApi.listConcepts(s, props.marketId)).data
      if (mine !== session) return
      concepts.value = list
      // The concept of the last question stays picked; with one concept there is nothing to pick.
      const last = ai.run.value?.concept ?? null
      if (props.ownConcept) return
      concept.value =
        list.find((c) => c.id === last)?.id ?? (list.length === 1 ? (list[0]?.id ?? null) : null)
    } catch {
      if (mine === session) error.value = t('app.strategy.errors.loadFailed')
    }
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
    concepts.value = null
    concept.value = props.ownConcept?.id ?? null
    seconds.value = 30
    typed.value = null
    who.value = props.speaker ?? null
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

function body(): AiAskBody {
  const line = product.value.trim()
  const out: AiAskBody = {}
  if (kind === 'usps' && picked.value !== null) out.file = picked.value
  if (kind === 'scripts') {
    if (concept.value !== null && !props.ownConcept) out.concept = concept.value
    if (isNew.value) out.duration_seconds = seconds.value
  }
  if (kind === 'translation') {
    if (who.value !== null) out.speaker = who.value
    if (props.again === true) out.again = true
  }
  if ((kind === 'scripts' || kind === 'translation') && line !== '') out.product = line
  return out
}
async function submit(): Promise<void> {
  if (asking.value) return
  asking.value = true
  error.value = null
  try {
    await ai.ask(body())
    emit('asked')
    emit('update:modelValue', false)
  } catch (err) {
    error.value = aiErrorMessage(err, t, locale.value, kind)
  } finally {
    asking.value = false
  }
}
function pickSpeaker(v: unknown): void {
  const found = AI_SPEAKERS.find((s) => s === v)
  if (found === undefined) return
  who.value = found
  emit('update:speaker', found)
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
        {{ title }}
      </v-card-title>
      <v-card-text class="ai-ask px-6">
        <p class="ai-ask__p" data-test="ai-ask-intro">{{ intro }}</p>

        <p
          v-if="ai.facts.value.language?.weak"
          class="ai-ask__p ai-ask__weak"
          data-test="ai-ask-weak"
        >
          <v-icon icon="mdi-alert-outline" size="16" aria-hidden="true" />
          {{ t('app.strategy.ai.ask.weak', { language: language ?? '' }) }}
        </p>

        <div v-if="kind === 'scripts'" class="ai-ask__fields" data-test="ai-ask-script">
          <p v-if="ownConcept" class="ai-ask__p" data-test="ai-ask-own-concept">
            {{ t('app.strategy.concepts.decision.concept') }}:
            <strong>{{ ownConcept.title }}</strong>
          </p>
          <p
            v-else-if="concepts !== null && concepts.length === 0"
            class="ai-ask__p"
            data-test="ai-ask-no-concepts"
          >
            {{ t('app.strategy.ai.ask.noConcepts') }}
          </p>
          <v-select
            v-else
            v-model="concept"
            :items="conceptItems"
            item-title="title"
            item-value="value"
            :label="t('app.strategy.concepts.decision.concept')"
            :loading="concepts === null && loading"
            variant="outlined"
            density="comfortable"
            hide-details
            :menu-props="MENU_PROPS"
            data-test="ai-ask-concept"
          />
          <v-select
            v-if="isNew"
            v-model="seconds"
            :items="secondsItems"
            item-title="title"
            item-value="value"
            :label="t('app.strategy.scripts.brief.duration')"
            variant="outlined"
            density="comfortable"
            hide-details
            :menu-props="MENU_PROPS"
            data-test="ai-ask-seconds"
          />
        </div>

        <div v-if="kind === 'translation'" class="ai-ask__fields" data-test="ai-ask-speaker">
          <v-radio-group
            :model-value="who"
            :label="t('app.strategy.ai.ask.speaker')"
            inline
            density="compact"
            hide-details
            class="ai-ask__speaker"
            @update:model-value="pickSpeaker"
          >
            <v-radio
              v-for="s in AI_SPEAKERS"
              :key="s"
              :value="s"
              :label="
                s === 'woman'
                  ? t('app.strategy.ai.ask.speakerWoman')
                  : s === 'man'
                    ? t('app.strategy.ai.ask.speakerMan')
                    : t('app.strategy.ai.ask.speakerNotSaid')
              "
              :data-test="`ai-ask-speaker-${s}`"
            />
          </v-radio-group>
          <p class="ai-ask__goes" data-test="ai-ask-speaker-goes">
            <v-icon icon="mdi-arrow-top-right" size="14" aria-hidden="true" />
            {{ t('app.strategy.ai.ask.speakerSent') }}
          </p>
        </div>

        <AiProductField
          v-if="kind === 'scripts' || kind === 'translation'"
          v-model="product"
          :names="ai.facts.value.product?.names ?? []"
        />

        <div>
          <h3 class="ai-ask__h">{{ t('app.strategy.ai.ask.sentTitle') }}</h3>
          <ul class="ai-ask__list" data-test="ai-ask-sent">
            <li v-for="key in sent" :key="key">{{ t(`app.strategy.ai.ask.sent.${key}`) }}</li>
          </ul>
          <p class="ai-ask__p ai-ask__p--small" data-test="ai-ask-not-sent">{{ notSent }}</p>
        </div>

        <div v-if="kind === 'usps'" class="ai-ask__file">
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
          :disabled="
            loading || blocked !== null || uploading !== null || status === null || missing
          "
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
.ai-ask__weak {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  font-weight: 600;
}
.ai-ask__weak .v-icon {
  margin-top: 2px;
  color: var(--agency-brand-amber);
}
.ai-ask__fields {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.ai-ask__speaker :deep(.v-selection-control-group) {
  gap: 4px 16px;
}
.ai-ask__speaker :deep(.v-label) {
  font-size: 14px;
  opacity: 1;
}
.ai-ask__speaker :deep(.v-input__control > .v-label) {
  margin-inline-start: 0;
  font-weight: 600;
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
