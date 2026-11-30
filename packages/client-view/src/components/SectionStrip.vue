<script setup lang="ts">
/**
 * The six-section strip of the frames (13:5083): done (green check), in progress (amber number), plain (grey number), locked
 * (lock, "Not shared yet") and the active one. A locked tab is a real button that opens an explanation, not a dead one.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import { SECTIONS, type CvHeaderSection, type SectionKey } from '../types'

const props = defineProps<{
  active: SectionKey | null
  sections: Record<SectionKey, CvHeaderSection | undefined>
}>()
const emit = defineEmits<{ select: [section: SectionKey] }>()
const { t } = useI18n()

type Kind = 'done' | 'progress' | 'plain' | 'locked'
const tabs = computed(() =>
  SECTIONS.map((key, i) => {
    const s = props.sections[key]
    let kind: Kind = 'plain'
    let text = ''
    if (s === undefined || !s.shared) {
      kind = 'locked'
      text = t('cv.strip.notShared')
    } else if ((s.count ?? 0) === 0) {
      text = t('cv.strip.nothing')
    } else if (s.approved !== null && s.approved >= (s.count ?? 0)) {
      kind = 'done'
      text = t('cv.strip.approved')
    } else if (s.approved !== null && s.approved > 0) {
      kind = 'progress'
      text = t('cv.strip.approvedOf', { approved: s.approved, count: s.count ?? 0 })
    } else {
      text = t('cv.strip.total', { count: s.count ?? 0 })
    }
    return { key, number: i + 1, kind, text }
  }),
)
</script>

<template>
  <nav class="cv-strip" :aria-label="t('cv.strip.label')" data-test="cv-strip">
    <button
      v-for="tab in tabs"
      :key="tab.key"
      type="button"
      class="cv-tab"
      :class="[`cv-tab--${tab.kind}`, { 'cv-tab--active': tab.key === active }]"
      :aria-current="tab.key === active ? 'page' : undefined"
      :data-test="`cv-tab-${tab.key}`"
      :data-kind="tab.kind"
      @click="emit('select', tab.key)"
    >
      <span class="cv-tab__badge" aria-hidden="true">
        <span v-if="tab.kind === 'done'" class="mdi mdi-check"></span>
        <span v-else-if="tab.kind === 'locked'" class="mdi mdi-lock-outline"></span>
        <template v-else>{{ tab.number }}</template>
      </span>
      <span class="cv-tab__text">
        <span class="cv-tab__name">{{ t(`cv.section.${tab.key}`) }}</span>
        <span class="cv-tab__status" data-test="cv-tab-status">{{ tab.text }}</span>
      </span>
    </button>
  </nav>
</template>
