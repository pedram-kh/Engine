<script setup lang="ts">
import { computed, inject, nextTick, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { SECTIONS, type SectionKey } from '@/questionnaire/definition'
import { QUESTIONNAIRE_KEY } from '@/questionnaire/useQuestionnaire'

/**
 * The left list: the eight sections with their state (done, started, not started), "n of m", the people who also answered, a "Check your
 * answers" step, and "n of 35 answered" above them.
 */
const props = defineProps<{ active: SectionKey | 'review' | 'thanks' }>()
const emit = defineEmits<{ go: [step: SectionKey | 'review'] }>()
const { t } = useI18n()
const qn = inject(QUESTIONNAIRE_KEY)!
const progress = computed(() => qn.state?.progress ?? null)
const rows = computed(() =>
  SECTIONS.map((s, i) => {
    const p = progress.value?.sections.find((x) => x.key === s)
    const answered = p?.answered ?? 0
    const state = p?.complete ? 'done' : answered > 0 ? 'started' : 'todo'
    return { key: s, n: i + 1, answered, total: p?.total ?? 0, state, others: qn.othersIn(s) }
  }),
)
/** On a phone the list is one scrolling row: the section being filled in is brought into view (found in the walk: section 8 was off screen). */
const root = ref<HTMLElement | null>(null)
async function showActive(): Promise<void> {
  await nextTick()
  const el = root.value?.querySelector('[aria-current="step"]')
  if (el && typeof el.scrollIntoView === 'function')
    el.scrollIntoView({ inline: 'center', block: 'nearest' })
}
onMounted(showActive)
watch(() => props.active, showActive)
const percent = computed(() =>
  progress.value && progress.value.total > 0
    ? Math.round((progress.value.answered / progress.value.total) * 100)
    : 0,
)
</script>

<template>
  <nav ref="root" class="qn-rail" :aria-label="t('q.rail.label')" data-test="q-rail">
    <p class="qn-rail__count" data-test="q-count">
      {{ t('q.rail.count', { done: progress?.answered ?? 0, total: progress?.total ?? qn.total }) }}
    </p>
    <div
      class="qn-rail__bar"
      role="progressbar"
      :aria-valuenow="percent"
      aria-valuemin="0"
      aria-valuemax="100"
      :aria-label="t('q.rail.label')"
    >
      <span class="qn-rail__fill" :style="{ width: `${percent}%` }" />
    </div>
    <ol class="qn-rail__list">
      <li v-for="r in rows" :key="r.key">
        <button
          type="button"
          class="qn-rail__item"
          :class="{ 'qn-rail__item--active': active === r.key }"
          :aria-current="active === r.key ? 'step' : undefined"
          :data-test="`q-rail-${r.key}`"
          :data-state="r.state"
          @click="emit('go', r.key)"
        >
          <span class="qn-rail__mark" :class="`qn-rail__mark--${r.state}`" aria-hidden="true">
            <span v-if="r.state === 'done'" class="mdi mdi-check" />
            <template v-else>{{ r.n }}</template>
          </span>
          <span class="qn-rail__text">
            <span class="qn-rail__name">{{ t(`cv.q.section.${r.key}.title`) }}</span>
            <span class="qn-rail__meta">
              {{ t('q.rail.of', { done: r.answered, total: r.total }) }}
              <template v-if="r.others.length">
                · {{ t('q.rail.also', { names: r.others.join(', ') }) }}</template
              >
            </span>
          </span>
        </button>
      </li>
      <li>
        <button
          type="button"
          class="qn-rail__item"
          :class="{ 'qn-rail__item--active': active === 'review' }"
          :aria-current="active === 'review' ? 'step' : undefined"
          data-test="q-rail-review"
          @click="emit('go', 'review')"
        >
          <span class="qn-rail__mark" aria-hidden="true"
            ><span class="mdi mdi-clipboard-check-outline"
          /></span>
          <span class="qn-rail__text">
            <span class="qn-rail__name">{{ t('q.rail.review') }}</span>
          </span>
        </button>
      </li>
    </ol>
  </nav>
</template>

<style scoped>
.qn-rail__count {
  margin: 0 0 8px;
  font-size: 13px;
  font-weight: 600;
}
.qn-rail__bar {
  height: 4px;
  overflow: hidden;
  border-radius: 2px;
  background: rgb(var(--v-theme-outline));
}
.qn-rail__fill {
  display: block;
  height: 100%;
  background: rgb(var(--v-theme-primary));
}
.qn-rail__list {
  display: grid;
  gap: 2px;
  margin: 16px 0 0;
  padding: 0;
  list-style: none;
}
.qn-rail__item {
  display: flex;
  align-items: center;
  gap: 12px;
  width: 100%;
  padding: 8px 10px;
  border: 1px solid transparent;
  border-radius: 8px;
  background: none;
  color: inherit;
  text-align: left;
  font: inherit;
  cursor: pointer;
}
.qn-rail__item:focus-visible {
  outline: 2px solid rgb(var(--v-theme-primary));
}
.qn-rail__item--active {
  /* P04a: the open step has a green outline and an amber number. */
  border: 1px solid rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.1);
}
.qn-rail__item--active .qn-rail__mark:not(.qn-rail__mark--done) {
  border-color: rgb(var(--v-theme-warning));
  background: rgb(var(--v-theme-warning));
  color: #1a1a1a;
}
.qn-rail__mark {
  display: grid;
  place-items: center;
  flex: none;
  width: 24px;
  height: 24px;
  border: 1px solid rgb(var(--v-theme-outline));
  border-radius: 50%;
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.qn-rail__mark--done {
  /* P04b to P04i: a done step is a filled green circle with a dark tick. */
  border-color: rgb(var(--v-theme-success));
  background: rgb(var(--v-theme-success));
  color: #0b0b0b;
}
.qn-rail__mark--started {
  border-color: rgb(var(--v-theme-primary));
  color: rgb(var(--v-theme-primary-text));
}
.qn-rail__text {
  display: grid;
  min-width: 0;
}
.qn-rail__name {
  font-size: 14px;
  line-height: 20px;
}
.qn-rail__meta {
  font-size: 12px;
  line-height: 16px;
  color: rgb(var(--v-theme-text-tertiary));
}
@media (max-width: 900px) {
  .qn-rail__list {
    grid-auto-flow: column;
    grid-auto-columns: max-content;
    overflow-x: auto;
  }
  .qn-rail__meta {
    display: none;
  }
}
</style>
