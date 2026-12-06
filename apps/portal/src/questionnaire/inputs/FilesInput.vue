<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { questionnaireApi, type QFile } from '@/api/questionnaireApi'
import { FILE_EXTENSIONS, MAX_FILE_BYTES, type QDef } from '@/questionnaire/definition'
import {
  forgetUpload,
  precheck,
  rememberedUpload,
  uploadQuestionFile,
  UploadRefused,
  type UploadRefusal,
} from '@/questionnaire/upload'

/**
 * The files of one question: the ones already there (name, type and size, a Remove), the ones being sent (a bar, Cancel), the plain refusal of
 * the last one, and the drop zone. Up to 300 MB each, straight to storage in parts. An unfinished upload of this question (the page was
 * reloaded) is named, and picking the same file again carries on from the parts the store already holds.
 */
const props = defineProps<{ def: QDef; files: QFile[]; labelledby: string; label: string }>()
const emit = defineEmits<{ added: [file: QFile]; removed: [] }>()
const { t, locale } = useI18n()

interface Sending {
  id: number
  name: string
  progress: number
  controller: AbortController
}
const sending = ref<Sending[]>([])
const refusal = ref<UploadRefusal | null>(null)
const input = ref<HTMLInputElement | null>(null)
const dropping = ref(false)
const pending = ref(rememberedUpload(props.def.key))
let seq = 0

const limit = computed(() => props.def.maxFiles ?? 10)
const full = computed(() => props.files.length + sending.value.length >= limit.value)
const accept = FILE_EXTENSIONS.map((e) => `.${e}`).join(',')
const maxMb = Math.round(MAX_FILE_BYTES / 1024 / 1024)

function size(bytes: number): string {
  const mb = bytes / 1024 / 1024
  return mb >= 1
    ? `${new Intl.NumberFormat(locale.value, { maximumFractionDigits: mb < 10 ? 1 : 0 }).format(mb)} MB`
    : `${Math.max(1, Math.round(bytes / 1024))} KB`
}

async function send(file: File): Promise<void> {
  const early = precheck(file)
  if (early !== null) {
    refusal.value = early
    return
  }
  if (full.value) {
    refusal.value = 'limit'
    return
  }
  refusal.value = null
  const item: Sending = {
    id: ++seq,
    name: file.name,
    progress: 0,
    controller: new AbortController(),
  }
  sending.value.push(item)
  try {
    const done = await uploadQuestionFile(
      props.def.key,
      file,
      (f) => (item.progress = f),
      item.controller.signal,
    )
    pending.value = null
    emit('added', done)
  } catch (e) {
    if (!(e instanceof DOMException))
      refusal.value = e instanceof UploadRefused ? e.reason : 'failed'
    pending.value = rememberedUpload(props.def.key)
  } finally {
    sending.value = sending.value.filter((s) => s.id !== item.id)
  }
}

function pick(e: Event): void {
  const list = (e.target as HTMLInputElement).files
  for (const f of Array.from(list ?? [])) void send(f)
  if (input.value) input.value.value = ''
}
function drop(e: DragEvent): void {
  dropping.value = false
  for (const f of Array.from(e.dataTransfer?.files ?? [])) void send(f)
}
function cancel(item: Sending): void {
  item.controller.abort()
}
async function discardPending(): Promise<void> {
  const p = pending.value
  if (p !== null) await questionnaireApi.abortFile(p.upload).catch(() => undefined)
  forgetUpload(props.def.key)
  pending.value = null
}
async function remove(file: QFile): Promise<void> {
  try {
    await questionnaireApi.removeFile(file.id)
    emit('removed')
  } catch {
    refusal.value = 'failed'
  }
}
onBeforeUnmount(() => {
  for (const s of sending.value) s.controller.abort()
})
</script>

<template>
  <div class="qn-files" :data-test="`q-${def.key}`">
    <ul v-if="files.length" class="qn-files__list" :aria-labelledby="labelledby">
      <li v-for="f in files" :key="f.id" class="qn-files__item" :data-test="`q-${def.key}-file`">
        <span class="mdi mdi-file-outline qn-files__icon" aria-hidden="true" />
        <span class="qn-files__text">
          <span class="qn-files__name">{{ f.name }}</span>
          <span class="qn-files__meta">{{ f.type.toUpperCase() }} · {{ size(f.size_bytes) }}</span>
        </span>
        <span class="qn-files__pill">{{ t('q.files.uploaded') }}</span>
        <button
          type="button"
          class="qn-files__remove"
          :aria-label="t('q.files.remove', { name: f.name })"
          :data-test="`q-${def.key}-remove`"
          @click="remove(f)"
        >
          <span class="mdi mdi-close" aria-hidden="true" />
        </button>
      </li>
    </ul>

    <ul v-if="sending.length" class="qn-files__list" data-test="q-uploading">
      <li
        v-for="s in sending"
        :key="s.id"
        class="qn-files__item"
        :data-test="`q-${def.key}-sending`"
      >
        <span class="mdi mdi-file-upload-outline qn-files__icon" aria-hidden="true" />
        <span class="qn-files__text">
          <span class="qn-files__name">{{ s.name }}</span>
          <span
            class="qn-files__bar"
            role="progressbar"
            :aria-valuenow="Math.round(s.progress * 100)"
            aria-valuemin="0"
            aria-valuemax="100"
            :aria-label="t('q.files.sending', { name: s.name })"
          >
            <span class="qn-files__fill" :style="{ width: `${Math.round(s.progress * 100)}%` }" />
          </span>
        </span>
        <span class="qn-files__percent" :data-test="`q-${def.key}-percent`"
          >{{ Math.round(s.progress * 100) }}%</span
        >
        <button
          type="button"
          class="qn-link-button"
          :data-test="`q-${def.key}-cancel`"
          @click="cancel(s)"
        >
          {{ t('q.files.cancel') }}
        </button>
      </li>
    </ul>

    <p
      v-if="pending && !sending.length"
      class="qn-hint qn-files__resume"
      :data-test="`q-${def.key}-resume`"
    >
      {{ t('q.files.resume', { name: pending.name }) }}
      <button type="button" class="qn-link-button" @click="discardPending">
        {{ t('q.files.discard') }}
      </button>
    </p>

    <label
      v-if="!full"
      class="qn-files__zone"
      :class="{ 'qn-files__zone--over': dropping }"
      :data-test="`q-${def.key}-zone`"
      @dragover.prevent="dropping = true"
      @dragleave="dropping = false"
      @drop.prevent="drop"
    >
      <input
        ref="input"
        class="qn-files__input"
        type="file"
        multiple
        :accept="accept"
        :aria-label="t('q.files.upload', { what: label })"
        :data-test="`q-${def.key}-input`"
        @change="pick"
      />
      <span class="qn-files__zone-title"
        ><span class="mdi mdi-tray-arrow-up" aria-hidden="true" />
        {{ t('q.files.upload', { what: label }) }}</span
      >
      <span class="qn-hint">{{ t('q.files.types', { mb: maxMb }) }}</span>
    </label>

    <p v-if="refusal" class="qn-error" role="alert" :data-test="`q-${def.key}-refusal`">
      {{ t(`q.files.refusal.${refusal}`, { mb: maxMb, max: limit }) }}
    </p>
  </div>
</template>

<style scoped>
.qn-files {
  display: grid;
  gap: 8px;
}
.qn-files__list {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}
.qn-files__item,
.qn-files__zone {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px;
  border: 1px solid rgb(var(--v-theme-outline));
  border-radius: 8px;
  background: rgb(var(--v-theme-background));
}
.qn-files__zone {
  position: relative;
  flex-direction: column;
  justify-content: center;
  gap: 4px;
  min-height: 72px;
  border-style: dashed;
  cursor: pointer;
}
.qn-files__zone--over,
.qn-files__zone:focus-within {
  border-color: rgb(var(--v-theme-primary));
}
.qn-files__input {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  opacity: 0;
  cursor: pointer;
}
.qn-files__zone-title {
  font-size: 13px;
  color: rgb(var(--v-theme-primary-text));
}
.qn-files__icon {
  font-size: 20px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.qn-files__text {
  display: grid;
  min-width: 0;
  flex: 1;
  gap: 2px;
}
.qn-files__name {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  font-size: 13px;
  font-weight: 500;
}
.qn-files__meta,
.qn-files__percent {
  font-size: 12px;
  color: rgb(var(--v-theme-text-tertiary));
}
.qn-files__pill {
  padding: 2px 8px;
  border-radius: 999px;
  background: rgba(var(--v-theme-success), 0.16);
  font-size: 12px;
  color: rgb(var(--v-theme-success-text));
}
.qn-files__remove {
  border: 0;
  background: none;
  color: rgb(var(--v-theme-text-tertiary));
  cursor: pointer;
}
.qn-files__bar {
  display: block;
  height: 4px;
  overflow: hidden;
  border-radius: 2px;
  background: rgb(var(--v-theme-outline));
}
.qn-files__fill {
  display: block;
  height: 100%;
  background: rgb(var(--v-theme-primary));
}
</style>
