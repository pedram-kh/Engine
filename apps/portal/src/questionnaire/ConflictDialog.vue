<script setup lang="ts">
import { answerLines, formatDate } from '@catalyst/client-view'
import { computed, inject } from 'vue'
import { useI18n } from 'vue-i18n'

import { BY_KEY } from '@/questionnaire/definition'
import { QUESTIONNAIRE_KEY } from '@/questionnaire/useQuestionnaire'

/**
 * Two people of the brand changed the same answer. Nothing is overwritten: this shows the other person's text and name beside mine, and
 * "Keep mine" saves mine over theirs, "Use theirs" drops mine.
 */
const { t, locale } = useI18n()
const qn = inject(QUESTIONNAIRE_KEY)!
const c = computed(() => qn.conflict)
const def = computed(() => (c.value ? BY_KEY[c.value.key] : undefined))
const who = computed(() => c.value?.theirs.answered_by?.name ?? t('q.conflict.someone'))
const lines = (value: unknown): string[] =>
  def.value ? answerLines(def.value.key, def.value.kind, value, (k, n) => t(k, n ?? {})) : []
const theirs = computed(() => lines(c.value?.theirs.value))
const mine = computed(() => lines(c.value?.mine))
const when = computed(() => {
  const at = c.value?.theirs.answered_at
  return at ? formatDate(at, locale.value) : ''
})
</script>

<template>
  <v-dialog :model-value="c !== null" persistent max-width="640" data-test="q-conflict">
    <v-card v-if="c" class="pa-6" role="alertdialog" aria-labelledby="q-conflict-title">
      <h2 id="q-conflict-title" class="text-h6 mb-1">{{ t('q.conflict.title') }}</h2>
      <p class="text-body-2 text-medium-emphasis mb-4">
        {{ t('q.conflict.body', { name: who }) }}
      </p>
      <div class="qn-conflict__cols">
        <div class="qn-conflict__col" data-test="q-conflict-theirs">
          <p class="qn-conflict__who">
            {{ who }}<span v-if="when"> · {{ when }}</span>
          </p>
          <p v-for="(l, i) in theirs" :key="i" class="qn-conflict__text">{{ l }}</p>
          <p v-if="!theirs.length" class="qn-conflict__text qn-hint">{{ t('q.conflict.empty') }}</p>
        </div>
        <div class="qn-conflict__col" data-test="q-conflict-mine">
          <p class="qn-conflict__who">{{ t('q.conflict.you') }}</p>
          <p v-for="(l, i) in mine" :key="i" class="qn-conflict__text">{{ l }}</p>
          <p v-if="!mine.length" class="qn-conflict__text qn-hint">{{ t('q.conflict.empty') }}</p>
        </div>
      </div>
      <div class="d-flex justify-end ga-2 mt-5">
        <v-btn variant="outlined" data-test="q-conflict-theirs-btn" @click="qn.useTheirs()">{{
          t('q.conflict.useTheirs')
        }}</v-btn>
        <v-btn
          color="primary"
          variant="flat"
          data-test="q-conflict-mine-btn"
          @click="qn.keepMine()"
          >{{ t('q.conflict.keepMine') }}</v-btn
        >
      </div>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.qn-conflict__cols {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
}
.qn-conflict__col {
  padding: 12px;
  border: 1px solid rgb(var(--v-theme-outline));
  border-radius: 8px;
  background: rgb(var(--v-theme-background));
  min-width: 0;
}
.qn-conflict__who {
  margin: 0 0 6px;
  font-size: 12px;
  font-weight: 600;
  color: rgb(var(--v-theme-on-surface-variant));
}
.qn-conflict__text {
  margin: 0 0 4px;
  font-size: 14px;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
@media (max-width: 600px) {
  .qn-conflict__cols {
    grid-template-columns: 1fr;
  }
}
</style>
