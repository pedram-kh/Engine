<script setup lang="ts">
/**
 * PL-6X.2 — "Request a file" and the list of requests, inside the Client files card of the brand page. Admin and manager (on an active brand)
 * ask for a file by a short title and withdraw an open request; staff see the list without the actions. A request is open, fulfilled (with
 * the file and who sent it) or withdrawn; it never reopens. The page mounts this from a one-item `v-for` on `features.client_onboarding`, so
 * with the flag off no node is added, not even a comment.
 *
 * No design frame exists for this part; it is built from the Brand page's own panel, pill and dialog styles.
 */
import AgencyStatusPill from '@/modules/agency/components/AgencyStatusPill.vue'
import { ApiError, formatDateTime } from '@catalyst/api-client'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { fileRequestsApi } from '../api/fileRequests.api'
import type { FileRequestResource } from '../api/fileRequests.api'

const props = defineProps<{
  agencyId: string
  brandId: string
  /** Admin or manager, and the brand is active. */
  canManage: boolean
}>()

const { t, locale } = useI18n()

const TITLE_MAX = 120
const requests = ref<FileRequestResource[]>([])
const loading = ref(true)
const error = ref<string | null>(null)
const actionError = ref<string | null>(null)
const busyId = ref<string | null>(null)

const open = ref(false)
const title = ref('')
const submitted = ref(false)
const sending = ref(false)
const formError = ref<string | null>(null)

const titleError = computed(() =>
  submitted.value && title.value.trim() === '' ? t('app.fileRequests.errors.invalid') : '',
)

const CODE_KEYS: Record<string, string> = {
  request_invalid: 'app.fileRequests.errors.invalid',
  too_many_open_requests: 'app.fileRequests.errors.tooManyOpen',
  too_many_requests_today: 'app.fileRequests.errors.tooManyToday',
  no_client_person: 'app.fileRequests.errors.noPerson',
  request_not_open: 'app.fileRequests.errors.notOpen',
  brand_archived: 'app.fileRequests.errors.archived',
}
function messageFor(err: unknown): string {
  if (err instanceof ApiError) {
    const key = CODE_KEYS[err.code]
    if (key !== undefined) return t(key)
  }
  return t('app.fileRequests.errors.generic')
}

async function load(): Promise<void> {
  loading.value = true
  error.value = null
  try {
    requests.value = (await fileRequestsApi.list(props.agencyId, props.brandId)).data
  } catch {
    error.value = t('app.fileRequests.errors.load')
  } finally {
    loading.value = false
  }
}

function openDialog(): void {
  title.value = ''
  submitted.value = false
  formError.value = null
  open.value = true
}

async function submit(): Promise<void> {
  submitted.value = true
  if (title.value.trim() === '' || sending.value) return
  sending.value = true
  formError.value = null
  try {
    const res = await fileRequestsApi.create(props.agencyId, props.brandId, {
      title: title.value.trim(),
    })
    requests.value = [res.data, ...requests.value]
    open.value = false
  } catch (e) {
    formError.value = messageFor(e)
  } finally {
    sending.value = false
  }
}

async function withdraw(r: FileRequestResource): Promise<void> {
  busyId.value = r.id
  actionError.value = null
  try {
    const res = await fileRequestsApi.withdraw(props.agencyId, props.brandId, r.id)
    requests.value = requests.value.map((x) => (x.id === r.id ? res.data : x))
  } catch (e) {
    actionError.value = messageFor(e)
    // A request that was answered a moment ago: show its real state.
    await load()
  } finally {
    busyId.value = null
  }
}

const tone = (s: FileRequestResource['status']): 'warning' | 'success' | 'neutral' =>
  s === 'open' ? 'warning' : s === 'fulfilled' ? 'success' : 'neutral'
const when = (iso: string): string => formatDateTime(iso, locale.value, { dateStyle: 'medium' })

onMounted(load)
defineExpose({ load })
</script>

<template>
  <div class="brand-requests" data-test="brand-requests">
    <div class="agency-panel__head">
      <h3 class="text-subtitle-1 font-weight-medium">{{ t('app.fileRequests.title') }}</h3>
      <v-btn
        v-if="canManage"
        variant="outlined"
        size="small"
        prepend-icon="mdi-file-question-outline"
        data-test="brand-requests-new"
        @click="openDialog"
      >
        {{ t('app.fileRequests.request') }}
      </v-btn>
    </div>

    <v-alert
      v-if="actionError"
      type="error"
      variant="tonal"
      data-test="brand-requests-action-error"
    >
      {{ actionError }}
    </v-alert>
    <v-skeleton-loader
      v-if="loading"
      type="list-item-two-line"
      data-test="brand-requests-loading"
    />
    <v-alert v-else-if="error" type="error" variant="tonal" data-test="brand-requests-error">
      {{ error }}
    </v-alert>
    <p
      v-else-if="requests.length === 0"
      class="agency-panel__empty"
      data-test="brand-requests-empty"
    >
      {{ t('app.fileRequests.empty') }}
    </p>
    <ul v-else class="brand-requests__list">
      <li
        v-for="r in requests"
        :key="r.id"
        class="brand-requests__row"
        :data-test="`brand-request-${r.id}`"
      >
        <div class="brand-requests__main">
          <div class="font-weight-medium">{{ r.title }}</div>
          <div class="text-caption text-medium-emphasis">
            {{
              t('app.fileRequests.askedBy', {
                name: r.requested_by ?? t('app.files.unknownUploader'),
                date: when(r.requested_at),
              })
            }}
          </div>
          <div
            v-for="f in r.files"
            :key="f.id"
            class="text-caption"
            :data-test="`brand-request-file-${r.id}-${f.id}`"
          >
            {{
              t('app.fileRequests.answeredWith', {
                file: f.name,
                person: f.uploaded_by ?? t('app.files.unknownUploader'),
              })
            }}
          </div>
        </div>
        <AgencyStatusPill
          :tone="tone(r.status)"
          :label="t(`app.fileRequests.status.${r.status}`)"
          :data-test="`brand-request-status-${r.id}`"
        />
        <v-btn
          v-if="canManage && r.status === 'open'"
          variant="text"
          size="small"
          :loading="busyId === r.id"
          :data-test="`brand-request-withdraw-${r.id}`"
          @click="withdraw(r)"
        >
          {{ t('app.fileRequests.withdraw') }}
        </v-btn>
      </li>
    </ul>

    <v-dialog v-model="open" max-width="440" data-test="brand-requests-dialog">
      <v-card>
        <v-card-title class="text-h6 pa-4">{{ t('app.fileRequests.request') }}</v-card-title>
        <v-card-text>
          <form novalidate @submit.prevent="submit">
            <v-text-field
              v-model="title"
              :label="t('app.fileRequests.label')"
              :hint="t('app.fileRequests.hint')"
              persistent-hint
              :error-messages="titleError"
              :maxlength="TITLE_MAX"
              :counter="TITLE_MAX"
              autocomplete="off"
              data-test="brand-requests-title"
            />
            <v-alert
              v-if="formError"
              type="error"
              variant="tonal"
              class="mt-3"
              data-test="brand-requests-form-error"
            >
              {{ formError }}
            </v-alert>
            <button type="submit" class="d-none" tabindex="-1" aria-hidden="true" />
          </form>
        </v-card-text>
        <v-card-actions class="px-4 pb-4">
          <v-spacer />
          <v-btn variant="text" :disabled="sending" @click="open = false">
            {{ t('app.fileRequests.cancel') }}
          </v-btn>
          <v-btn
            color="primary"
            variant="flat"
            :loading="sending"
            data-test="brand-requests-send"
            @click="submit"
          >
            {{ t('app.fileRequests.send') }}
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<style scoped>
.brand-requests {
  margin-bottom: 16px;
}
.brand-requests__list {
  margin: 0;
  padding: 0;
  list-style: none;
}
.brand-requests__row {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 10px 0;
  border-bottom: 1px solid rgb(var(--v-theme-border-color));
}
.brand-requests__row:last-child {
  border-bottom: 0;
}
.brand-requests__main {
  flex: 1 1 auto;
  min-width: 0;
  overflow-wrap: anywhere;
}
</style>
