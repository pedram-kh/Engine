<script setup lang="ts">
/**
 * PL-7.1 (P7, Q11) — the brand page's Editing kit: the files the editors get with every job of this brand (music, logo, fonts, end
 * card, anything else). Any file type up to 500 MB, sent with the existing uploader (`kitUpload.ts`); listed, downloaded (one short
 * link asked for at that moment) and removed. Never opened or previewed by us.
 *
 * Admin and manager upload and remove; staff see the list and download. Drawn by the brand page only while `features.editing` is on
 * (a zero-or-one list there: with the flag off nothing is added, not even a comment node, and no `editing/*` request is made).
 */
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  EDITING_KIT_KINDS,
  formatFileSize,
  type EditingKitFile,
  type EditingKitKind,
} from '@catalyst/api-client'

import { editingApi } from '@/modules/editing/api/editing.api'
import { editingErrorKey } from '@/modules/editing/editingErrors'
import { followLink } from '@/modules/editing/jobView'
import { KIT_MAX_BYTES, uploadKitFile } from '@/modules/editing/kitUpload'

const props = defineProps<{ agencyId: string; brandId: string; canManage: boolean }>()

const { t } = useI18n()

const files = ref<EditingKitFile[]>([])
const state = ref<'loading' | 'ready' | 'error'>('loading')
const kind = ref<EditingKitKind>('logo')
const uploading = ref<{ name: string; percent: number } | null>(null)
const actionError = ref<string | null>(null)
const removing = ref<EditingKitFile | null>(null)
const input = ref<HTMLInputElement | null>(null)
let controller: AbortController | null = null

const kinds = EDITING_KIT_KINDS.map((k) => ({ value: k, title: t(`app.editing.kit.kind.${k}`) }))

async function load(): Promise<void> {
  state.value = 'loading'
  try {
    files.value = await editingApi.kit(props.agencyId, props.brandId)
    state.value = 'ready'
  } catch {
    state.value = 'error'
  }
}

function pick(): void {
  input.value?.click()
}

async function onFile(e: Event): Promise<void> {
  const el = e.target as HTMLInputElement
  const file = el.files?.[0]
  el.value = ''
  if (file === undefined) return
  await send(file)
}

async function send(file: File): Promise<void> {
  actionError.value = null
  if (file.size > KIT_MAX_BYTES) {
    actionError.value = t('app.editing.kit.tooLarge')
    return
  }
  controller = new AbortController()
  uploading.value = { name: file.name, percent: 0 }
  try {
    const made = await uploadKitFile(
      props.agencyId,
      props.brandId,
      file,
      kind.value,
      (p) => {
        if (uploading.value !== null)
          uploading.value.percent = p.total === 0 ? 0 : Math.floor((p.bytes / p.total) * 100)
      },
      controller.signal,
    )
    files.value = [made, ...files.value.filter((f) => f.id !== made.id)]
  } catch (err) {
    if (!controller.signal.aborted) actionError.value = t(editingErrorKey(err))
  } finally {
    uploading.value = null
    controller = null
  }
}

function cancelUpload(): void {
  controller?.abort()
}

async function download(f: EditingKitFile): Promise<void> {
  actionError.value = null
  try {
    followLink((await editingApi.kitLink(props.agencyId, f.id)).url)
  } catch (err) {
    actionError.value = t(editingErrorKey(err))
  }
}

async function confirmRemove(): Promise<void> {
  const f = removing.value
  if (f === null) return
  actionError.value = null
  try {
    await editingApi.kitRemove(props.agencyId, f.id)
    files.value = files.value.filter((x) => x.id !== f.id)
  } catch (err) {
    actionError.value = t(editingErrorKey(err))
  } finally {
    removing.value = null
  }
}

onMounted(load)
onBeforeUnmount(() => controller?.abort())
</script>

<template>
  <section class="agency-card" data-test="brand-editing-kit">
    <div class="agency-panel__head">
      <div>
        <h2 class="agency-card__title">{{ t('app.editing.kit.title') }}</h2>
        <p class="agency-panel__subtitle">{{ t('app.editing.kit.subtitle') }}</p>
      </div>
    </div>

    <div v-if="canManage" class="kit__add" data-test="brand-editing-kit-add">
      <v-select
        v-model="kind"
        :items="kinds"
        :label="t('app.editing.kit.kindLabel')"
        density="compact"
        variant="outlined"
        hide-details
        class="kit__kind"
        data-test="brand-editing-kit-kind"
      />
      <v-btn
        variant="outlined"
        prepend-icon="mdi-upload"
        :disabled="uploading !== null"
        data-test="brand-editing-kit-upload"
        @click="pick"
      >
        {{ t('app.editing.kit.upload') }}
      </v-btn>
      <input
        ref="input"
        type="file"
        class="d-none"
        data-test="brand-editing-kit-input"
        @change="onFile"
      />
    </div>
    <p v-if="canManage" class="text-caption text-medium-emphasis mt-1 mb-3">
      {{ t('app.editing.kit.limit') }}
    </p>

    <div v-if="uploading" class="kit__progress" data-test="brand-editing-kit-progress">
      <div class="d-flex align-center ga-2">
        <span class="text-body-2 kit__name">{{ uploading.name }}</span>
        <v-spacer />
        <span class="text-caption">{{ uploading.percent }}%</span>
        <v-btn size="small" variant="text" class="text-none" @click="cancelUpload">
          {{ t('app.editing.kit.cancel') }}
        </v-btn>
      </div>
      <v-progress-linear :model-value="uploading.percent" color="primary" rounded />
    </div>

    <v-alert
      v-if="actionError"
      type="error"
      variant="tonal"
      density="compact"
      class="mb-3"
      data-test="brand-editing-kit-error"
    >
      {{ actionError }}
    </v-alert>

    <v-skeleton-loader v-if="state === 'loading'" type="list-item@2" />
    <div v-else-if="state === 'error'" class="text-body-2" role="alert">
      {{ t('app.editing.errors.load') }}
      <v-btn variant="text" size="small" class="text-none" @click="load">
        {{ t('app.editing.tryAgain') }}
      </v-btn>
    </div>
    <p
      v-else-if="files.length === 0"
      class="agency-panel__empty"
      data-test="brand-editing-kit-empty"
    >
      {{ t('app.editing.files.noKit') }}
    </p>
    <ul v-else class="kit__list">
      <li v-for="f in files" :key="f.id" class="kit__row" :data-test="`brand-editing-kit-${f.id}`">
        <v-icon icon="mdi-file-outline" size="20" class="text-medium-emphasis" />
        <div class="kit__meta">
          <div class="text-body-2 font-weight-medium kit__name">{{ f.name }}</div>
          <div class="text-caption text-medium-emphasis">
            {{ t(`app.editing.kit.kind.${f.kind}`) }}
            <template v-if="f.bytes !== null"> · {{ formatFileSize(f.bytes) }}</template>
            <template v-if="f.status !== 'ready'"> · {{ t('app.editing.kit.notReady') }}</template>
          </div>
        </div>
        <v-btn
          v-if="f.status === 'ready'"
          size="small"
          variant="text"
          class="text-none"
          prepend-icon="mdi-download"
          :data-test="`brand-editing-kit-download-${f.id}`"
          @click="download(f)"
        >
          {{ t('app.editing.job.download') }}
        </v-btn>
        <v-btn
          v-if="canManage"
          size="small"
          variant="text"
          color="error"
          class="text-none"
          :data-test="`brand-editing-kit-remove-${f.id}`"
          @click="removing = f"
        >
          {{ t('app.editing.kit.remove') }}
        </v-btn>
      </li>
    </ul>

    <v-dialog
      :model-value="removing !== null"
      max-width="420"
      @update:model-value="(v: boolean) => (v ? null : (removing = null))"
    >
      <v-card v-if="removing" data-test="brand-editing-kit-remove-dialog">
        <v-card-title class="text-h6 pa-4">{{ t('app.editing.kit.removeTitle') }}</v-card-title>
        <v-card-text>{{ t('app.editing.kit.removeBody', { name: removing.name }) }}</v-card-text>
        <v-card-actions class="px-4 pb-4">
          <v-spacer />
          <v-btn variant="text" class="text-none" @click="removing = null">
            {{ t('app.editing.kit.cancel') }}
          </v-btn>
          <v-btn
            color="error"
            variant="flat"
            class="text-none"
            data-test="brand-editing-kit-remove-confirm"
            @click="confirmRemove"
          >
            {{ t('app.editing.kit.remove') }}
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </section>
</template>

<style scoped>
.kit__add {
  display: flex;
  gap: 8px;
  align-items: center;
  flex-wrap: wrap;
}
.kit__kind {
  max-width: 200px;
}
.kit__list {
  list-style: none;
  padding: 0;
  margin: 0;
}
.kit__row {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 8px 0;
  border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
.kit__meta {
  flex: 1;
  min-width: 0;
}
.kit__name {
  overflow-wrap: anywhere;
}
.kit__progress {
  margin-bottom: 12px;
}
</style>
