<script setup lang="ts">
/**
 * PL-6X.1 — the answers of a brand's onboarding questionnaire, section by section (the agency reads; the client writes). Each question shows
 * who answered it, "Skipped" or "Not answered" when there is no answer, the files the client uploaded beside it, and its comments in the
 * PL-5 panel (the agency's "Visible to the client" frame). "Use as starting USPs" adds the USP rows to a wave the agency picks.
 */
import { ApiError, formatDateTime } from '@catalyst/api-client'
import {
  answerLines,
  QuestionThread,
  questionActions,
  questionAnchor,
  registerClientViewMessages,
} from '@catalyst/client-view'
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, useRoute } from 'vue-router'

import { useAgencyStore } from '@/core/stores/useAgencyStore'
import AgencyPageHeader from '@/modules/agency/components/AgencyPageHeader.vue'
import { wavesApi } from '@/modules/waves/api/waves.api'
import { brandFilesApi } from '../api/brandFiles.api'
import {
  questionnaireApi,
  questionnaireCommentIo,
  type QFile,
  type QQuestion,
  type QuestionnaireState,
  type UspsResult,
} from '../api/questionnaire.api'
import type { WaveResource } from '@catalyst/api-client'

const SECTIONS = [
  'business',
  'goals',
  'audience',
  'voice',
  'product',
  'history',
  'proof',
  'access',
] as const

const { t, locale, mergeLocaleMessage } = useI18n()
const route = useRoute()
const agencyStore = useAgencyStore()
const brandId = String(route.params['ulid'])
const agencyId = computed(() => agencyStore.currentAgencyId ?? '')
const canUseUsps = computed(
  () => agencyStore.currentRole === 'agency_admin' || agencyStore.currentRole === 'agency_manager',
)

const state = ref<QuestionnaireState | null>(null)
const loading = ref(true)
const failed = ref(false)

const commentsApi = computed(() => ({
  actions: questionActions(questionnaireCommentIo(agencyId.value, brandId, agencyStore.isAdmin), {
    side: 'agency',
    canRemoveText: agencyStore.isAdmin,
  }),
}))

const date = (iso: string | null): string =>
  iso === null ? '' : formatDateTime(iso, locale.value, { dateStyle: 'medium' })

async function load(): Promise<void> {
  loading.value = true
  failed.value = false
  try {
    state.value = await questionnaireApi.show(agencyId.value, brandId)
  } catch {
    failed.value = true
  } finally {
    loading.value = false
  }
}

const bySection = computed(() =>
  SECTIONS.map((s) => ({
    key: s,
    questions: (state.value?.questions ?? []).filter((q) => q.section === s),
  })),
)
const lines = (q: QQuestion): string[] =>
  answerLines(q.key, q.kind, q.value, (k, n) => t(k, n ?? {}))
const whoName = (q: QQuestion): string | null => {
  const w = q.answered_by
  if (w === null) return null
  return w.former || w.name === null ? t('app.questionnaire.answers.former') : w.name
}
function status(q: QQuestion): 'answered' | 'skipped' | 'missing' {
  if (q.answered) return 'answered'
  return q.required ? 'missing' : 'skipped'
}
function size(bytes: number): string {
  const mb = bytes / 1024 / 1024
  return mb >= 1
    ? `${new Intl.NumberFormat(locale.value, { maximumFractionDigits: mb < 10 ? 1 : 0 }).format(mb)} MB`
    : `${Math.max(1, Math.round(bytes / 1024))} KB`
}
const submittedText = computed(() => {
  const s = state.value
  if (s === null || s.state !== 'submitted') return null
  const name = s.submitted_by?.name
  return name
    ? t('app.questionnaire.answers.submittedBy', { date: date(s.submitted_at), name })
    : t('app.questionnaire.answers.submitted', { date: date(s.submitted_at) })
})

// Files: a fresh signed address each click, never shown or kept.
const downloadFailed = ref<string | null>(null)
async function download(file: QFile): Promise<void> {
  downloadFailed.value = null
  try {
    const r = await brandFilesApi.show(agencyId.value, brandId, file.id)
    const url = r.data.attributes.download_url
    if (typeof url === 'string') window.open(url, '_blank', 'noopener')
  } catch {
    downloadFailed.value = file.id
  }
}

// "Use as starting USPs"
const waves = ref<WaveResource[]>([])
const wave = ref<string | null>(null)
const adding = ref(false)
const uspResult = ref<{ kind: 'ok' | 'error'; text: string } | null>(null)
async function loadWaves(): Promise<void> {
  try {
    waves.value = (await wavesApi.list(agencyId.value, brandId, { per_page: 25 })).data
  } catch {
    waves.value = []
  }
}
const USP_MAX = 6
function skippedText(r: UspsResult): string {
  const reasons = [...new Set(r.skipped.map((s) => s.reason))]
  return reasons.map((x) => t(`app.questionnaire.usps.reason.${x}`, { max: USP_MAX })).join('; ')
}
async function addUsps(): Promise<void> {
  if (wave.value === null) return
  adding.value = true
  uspResult.value = null
  try {
    const r = await questionnaireApi.useUsps(agencyId.value, brandId, wave.value)
    uspResult.value = {
      kind: 'ok',
      text:
        r.skipped.length === 0
          ? t('app.questionnaire.usps.added', { n: r.added.length })
          : t('app.questionnaire.usps.addedSkipped', {
              added: r.added.length,
              skipped: r.skipped.length,
              why: skippedText(r),
            }),
    }
  } catch (e) {
    uspResult.value = {
      kind: 'error',
      text:
        e instanceof ApiError && e.code.includes('no_usps')
          ? t('app.questionnaire.usps.none')
          : t('app.questionnaire.usps.failed'),
    }
  } finally {
    adding.value = false
  }
}

const target = { global: { mergeLocaleMessage } }
onMounted(async () => {
  void registerClientViewMessages(target, locale.value)
  await load()
  void loadWaves()
})
watch(locale, (l) => void registerClientViewMessages(target, l))
</script>

<template>
  <div class="agency-page" data-test="brand-questionnaire-page">
    <AgencyPageHeader
      :title="t('app.questionnaire.answers.title')"
      title-test="questionnaire-heading"
    >
      <template #actions>
        <RouterLink
          :to="{ name: 'brands.detail', params: { ulid: brandId } }"
          data-test="questionnaire-back"
          >{{ t('app.questionnaire.answers.back') }}</RouterLink
        >
      </template>
    </AgencyPageHeader>

    <v-skeleton-loader
      v-if="loading && state === null"
      type="article"
      data-test="questionnaire-page-loading"
    />
    <v-alert v-else-if="failed" type="error" variant="tonal" data-test="questionnaire-page-error">
      {{ t('app.questionnaire.panel.errors.loadFailed') }}
    </v-alert>
    <section
      v-else-if="state?.state === 'unsent'"
      class="agency-card"
      data-test="questionnaire-unsent"
    >
      <p class="ma-0">{{ t('app.questionnaire.answers.unsent') }}</p>
    </section>
    <template v-else-if="state">
      <section class="agency-card" data-test="questionnaire-summary">
        <p class="ma-0 font-weight-medium" data-test="questionnaire-progress">
          {{
            t('app.questionnaire.answers.of', {
              done: state.progress.answered,
              total: state.progress.total,
            })
          }}
        </p>
        <p
          v-if="submittedText"
          class="agency-field__text mt-1 mb-0"
          data-test="questionnaire-submitted"
        >
          {{ submittedText }}
        </p>
        <p
          v-if="state.state === 'submitted' && state.changed_after_submit_at"
          class="agency-field__text mt-1 mb-0"
          data-test="questionnaire-changed"
        >
          {{
            t('app.questionnaire.answers.changed', { date: date(state.changed_after_submit_at) })
          }}
        </p>
      </section>

      <section
        v-for="s in bySection"
        :key="s.key"
        class="agency-card qa-section"
        :data-test="`answers-${s.key}`"
      >
        <h2 class="agency-card__title qa-section__title">{{ t(`cv.q.section.${s.key}.title`) }}</h2>
        <article
          v-for="q in s.questions"
          :key="q.key"
          class="qa"
          :data-test="`answer-${q.key}`"
          :data-status="status(q)"
        >
          <header class="qa__head">
            <h3 class="qa__label">{{ t(`cv.q.question.${q.key}.label`) }}</h3>
            <span
              class="qa__pill"
              :class="`qa__pill--${status(q)}`"
              :data-test="`answer-${q.key}-status`"
            >
              {{ t(`app.questionnaire.answers.status.${status(q)}`) }}
            </span>
          </header>
          <p v-for="(l, i) in lines(q)" :key="i" class="qa__text">{{ l }}</p>
          <p v-if="whoName(q)" class="qa__meta" :data-test="`answer-${q.key}-by`">
            {{ t('app.questionnaire.answers.answeredBy', { name: whoName(q) }) }}
          </p>
          <ul v-if="q.files.length" class="qa__files">
            <li
              v-for="f in q.files"
              :key="f.id"
              class="qa__file"
              :data-test="`answer-${q.key}-file`"
            >
              <span class="qa__file-name">{{ f.name }}</span>
              <span class="qa__meta">{{ f.type.toUpperCase() }} · {{ size(f.size_bytes) }}</span>
              <v-btn
                size="x-small"
                variant="text"
                :data-test="`answer-${q.key}-download`"
                @click="download(f)"
                >{{ t('app.questionnaire.answers.download') }}</v-btn
              >
              <span v-if="downloadFailed === f.id" class="text-error text-body-2" role="alert">{{
                t('app.questionnaire.answers.downloadFailed')
              }}</span>
            </li>
          </ul>
          <div
            v-if="canUseUsps && q.key === 'usps' && q.answered"
            class="qa__usps d-flex flex-wrap align-center ga-3"
            data-test="questionnaire-usps"
          >
            <v-select
              v-model="wave"
              :items="waves.map((w) => ({ title: w.attributes.name, value: w.id }))"
              :label="t('app.questionnaire.usps.wave')"
              :placeholder="
                waves.length
                  ? t('app.questionnaire.usps.pick')
                  : t('app.questionnaire.usps.noWaves')
              "
              :disabled="waves.length === 0"
              density="compact"
              hide-details
              style="max-width: 320px"
              data-test="questionnaire-usps-wave"
            />
            <v-btn
              color="primary"
              variant="flat"
              prepend-icon="mdi-playlist-plus"
              :disabled="wave === null"
              :loading="adding"
              data-test="questionnaire-usps-run"
              @click="addUsps"
              >{{ t('app.questionnaire.usps.run') }}</v-btn
            >
          </div>
          <p
            v-if="uspResult && q.key === 'usps'"
            class="text-body-2 mt-2 mb-0"
            :class="uspResult.kind === 'error' ? 'text-error' : ''"
            :role="uspResult.kind === 'error' ? 'alert' : 'status'"
            data-test="questionnaire-usps-result"
          >
            {{ uspResult.text }}
          </p>
          <QuestionThread
            variant="agency"
            :api="commentsApi"
            :anchor="questionAnchor(q.key)"
            :counts="{ open: q.open_threads, resolved: 0 }"
            @changed="load"
          />
        </article>
      </section>
    </template>
  </div>
</template>

<style scoped>
.qa-section__title {
  margin-bottom: 16px;
  padding-bottom: 10px;
  border-bottom: 2px solid rgb(var(--v-theme-border-color));
  font-size: 18px;
}
.qa-section {
  margin-bottom: 32px;
}
/* A6: each question is ONE framed block: question, answer, who answered, and the small comment icon (its thread opens inside this frame). */
.qa {
  margin-bottom: 12px;
  padding: 14px 16px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 10px;
  background: rgb(var(--v-theme-surface));
}
.qa__usps {
  margin-top: 12px;
}
.qa__head {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 12px;
}
.qa__label {
  margin: 0;
  font-size: 14px;
  font-weight: 600;
}
.qa__text {
  margin: 6px 0 0;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.qa__meta {
  margin: 4px 0 0;
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.qa__pill {
  flex: none;
  padding: 2px 8px;
  border-radius: 999px;
  font-size: 12px;
}
.qa__pill--answered {
  background: rgba(var(--v-theme-success), 0.16);
}
.qa__pill--missing {
  background: rgba(var(--v-theme-warning), 0.16);
}
.qa__pill--skipped {
  background: rgb(var(--v-theme-surface-variant));
}
.qa__files {
  margin: 8px 0 0;
  padding: 0;
  list-style: none;
}
.qa__file {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}
.qa__file-name {
  font-size: 13px;
  overflow-wrap: anywhere;
}
</style>
