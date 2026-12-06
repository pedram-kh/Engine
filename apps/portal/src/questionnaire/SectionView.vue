<script setup lang="ts">
import { computed, inject, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { LAYOUT, type SectionKey } from '@/questionnaire/definition'
import QuestionBlock from '@/questionnaire/QuestionBlock.vue'
import { QUESTIONNAIRE_KEY } from '@/questionnaire/useQuestionnaire'

/**
 * One section as the frames lay it out: the questions in rows of one or two, the small headings ("Please upload", "Please share",
 * "Performance access"), the partner-ID block only when the agency set an ID, and the Figma hint only when a design contact is set.
 */
const props = defineProps<{ section: SectionKey }>()
const emit = defineEmits<{ unauthorized: [] }>()
const { t } = useI18n()
const qn = inject(QUESTIONNAIRE_KEY)!

const partnerId = computed(() => qn.state?.meta_partner_id ?? null)
// The partner-ID block exists only when the agency set an ID.
const layout = computed(() =>
  LAYOUT[props.section].filter((i) => !('partner' in i) || partnerId.value !== null),
)
const designEmail = computed(() => qn.state?.design_contact_email ?? null)
const copied = ref(false)
async function copy(): Promise<void> {
  if (partnerId.value === null) return
  try {
    await navigator.clipboard.writeText(partnerId.value)
    copied.value = true
    setTimeout(() => (copied.value = false), 2000)
  } catch {
    copied.value = false
  }
}
</script>

<template>
  <div class="qn-section" :data-test="`section-${section}`">
    <template v-for="(item, i) in layout" :key="i">
      <h3 v-if="'heading' in item" class="qn-section__heading">
        {{ t(`q.heading.${item.heading}`) }}
      </h3>
      <aside v-else-if="'partner' in item" class="qn-partner" data-test="q-partner">
        <p class="qn-partner__title">{{ t('q.partner.title') }}</p>
        <p class="qn-hint">{{ t('q.partner.body') }}</p>
        <div class="qn-partner__id">
          <code data-test="q-partner-id">{{ partnerId }}</code>
          <v-btn size="small" variant="outlined" data-test="q-partner-copy" @click="copy">{{
            copied ? t('q.partner.copied') : t('q.partner.copy')
          }}</v-btn>
        </div>
      </aside>
      <div v-else class="qn-section__row" :class="{ 'qn-section__row--two': item.row.length > 1 }">
        <div v-for="k in item.row" :key="k" class="qn-section__cell">
          <QuestionBlock :question-key="k" @unauthorized="emit('unauthorized')" />
          <p v-if="k === 'figma_access' && designEmail" class="qn-hint" data-test="q-figma-hint">
            {{ t('q.figmaHint', { email: designEmail }) }}
          </p>
        </div>
      </div>
    </template>
  </div>
</template>

<style scoped>
.qn-section__row--two {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 0 16px;
  align-items: start;
}
.qn-section__heading {
  margin: 40px 0 16px;
  padding-top: 16px;
  border-top: 1px solid rgb(var(--v-theme-border-color));
  font-size: 12px;
  font-weight: 600;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: rgb(var(--v-theme-text-tertiary));
}
.qn-partner {
  margin: 16px 0;
  padding: 16px;
  border: 1px solid rgb(var(--v-theme-outline));
  border-radius: 8px;
  background: rgb(var(--v-theme-surface-variant));
}
.qn-partner__title {
  margin: 0 0 4px;
  font-size: 14px;
  font-weight: 600;
}
.qn-partner__id {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-top: 8px;
}
.qn-partner__id code {
  padding: 6px 10px;
  border-radius: 6px;
  background: rgb(var(--v-theme-background));
  font-size: 14px;
}
@media (max-width: 900px) {
  .qn-section__row--two {
    grid-template-columns: 1fr;
  }
}
</style>
