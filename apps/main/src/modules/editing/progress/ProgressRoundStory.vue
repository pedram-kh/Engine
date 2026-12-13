<script setup lang="ts">
/**
 * PL-8X — one round told inside a pop-up: its name and state, then per creator (or batch) what happened, what is being waited for, and
 * what is still to come. Only what is stored as having happened is told as having happened.
 */
import { useI18n } from 'vue-i18n'

import type { ProgressRound } from '@/modules/editing/api/progress.api'
import { eventWords, partName, roundName } from './progressView'

defineProps<{ round: ProgressRound }>()
const { t, locale } = useI18n()
</script>

<template>
  <div :class="['story', { 'story--open': round.state === 'open' }]" data-test="progress-story">
    <div class="story__head">
      <strong>{{ roundName(t, round) }}</strong>
      <span>{{ t(`app.editing.progress.round.${round.state}`) }}</span>
    </div>
    <div v-for="(p, i) in round.parts" :key="i" class="story__part" data-test="progress-story-part">
      <div class="story__who">{{ partName(t, p) }}</div>
      <ul>
        <li v-for="(e, j) in p.events" :key="j" :data-event="e.code">
          {{ eventWords(t, locale, e).text }}
          <small v-if="eventWords(t, locale, e).small"
            >· {{ eventWords(t, locale, e).small }}</small
          >
        </li>
        <li v-if="p.waiting" class="story__now" :data-waiting="p.waiting">
          {{ t(`app.editing.progress.waiting.${p.waiting}`) }}
        </li>
        <li v-for="c in p.todo" :key="c" class="story__todo">
          {{ t(`app.editing.progress.todo.${c}`) }}
        </li>
      </ul>
    </div>
  </div>
</template>

<style scoped>
.story__head {
  display: flex;
  gap: 8px;
  align-items: baseline;
  font-size: 14px;
}
.story__head span {
  margin-left: auto;
  font-size: 12px;
  font-weight: 600;
  color: rgb(var(--v-theme-primary));
}
.story--open .story__head span {
  color: rgb(var(--v-theme-warning));
}
.story__part {
  margin-top: 5px;
}
.story__who {
  font-size: 12px;
  opacity: 0.72;
  overflow-wrap: anywhere;
}
ul {
  margin: 0;
  padding: 0;
  list-style: none;
}
li {
  position: relative;
  padding: 3px 0 3px 17px;
  font-size: 13px;
}
li::first-letter {
  text-transform: uppercase;
}
li::before {
  content: '';
  position: absolute;
  left: 2px;
  top: 9px;
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: rgb(var(--v-theme-primary));
}
.story__now {
  color: rgb(var(--v-theme-warning));
  font-weight: 600;
}
.story__now::before {
  background: rgb(var(--v-theme-warning));
}
.story__todo {
  opacity: 0.72;
}
.story__todo::before {
  background: rgba(var(--v-theme-on-surface), 0.4);
}
small {
  opacity: 0.72;
}
</style>
