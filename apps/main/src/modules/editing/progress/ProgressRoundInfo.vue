<script setup lang="ts">
/**
 * PL-8X — an "i" on a curve (or the "+ earlier rounds" button) and its pop-up. It opens on pointing, on focus and on click or tap; a
 * click pins it. A second click, a click elsewhere or Escape closes it, and the focus stays where it was. The pop-up may be pointed at,
 * so its text can be read. The rail holds which one is open: one at a time.
 *
 * Tech-debt 224: one that pointing opened stays while the pointer is on the "i", on the pop-up or on the way between them, however long
 * the trip takes. Where the pointer is, is worked out on each move (`onTheWay`); nothing is laid over the steps for it.
 *
 * PL-8X walk ruling R.X.13 (F): it stands in the free column to the right of the steps, joined to its "i" by a thin line that runs in the
 * strip between two steps, so it covers no step and no step's words.
 */
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'

import type { ProgressRound } from '@/modules/editing/api/progress.api'
import { joinPath, joinPoints, onTheWay, POP_WIDTH } from './progressCurves'
import ProgressRoundStory from './ProgressRoundStory.vue'

const props = defineProps<{
  id: string
  rounds: ProgressRound[]
  label: string
  /** The middle of the button, in px inside the picture; `width` and `height` are the picture's own, `rail` the x of the dots. */
  x: number
  y: number
  width: number
  height: number
  rail: number
  /** The height of the strip the line to the pop-up runs in. */
  join: number
  open: string | null
  pinned: boolean
  /** Words instead of an "i" ("+ 2 earlier rounds"). */
  wide?: boolean
}>()
const emit = defineEmits<{ 'update:open': [string | null]; 'update:pinned': [boolean] }>()

const popId = computed(() => `progress-pop-${props.id}`)
const shown = computed(() => props.open === props.id)
const amber = computed(() => props.rounds.some((r) => r.state === 'open'))
const pop = ref<HTMLElement | null>(null)
const button = ref<HTMLElement | null>(null)
const drawing = ref<SVGElement | null>(null)
const left = computed(() => Math.max(0, props.width - POP_WIDTH))
/** The "earlier rounds" button starts at the picture's edge, so its line starts under the button. */
const start = computed(() => ({ x: props.wide === true ? props.x + 8 : props.x, y: props.y }))
const line = computed(() => joinPath(start.value, props.join, props.rail, left.value))
/** The card's own height, measured once it is there: it stands around its line and inside the picture. */
const tall = ref(0)
const top = computed(() =>
  Math.max(0, Math.min(props.join - tall.value / 2, props.height - tall.value)),
)
watch(
  [shown, () => props.rounds, () => props.height],
  async () => {
    if (!shown.value) return
    await nextTick()
    tall.value = pop.value?.offsetHeight ?? 0
  },
  { immediate: true },
)

/** Once the pointer has left the "i", the way and the pop-up: a short grace for a slip. It is no limit on the trip itself. */
const GRACE_MS = 250
let timer: ReturnType<typeof setTimeout> | undefined
function stay(): void {
  clearTimeout(timer)
  timer = undefined
}
function leave(): void {
  timer ??= setTimeout(() => {
    timer = undefined
    if (shown.value && !props.pinned) emit('update:open', null)
  }, GRACE_MS)
}
function isNear(e: MouseEvent): boolean {
  const info = button.value?.getBoundingClientRect()
  const card = pop.value?.getBoundingClientRect()
  const picture = drawing.value?.getBoundingClientRect()
  if (info === undefined || card === undefined || picture === undefined) return false
  const way = joinPoints(start.value, props.join, props.rail, left.value)
  return onTheWay(
    { x: e.clientX, y: e.clientY },
    info,
    card,
    way.map((p) => ({ x: p.x + picture.left, y: p.y + picture.top })),
  )
}
function follow(e: MouseEvent): void {
  if (isNear(e)) stay()
  else leave()
}
function watchPointer(): void {
  document.addEventListener('mousemove', follow)
  document.documentElement.addEventListener('mouseleave', leave)
}
function forgetPointer(): void {
  stay()
  document.removeEventListener('mousemove', follow)
  document.documentElement.removeEventListener('mouseleave', leave)
}
watch(shown, (on) => {
  if (!on) forgetPointer()
})
onBeforeUnmount(forgetPointer)
/** The pointer came onto the "i" or the pop-up: from here on it is followed. */
function enter(): void {
  stay()
  if (props.pinned) return
  watchPointer()
  emit('update:open', props.id)
}

function press(): void {
  stay()
  const close = shown.value && props.pinned
  emit('update:pinned', !close)
  emit('update:open', close ? null : props.id)
  // On a window so narrow that the picture scrolls sideways, a press brings the pop-up into view (pointing never moves the page).
  if (!close)
    void nextTick(() => pop.value?.scrollIntoView?.({ block: 'nearest', inline: 'nearest' }))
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
    ref="button"
    type="button"
    :class="['info', { 'info--amber': amber, 'info--on': shown, 'info--wide': wide }]"
    :style="{ left: `${x}px`, top: `${y}px` }"
    :aria-label="label"
    :aria-expanded="shown"
    :aria-describedby="shown ? popId : undefined"
    :data-test="`progress-info-${id}`"
    @mouseenter="enter"
    @mouseleave="follow"
    @focus="focus"
    @blur="blur"
    @click.stop="press"
    @keydown.down="scroll($event, 48)"
    @keydown.up="scroll($event, -48)"
  >
    <slot>i</slot>
  </button>
  <svg
    v-if="shown"
    ref="drawing"
    class="join"
    :width="width"
    :height="height"
    aria-hidden="true"
    data-test="progress-join"
  >
    <path :d="line" :class="['join__line', { 'join__line--amber': amber }]" />
  </svg>
  <div
    v-if="shown"
    :class="['pop', { 'pop--amber': amber }]"
    :style="{ left: `${left}px`, top: `${top}px`, width: `${POP_WIDTH}px` }"
    @mouseenter="enter"
    @mouseleave="follow"
    @click.stop
  >
    <div
      :id="popId"
      ref="pop"
      class="pop__card"
      role="tooltip"
      :style="{ maxHeight: `${Math.max(120, height)}px` }"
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
.join {
  position: absolute;
  inset: 0 auto auto 0;
  pointer-events: none;
  z-index: 2;
}
.join__line {
  fill: none;
  stroke: rgb(var(--v-theme-primary));
  stroke-width: 1;
}
.join__line--amber {
  stroke: rgb(var(--v-theme-warning));
}
.pop {
  position: absolute;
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
