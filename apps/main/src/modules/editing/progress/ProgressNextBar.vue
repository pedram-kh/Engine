<script setup lang="ts">
/**
 * PL-8X — the Next bar at the top of the wave Progress view: what comes next and whose turn it is (the server's words), one button that
 * opens the page where the action is taken (ruling R6: it does not act). Ruling R.X.17: it leads with the action at the amber step; all
 * the rest stands under "Also waiting" as plain links, the newest work last.
 * PL-9.1 walk F5: at most three of those lines; "+ N more" opens the rest.
 */
import { computed, nextTick, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import type { WaveProgressPicture } from '@/modules/editing/api/progress.api'
import { isEnd, itemNames, itemRoute, itemWords } from './progressView'

const props = defineProps<{ next: WaveProgressPicture['next']; brandId: string; waveId: string }>()
const { t } = useI18n()

const main = computed(() => props.next.main)
const to = computed(() => itemRoute(main.value, props.brandId, props.waveId))
const also = computed(() =>
  props.next.also.map((i) => ({
    item: i,
    words: itemWords(t, i),
    names: itemNames(i),
    to: itemRoute(i, props.brandId, props.waveId),
  })),
)

const SHOWN = 3
const open = ref(false)
const list = ref<HTMLElement | null>(null)
const shown = computed(() => (open.value ? also.value : also.value.slice(0, SHOWN)))
const hidden = computed(() => also.value.length - shown.value.length)

/** The button goes away with the click, so the keyboard goes on at the first line it opened. */
async function openRest(): Promise<void> {
  open.value = true
  await nextTick()
  list.value?.children[SHOWN]?.querySelector('a')?.focus()
}
</script>

<template>
  <section
    :class="['next-bar', { 'next-bar--done': isEnd(main) && main.code !== 'nothing' }]"
    data-test="progress-next"
    :data-code="main.code"
  >
    <div class="next-bar__row">
      <p class="next-bar__text" data-test="progress-next-text">
        <strong v-if="!isEnd(main)" class="next-bar__label">{{
          t('app.editing.progress.next.label')
        }}</strong>
        {{ itemWords(t, main) }}
        <span v-if="itemNames(main)" class="next-bar__names">{{ itemNames(main) }}</span>
        <span v-if="!main.allowed" class="next-bar__staff" data-test="progress-next-staff">{{
          t('app.editing.progress.next.staff')
        }}</span>
      </p>
      <v-btn
        v-if="to && main.target"
        color="primary"
        variant="flat"
        class="text-none next-bar__btn"
        :to="to"
        data-test="progress-next-btn"
      >
        {{ t(`app.editing.progress.open.${main.target.page}`) }}
      </v-btn>
    </div>
    <div v-if="also.length > 0" class="next-bar__also" data-test="progress-next-also">
      <span>{{ t('app.editing.progress.next.also') }}</span>
      <ul ref="list">
        <li v-for="(a, i) in shown" :key="i">
          <component :is="a.to ? 'router-link' : 'span'" v-bind="a.to ? { to: a.to } : {}">
            {{ a.words }}<template v-if="a.names"> ({{ a.names }})</template>
          </component>
        </li>
        <li v-if="hidden > 0">
          <button
            type="button"
            class="next-bar__more"
            data-test="progress-next-more"
            @click="openRest"
          >
            {{ t('app.editing.progress.next.more', { n: hidden }) }}
          </button>
        </li>
      </ul>
    </div>
  </section>
</template>

<style scoped>
.next-bar {
  border: 1px solid rgba(var(--v-theme-warning), 0.45);
  background: rgba(var(--v-theme-warning), 0.08);
  border-radius: 10px;
  padding: 12px 14px;
}
.next-bar--done {
  border-color: rgba(var(--v-theme-primary), 0.45);
  background: rgba(var(--v-theme-primary), 0.08);
}
.next-bar__row {
  display: flex;
  flex-wrap: wrap;
  gap: 10px 16px;
  align-items: center;
}
.next-bar__text {
  flex: 1 1 320px;
  margin: 0;
  min-width: 0;
  overflow-wrap: anywhere;
}
.next-bar__label {
  color: rgb(var(--v-theme-warning));
}
.next-bar__names {
  font-weight: 600;
}
.next-bar__names::before {
  content: '· ';
}
.next-bar__staff {
  display: block;
  font-size: 13px;
  opacity: 0.72;
}
.next-bar__also {
  display: flex;
  flex-wrap: wrap;
  gap: 2px 8px;
  margin-top: 8px;
  font-size: 13px;
}
.next-bar__also > span {
  opacity: 0.72;
}
.next-bar__also ul {
  list-style: none;
  margin: 0;
  padding: 0;
}
.next-bar__more {
  padding: 2px 0;
  font: inherit;
  font-weight: 600;
  color: rgb(var(--v-theme-on-surface));
  background: none;
  border: 0;
  cursor: pointer;
}
.next-bar__more:hover {
  text-decoration: underline;
}
.next-bar__also a {
  color: rgb(var(--v-theme-on-surface));
  text-decoration: underline;
  text-underline-offset: 2px;
}
</style>
