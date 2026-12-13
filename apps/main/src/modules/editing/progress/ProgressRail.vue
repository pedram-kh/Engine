<script setup lang="ts">
/**
 * PL-8X (docs/design/wave-progress-sketch.html) — where the wave is: the steps on one vertical line, with their counts and lines, and on
 * its left one curve per round back to Editing. The steps are a real ordered list that reads without the picture; the curves are one
 * drawing behind it, hidden from screen readers, laid from the MEASURED height of each row. An open round is amber and dashed, and its
 * state is written beside its step.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import type { ProgressRound, ProgressStep } from '@/modules/editing/api/progress.api'
import ProgressRoundInfo from './ProgressRoundInfo.vue'
import {
  curvePath,
  foldRounds,
  joinHeight,
  layCurves,
  POP_GAP,
  POP_WIDTH,
  roundKey,
  type Point,
} from './progressCurves'
import { heldWords, roundName, stepCount, stepState } from './progressView'

const props = defineProps<{ steps: ProgressStep[]; rounds: ProgressRound[] }>()
const { t, locale } = useI18n()

/** The middle of a step's dot below the top of its row, and the height of a row before it is measured. */
const DOT = 20
const ROW = 78

const list = ref<HTMLElement | null>(null)
const tops = ref<number[]>([])
const size = ref({ width: 640, height: 0 })

function measure(): void {
  const el = list.value
  if (el === null) return
  const rows = [...el.querySelectorAll<HTMLElement>('[data-step]')]
  const found = rows.map((r) => r.offsetTop + DOT)
  const laid = found.some((y, i) => i > 0 && y !== found[0])
  tops.value = laid ? found : rows.map((_, i) => i * ROW + DOT)
  size.value = { width: el.clientWidth || 640, height: el.offsetHeight || rows.length * ROW }
}
const at = (key: ProgressStep['key']): number | null => {
  const i = props.steps.findIndex((s) => s.key === key)
  return i < 0 ? null : (tops.value[i] ?? i * ROW + DOT)
}

const folding = computed(() => foldRounds(props.rounds))
const layout = computed(() =>
  layCurves(folding.value.shown, {
    editing: at('editing') ?? 0,
    agency: at('agency_review') ?? 0,
    client: at('client_review'),
  }),
)
/** The x of the line of dots: the curves' room, or a plain column when there is none. */
const rail = computed(() => (layout.value.width === 0 ? 20 : Math.max(120, layout.value.width + 4)))
/** "+ earlier rounds" stands at the left edge, at the height of the row above Editing: no curve reaches it. */
const earlierAt = computed(() => at('footage') ?? 0)

/** R.X.13: the pop-ups have a column of their own right of the steps, kept free whenever there is a round to tell about. */
const aside = computed(() => (props.rounds.length === 0 ? 0 : POP_WIDTH + POP_GAP))
/** The middle of the free strip above each step but the first (a row ends with 14 px of room, the next starts with 8). */
const gaps = computed(() => tops.value.slice(1).map((y) => y - DOT - 4))
const infoAt = (key: string): Point => {
  const c = layout.value.curves.find((x) => roundKey(x.round) === key)
  return c === undefined ? { x: 8, y: earlierAt.value } : { x: rail.value - c.reach, y: c.y }
}
/** Where the line of one "i" runs: clear of every other "i". */
function joinOf(key: string): number {
  const others = layout.value.curves.map((c) => roundKey(c.round)).filter((k) => k !== key)
  return joinHeight(infoAt(key), others.map(infoAt), gaps.value, rail.value)
}

function roundsOf(s: ProgressStep): ProgressRound[] {
  const loop = s.key === 'agency_review' ? 'agency' : s.key === 'client_review' ? 'client' : null
  return loop === null ? [] : props.rounds.filter((r) => r.loop === loop)
}
const opened = (s: ProgressStep): ProgressRound[] => roundsOf(s).filter((r) => r.state === 'open')

// One pop-up at a time; a click anywhere else or Escape closes it.
const open = ref<string | null>(null)
const pinned = ref(false)
function close(): void {
  open.value = null
  pinned.value = false
}
function key(e: KeyboardEvent): void {
  if (e.key === 'Escape' && open.value !== null) close()
}

let observer: ResizeObserver | null = null
onMounted(() => {
  measure()
  observer = new ResizeObserver(() => measure())
  if (list.value !== null) observer.observe(list.value)
  document.addEventListener('click', close)
  document.addEventListener('keydown', key)
})
onBeforeUnmount(() => {
  observer?.disconnect()
  document.removeEventListener('click', close)
  document.removeEventListener('keydown', key)
})
watch([() => props.steps, () => props.rounds, rail], () => void nextTick(measure))
</script>

<template>
  <div class="rail" data-test="progress-rail">
    <div
      class="rail__picture"
      :style="aside === 0 ? {} : { minWidth: `${rail + 32 + 240 + aside}px`, maxWidth: '1080px' }"
    >
      <svg
        v-if="layout.curves.length > 0"
        class="rail__curves"
        :width="rail"
        :height="size.height"
        aria-hidden="true"
        data-test="progress-curves"
      >
        <g v-for="c in layout.curves" :key="roundKey(c.round)">
          <path
            :d="curvePath(c, rail)"
            :class="['curve', { 'curve--open': c.round.state === 'open' }]"
            :data-curve="roundKey(c.round)"
          />
          <path
            :d="`M${rail - 23},${c.to - 5} l9,5 l-9,5 z`"
            :class="['tip', { 'tip--open': c.round.state === 'open' }]"
          />
        </g>
      </svg>

      <ol
        ref="list"
        class="rail__steps"
        :style="{ paddingLeft: `${rail + 32}px`, paddingRight: `${aside}px` }"
      >
        <li
          v-for="(s, i) in steps"
          :key="s.key"
          :class="['step', `step--${s.state}`, { 'step--now': s.current }]"
          :data-step="s.key"
          :data-state="s.state"
          :data-current="s.current"
          :aria-current="s.current ? 'step' : undefined"
          :data-test="`progress-step-${s.key}`"
        >
          <span
            v-if="i < steps.length - 1"
            :class="['step__line', { 'step__line--done': s.state === 'done' }]"
            aria-hidden="true"
          />
          <span class="step__dot" aria-hidden="true">
            <v-icon v-if="s.state === 'done'" icon="mdi-check-bold" size="16" />
          </span>
          <div class="step__row">
            <span class="step__name">{{ t(`app.editing.progress.step.${s.key}`) }}</span>
            <span class="d-sr-only">({{ stepState(t, s) }})</span>
            <span
              v-if="roundsOf(s).length > 0"
              :class="['chip', { 'chip--open': opened(s).length > 0 }]"
              :data-test="`progress-rounds-${s.key}`"
            >
              {{
                t(
                  'app.editing.progress.round.count',
                  { count: roundsOf(s).length },
                  roundsOf(s).length,
                )
              }}
            </span>
            <!-- Right after the rounds: the line that follows is about creators, and "closed" is not. -->
            <span
              v-if="roundsOf(s).length > 0 && opened(s).length === 0"
              class="step__count"
              data-test="progress-all-closed"
            >
              {{ t('app.editing.progress.round.allClosed', roundsOf(s).length) }}
            </span>
            <!-- R.X.15: one line: how many creators are through, and who is held here and why. A Strategy whose count went to its grey
                 note (R.X.16) still says who holds it. -->
            <span
              v-if="stepCount(t, s) !== null || heldWords(t, locale, s).length > 0"
              class="step__count"
              :data-test="`progress-count-${s.key}`"
              >{{ stepCount(t, s)
              }}<span
                v-for="(h, nth) in heldWords(t, locale, s)"
                :key="h.code"
                class="step__held"
                :data-held="h.code"
                >{{ nth > 0 || stepCount(t, s) !== null ? ' · ' : '' }}{{ h.text }}</span
              ></span
            >
          </div>
          <div
            v-for="r in opened(s)"
            :key="roundKey(r)"
            class="step__amber"
            data-test="progress-round-open"
          >
            {{
              t('app.editing.progress.round.nowOpen', {
                n: r.number,
                what: t(`app.editing.progress.waiting.${r.waiting}`),
              })
            }}
          </div>
          <div
            v-for="l in s.lines"
            :key="l.code"
            :class="l.code === 'parts_unmarked' ? 'step__note' : 'step__amber'"
            :data-line="l.code"
          >
            {{ t(`app.editing.progress.line.${l.code}`, { count: l.n }, l.n) }}
          </div>
        </li>
      </ol>

      <ProgressRoundInfo
        v-if="folding.folded.length > 0"
        id="earlier"
        v-model:open="open"
        v-model:pinned="pinned"
        :rounds="folding.folded"
        :label="
          t(
            'app.editing.progress.round.earlier',
            { count: folding.folded.length },
            folding.folded.length,
          )
        "
        wide
        :x="0"
        :y="earlierAt"
        :width="size.width"
        :height="size.height"
        :rail="rail"
        :join="joinOf('earlier')"
      >
        {{
          t(
            'app.editing.progress.round.earlier',
            { count: folding.folded.length },
            folding.folded.length,
          )
        }}
      </ProgressRoundInfo>
      <ProgressRoundInfo
        v-for="c in layout.curves"
        :id="roundKey(c.round)"
        :key="roundKey(c.round)"
        v-model:open="open"
        v-model:pinned="pinned"
        :rounds="[c.round]"
        :label="`${roundName(t, c.round)}, ${t(`app.editing.progress.round.${c.round.state}`)}`"
        :x="rail - c.reach"
        :y="c.y"
        :width="size.width"
        :height="size.height"
        :rail="rail"
        :join="joinOf(roundKey(c.round))"
      />
    </div>
  </div>
</template>

<style scoped>
/* The picture keeps its shape on a narrow screen and scrolls sideways inside its card. */
.rail {
  overflow-x: auto;
}
.rail__picture {
  position: relative;
  min-width: 600px;
  max-width: 760px;
}
.rail__curves {
  position: absolute;
  inset: 0 auto auto 0;
  pointer-events: none;
}
.curve {
  fill: none;
  stroke: rgb(var(--v-theme-primary));
  stroke-width: 2.5;
}
.curve--open {
  stroke: rgb(var(--v-theme-warning));
  stroke-dasharray: 7 6;
}
.tip {
  fill: rgb(var(--v-theme-primary));
}
.tip--open {
  fill: rgb(var(--v-theme-warning));
}
.rail__steps {
  list-style: none;
  margin: 0;
}
.step {
  position: relative;
  min-height: 78px;
  padding: 8px 0 14px;
}
.step:last-child {
  min-height: 44px;
  padding-bottom: 0;
}
.step__line {
  position: absolute;
  left: -32px;
  top: 20px;
  height: 100%;
  width: 3px;
  transform: translateX(-50%);
  background: rgba(var(--v-theme-on-surface), 0.28);
}
.step__line--done {
  background: rgb(var(--v-theme-primary));
}
.step__dot {
  position: absolute;
  left: -32px;
  top: 20px;
  width: 24px;
  height: 24px;
  transform: translate(-50%, -50%);
  border-radius: 50%;
  border: 3px solid rgba(var(--v-theme-on-surface), 0.4);
  background: rgb(var(--v-theme-surface));
  display: grid;
  place-items: center;
}
/* R.X.14: work has begun here although the wave is not here yet: a green outline (grey stays "not reached yet"). */
.step--in_progress .step__dot {
  border-color: rgb(var(--v-theme-primary));
}
.step--now .step__dot::after {
  content: '';
  width: 10px;
  height: 10px;
  border-radius: 50%;
}
.step--done .step__dot {
  border-color: rgb(var(--v-theme-primary));
  background: rgb(var(--v-theme-primary));
  color: rgb(var(--v-theme-surface));
}
.step--now .step__dot {
  border-color: rgb(var(--v-theme-warning));
  box-shadow: 0 0 0 6px rgba(var(--v-theme-warning), 0.18);
}
.step--now .step__dot::after {
  background: rgb(var(--v-theme-warning));
}
.step__row {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 9px;
  align-items: center;
  min-height: 24px;
}
.step__name {
  font-weight: 600;
  font-size: 15px;
}
.step--not_started:not(.step--now) .step__name {
  opacity: 0.72;
}
.step__count {
  font-size: 13px;
  color: rgba(var(--v-theme-on-surface), 0.72);
}
.step__held {
  font-weight: 600;
  color: rgb(var(--v-theme-on-surface));
}
.step--now .step__held {
  color: rgb(var(--v-theme-warning));
}
.step__amber {
  color: rgb(var(--v-theme-warning));
  font-size: 13px;
  font-weight: 600;
}
/* Ruling R13: an unfinished strategy mark is told, not asked for. */
.step__note {
  font-size: 13px;
  opacity: 0.72;
}
.chip {
  font-size: 12px;
  font-weight: 700;
  border-radius: 999px;
  padding: 1px 9px;
  color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.15);
  border: 1px solid rgba(var(--v-theme-primary), 0.5);
}
.chip--open {
  color: rgb(var(--v-theme-warning));
  background: rgba(var(--v-theme-warning), 0.15);
  border-color: rgba(var(--v-theme-warning), 0.55);
}
</style>
