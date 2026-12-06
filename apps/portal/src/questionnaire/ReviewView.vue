<script setup lang="ts">
import { answerLines } from '@catalyst/client-view'
import { computed, inject, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { inSection, SECTIONS, type SectionKey } from '@/questionnaire/definition'
import { QUESTIONNAIRE_KEY } from '@/questionnaire/useQuestionnaire'

/**
 * "Check your answers": every section with each question marked Complete, Needs answer or Skipped (optional), the answer in plain text, and an
 * Edit that goes back to the section. Submitting with answers missing is allowed and says so first; nothing is held back.
 */
const emit = defineEmits<{ edit: [section: SectionKey]; submitted: [] }>()
const { t } = useI18n()
const qn = inject(QUESTIONNAIRE_KEY)!

const missing = computed(() => SECTIONS.reduce((n, s) => n + qn.missingIn(s).length, 0))
const confirming = ref(false)

function status(key: string, required: boolean): 'complete' | 'needs' | 'skipped' {
  if (qn.question(key)?.answered === true) return 'complete'
  return required ? 'needs' : 'skipped'
}
const sections = computed(() =>
  SECTIONS.map((s) => ({
    key: s,
    questions: inSection(s).map((d) => {
      const q = qn.question(d.key)
      return {
        key: d.key,
        state: status(d.key, d.required),
        lines: answerLines(d.key, d.kind, q?.value, (k, n) => t(k, n ?? {})),
        files: q?.files.length ?? 0,
      }
    }),
  })),
)

async function submit(): Promise<void> {
  if (missing.value > 0 && !confirming.value) {
    confirming.value = true
    return
  }
  if (await qn.submit()) emit('submitted')
}
</script>

<template>
  <div class="qn-review" data-test="q-review">
    <section
      v-for="s in sections"
      :key="s.key"
      class="qn-review__section"
      :data-test="`review-${s.key}`"
    >
      <header class="qn-review__head">
        <h3 class="qn-review__title">{{ t(`cv.q.section.${s.key}.title`) }}</h3>
        <button
          type="button"
          class="qn-link-button"
          :data-test="`review-edit-${s.key}`"
          @click="emit('edit', s.key)"
        >
          {{ t('q.review.edit') }}
        </button>
      </header>
      <ul class="qn-review__list">
        <li
          v-for="q in s.questions"
          :key="q.key"
          class="qn-review__q"
          :data-test="`review-q-${q.key}`"
          :data-state="q.state"
        >
          <div class="qn-review__label">
            <span>{{ t(`cv.q.question.${q.key}.label`) }}</span>
            <span class="qn-review__pill" :class="`qn-review__pill--${q.state}`">{{
              t(`q.review.${q.state}`)
            }}</span>
          </div>
          <p v-for="(l, i) in q.lines" :key="i" class="qn-review__answer">{{ l }}</p>
          <p v-if="q.files" class="qn-hint">{{ t('q.review.files', { n: q.files }) }}</p>
        </li>
      </ul>
    </section>

    <div class="qn-review__submit">
      <p v-if="missing > 0" class="qn-review__warn" data-test="q-missing-note">
        {{
          confirming
            ? t('q.review.missingConfirm', { n: missing })
            : t('q.review.missing', { n: missing })
        }}
      </p>
      <p v-if="qn.submitFailed" class="qn-error" role="alert" data-test="q-submit-error">
        {{ t('q.review.failed') }}
      </p>
      <v-btn
        color="primary"
        variant="flat"
        :loading="qn.submitting"
        data-test="q-submit"
        @click="submit"
        >{{ missing > 0 ? t('q.review.submitAnyway') : t('q.review.submit') }}</v-btn
      >
      <v-btn
        v-if="confirming"
        variant="text"
        data-test="q-submit-cancel"
        @click="confirming = false"
        >{{ t('q.review.keepEditing') }}</v-btn
      >
    </div>
  </div>
</template>

<style scoped>
.qn-review__section {
  margin-bottom: 24px;
}
.qn-review__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding-bottom: 8px;
  border-bottom: 1px solid rgb(var(--v-theme-border-color));
}
.qn-review__title {
  margin: 0;
  font-size: 15px;
  font-weight: 600;
}
.qn-review__list {
  margin: 0;
  padding: 0;
  list-style: none;
}
.qn-review__q {
  padding: 10px 0;
  border-bottom: 1px solid rgb(var(--v-theme-border-color));
}
.qn-review__label {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  font-size: 13px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.qn-review__answer {
  margin: 4px 0 0;
  font-size: 14px;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.qn-review__pill {
  flex: none;
  padding: 2px 8px;
  border-radius: 999px;
  font-size: 12px;
}
.qn-review__pill--complete {
  background: rgba(var(--v-theme-success), 0.16);
  color: rgb(var(--v-theme-success-text));
}
.qn-review__pill--needs {
  background: rgba(var(--v-theme-warning), 0.16);
  color: rgb(var(--v-theme-warning-text));
}
.qn-review__pill--skipped {
  background: rgb(var(--v-theme-surface-bright));
  color: rgb(var(--v-theme-text-tertiary));
}
.qn-review__submit {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
}
.qn-review__warn {
  flex: 1 1 100%;
  margin: 0;
  font-size: 14px;
  color: rgb(var(--v-theme-warning-text));
}
</style>
