<script setup lang="ts">
/**
 * PL-8X — an "i" on a curve (or the "+ earlier rounds" button) and its pop-up. It opens on pointing, on focus and on click or tap; a
 * click pins it. A second click, a click elsewhere or Escape closes it, and the focus stays where it was. The pop-up may be pointed at,
 * so its text can be read; it stands above the "i", so the row of its own step is never covered. The rail holds which one is open: one
 * at a time.
 */
import { computed, onBeforeUnmount, ref } from 'vue'

import type { ProgressRound } from '@/modules/editing/api/progress.api'
import ProgressRoundStory from './ProgressRoundStory.vue'

const props = defineProps<{
  id: string
  rounds: ProgressRound[]
  label: string
  /** The middle of the button, in px inside the picture; `width` is the picture's own. */
  x: number
  y: number
  width: number
  open: string | null
  pinned: boolean
  /** Words instead of an "i" ("+ 2 earlier rounds"). */
  wide?: boolean
}>()
const emit = defineEmits<{ 'update:open': [string | null]; 'update:pinned': [boolean] }>()

const POP = 288
const popId = computed(() => `progress-pop-${props.id}`)
const shown = computed(() => props.open === props.id)
const amber = computed(() => props.rounds.some((r) => r.state === 'open'))
const pop = ref<HTMLElement | null>(null)
const left = computed(() => Math.max(0, Math.min(props.x - 40, props.width - POP)))

/** Leaving the "i" for its pop-up crosses a small gap: wait a moment before closing. */
let timer: ReturnType<typeof setTimeout> | undefined
function stay(): void {
  clearTimeout(timer)
}
function enter(): void {
  stay()
  if (props.pinned) return
  emit('update:open', props.id)
}
function leave(): void {
  stay()
  timer = setTimeout(() => {
    if (shown.value && !props.pinned) emit('update:open', null)
  }, 160)
}
onBeforeUnmount(stay)

function press(): void {
  stay()
  const close = shown.value && props.pinned
  emit('update:pinned', !close)
  emit('update:open', close ? null : props.id)
}
/** Focus by keyboard opens; the focus that a press brings is followed by its own click. */
function focus(): void {
  if (!props.pinned) emit('update:open', props.id)
}
function blur(): void {
  if (shown.value && !props.pinned) emit('update:open', null)
}
/** A long story scrolls inside its pop-up, by keyboard too. */
function scroll(e: KeyboardEvent, by: number): void {
  if (!shown.value || pop.value === null) return
  e.preventDefault()
  pop.value.scrollTop += by
}
</script>

<template>
  <button
    type="button"
    :class="['info', { 'info--amber': amber, 'info--on': shown, 'info--wide': wide }]"
    :style="{ left: `${x}px`, top: `${y}px` }"
    :aria-label="label"
    :aria-expanded="shown"
    :aria-describedby="shown ? popId : undefined"
    :data-test="`progress-info-${id}`"
    @mouseenter="enter"
    @mouseleave="leave"
    @focus="focus"
    @blur="blur"
    @click.stop="press"
    @keydown.down="scroll($event, 48)"
    @keydown.up="scroll($event, -48)"
  >
    <slot>i</slot>
  </button>
  <div
    v-if="shown"
    :class="['pop', { 'pop--amber': amber }]"
    :style="{ left: `${left}px`, top: `${y - 12}px`, width: `${POP}px` }"
    @mouseenter="stay"
    @mouseleave="leave"
    @click.stop
  >
    <div
      :id="popId"
      ref="pop"
      class="pop__card"
      role="tooltip"
      :style="{ maxHeight: `${Math.max(120, y - 24)}px` }"
      :data-test="`progress-pop-${id}`"
    >
      <ProgressRoundStory v-for="r in rounds" :key="`${r.loop}-${r.number}`" :round="r" />
    </div>
  </div>
</template>

<style scoped>
.info {
  position: absolute;
  width: 24px;
  height: 24px;
  transform: translate(-50%, -50%);
  border-radius: 50%;
  border: 2px solid rgb(var(--v-theme-primary));
  background: rgb(var(--v-theme-surface));
  color: rgb(var(--v-theme-primary));
  font:
    italic 700 13px/1 Georgia,
    serif;
  display: grid;
  place-items: center;
  cursor: pointer;
  padding: 0;
  z-index: 3;
}
.info--amber {
  border-color: rgb(var(--v-theme-warning));
  color: rgb(var(--v-theme-warning));
}
.info:hover,
.info:focus-visible,
.info--on {
  background: rgb(var(--v-theme-primary));
  color: rgb(var(--v-theme-surface));
}
.info--amber:hover,
.info--amber:focus-visible,
.info--amber.info--on {
  background: rgb(var(--v-theme-warning));
  color: rgb(var(--v-theme-surface));
}
.info:focus-visible {
  outline: 2px solid rgb(var(--v-theme-on-surface));
  outline-offset: 2px;
}
/* "+ 2 earlier rounds": words instead of an "i", starting at the left edge of the picture. */
.info--wide {
  width: auto;
  height: auto;
  max-width: 200px;
  transform: translate(0, -50%);
  border-width: 1px;
  border-radius: 12px;
  padding: 4px 10px;
  font-family: inherit;
  font-size: 12px;
  font-style: normal;
  font-weight: 600;
  line-height: 1.3;
  text-align: left;
}
/* It starts at the picture's edge, where an outer ring would be cut off. */
.info--wide:focus-visible {
  outline-offset: -3px;
  outline-color: rgb(var(--v-theme-surface));
}
/* The card ends 6 px above the "i"; the empty strip below it keeps the pointer inside on its way up, and ends where the "i" (12 px from
   its middle) begins: the whole "i" stays clickable. */
.pop {
  position: absolute;
  transform: translateY(-100%);
  padding-bottom: 6px;
  z-index: 5;
}
.pop__card {
  overflow-y: auto;
  background: rgb(var(--v-theme-surface));
  background-image: linear-gradient(
    rgba(var(--v-theme-on-surface), 0.05),
    rgba(var(--v-theme-on-surface), 0.05)
  );
  border: 1px solid rgba(var(--v-theme-on-surface), 0.24);
  border-radius: 10px;
  padding: 11px 13px 9px;
  box-shadow: 0 10px 30px rgba(var(--v-theme-background), 0.7);
  display: grid;
  gap: 12px;
}
.pop--amber .pop__card {
  border-color: rgba(var(--v-theme-warning), 0.6);
}
</style>
