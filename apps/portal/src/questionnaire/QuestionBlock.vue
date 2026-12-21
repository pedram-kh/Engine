<script setup lang="ts">
import { computed, inject, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'

import ChoiceInput from '@/questionnaire/inputs/ChoiceInput.vue'
import FilesInput from '@/questionnaire/inputs/FilesInput.vue'
import LinkInput from '@/questionnaire/inputs/LinkInput.vue'
import NumberInput from '@/questionnaire/inputs/NumberInput.vue'
import PeopleInput from '@/questionnaire/inputs/PeopleInput.vue'
import RowsInput from '@/questionnaire/inputs/RowsInput.vue'
import SliderInput from '@/questionnaire/inputs/SliderInput.vue'
import TextInput from '@/questionnaire/inputs/TextInput.vue'
import QuestionComments from '@/questionnaire/QuestionComments.vue'
import { answeredByText } from '@/questionnaire/answeredBy'
import { QUESTIONNAIRE_KEY } from '@/questionnaire/useQuestionnaire'
import { BY_KEY } from '@/questionnaire/definition'
import { session } from '@/stores/session'

/**
 * One question: its label (with "Optional" when it may be skipped), the hint, the input for its kind, the plain refusal of the value (a link
 * that is not https, a number out of range), who answered it when that was someone else, and its comments.
 */
const props = defineProps<{ questionKey: string }>()
const emit = defineEmits<{ unauthorized: [] }>()
const { t, te } = useI18n()
const qn = inject(QUESTIONNAIRE_KEY)!

const def = computed(() => BY_KEY[props.questionKey]!)
const q = computed(() => qn.question(props.questionKey))
const labelId = computed(() => `q-label-${props.questionKey}`)
const error = computed(() => qn.fieldErrors[props.questionKey])
const errorText = computed(() =>
  te(`q.error.${error.value}`) ? t(`q.error.${error.value}`) : t('q.error.answer_invalid'),
)
// A5: on every answered question, the viewer's own included.
const by = computed(() => answeredByText(q.value?.answered === true, q.value?.answered_by, t))
const value = computed({
  get: () => qn.drafts[props.questionKey] ?? null,
  set: (v: unknown) => qn.set(props.questionKey, v),
})
const prefill = computed(() =>
  props.questionKey === 'contact_primary' && session.person !== null
    ? { name: session.person.name, email: session.person.email }
    : undefined,
)
const slider = computed(() => props.questionKey === 'provocative')
const textKind = computed(() => def.value.kind === 'text')
const label = computed(() => t(`cv.q.question.${props.questionKey}.label`))
const hint = computed(() => {
  const k = `cv.q.question.${props.questionKey}.hint`
  const text = t(k)
  return text === k || text === '' ? null : text
})
/** Staging walk C1: the card on Home opens THIS question, with its comments open and the question in view. */
const route = useRoute()
const asked = route?.query['question'] === props.questionKey
const root = ref<HTMLElement | null>(null)
onMounted(() => {
  if (asked) root.value?.scrollIntoView?.({ block: 'start' })
})
const commit = (): void => void qn.flush(props.questionKey)
</script>

<template>
  <section ref="root" class="qn-q" :data-test="`question-${questionKey}`">
    <div class="qn-q__head">
      <h3 :id="labelId" class="qn-q__label">{{ label }}</h3>
      <span v-if="!def.required" class="qn-q__optional">{{ t('cv.q.optional') }}</span>
    </div>
    <p v-if="hint" class="qn-hint qn-q__hint">{{ hint }}</p>

    <PeopleInput
      v-if="def.kind === 'people'"
      v-model="value"
      :def="def"
      :labelledby="labelId"
      :prefill="prefill"
      :invalid="!!error"
      @commit="commit"
    />
    <RowsInput
      v-else-if="def.kind === 'rows'"
      v-model="value"
      :def="def"
      :labelledby="labelId"
      :invalid="!!error"
      @commit="commit"
    />
    <SliderInput
      v-else-if="slider"
      v-model="value"
      :def="def"
      :labelledby="labelId"
      :invalid="!!error"
      @commit="commit"
    />
    <ChoiceInput
      v-else-if="def.kind === 'single' || def.kind === 'multi'"
      v-model="value"
      :def="def"
      :labelledby="labelId"
      :invalid="!!error"
      @commit="commit"
    />
    <NumberInput
      v-else-if="def.kind === 'number'"
      v-model="value"
      :def="def"
      :labelledby="labelId"
      :invalid="!!error"
      @commit="commit"
    />
    <LinkInput
      v-else-if="def.kind === 'link'"
      v-model="value"
      :def="def"
      :labelledby="labelId"
      :invalid="!!error"
      @commit="commit"
    />
    <TextInput
      v-else-if="textKind"
      v-model="value"
      :def="def"
      :labelledby="labelId"
      :invalid="!!error"
      @commit="commit"
    />

    <FilesInput
      v-if="def.kind === 'file' || def.maxFiles"
      :def="def"
      :files="q?.files ?? []"
      :labelledby="labelId"
      :label="label"
      @added="(f) => qn.addFile(questionKey, f)"
      @removed="qn.filesChanged()"
    />

    <p v-if="error" class="qn-error" role="alert" :data-test="`q-${questionKey}-error`">
      {{ errorText }}
    </p>
    <p v-if="by" class="qn-hint qn-q__by" :data-test="`q-${questionKey}-by`">
      {{ by }}
    </p>
    <QuestionComments
      :question-key="questionKey"
      :open="q?.open_threads ?? 0"
      :start-open="asked"
      @changed="qn.filesChanged()"
      @unauthorized="emit('unauthorized')"
    />
  </section>
</template>

<style scoped>
/* A6: each question is ONE framed block: the question, its hint, the answer, who answered it and the small comment icon. */
.qn-q {
  margin: 0 0 16px;
  padding: 16px 18px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 10px;
  background: rgb(var(--v-theme-surface));
  scroll-margin-top: 88px;
}
.qn-q__head {
  display: flex;
  align-items: baseline;
  gap: 8px;
  margin-bottom: 4px;
}
.qn-q__label {
  margin: 0;
  font-size: 14px;
  font-weight: 600;
  line-height: 20px;
}
.qn-q__optional {
  font-size: 12px;
  color: rgb(var(--v-theme-text-tertiary));
}
.qn-q__hint {
  margin: 0 0 8px;
}
.qn-q__by {
  margin: 10px 0 0;
}
</style>
