<script setup lang="ts">
/**
 * PL-7.3 Stage 2 — the drawing over the video PICTURE (plan §1.5). An SVG laid exactly over the picture box (`pictureBox`), with a
 * 0..1 view box stretched to it: a stored point [x, y] is drawn at that share of the picture's width and height, whatever the
 * player's size, and the black bars never move it. Lines keep their pixel thickness (`vector-effect: non-scaling-stroke`); an arrow
 * head is worked out in pixels so it keeps its shape on a tall picture.
 *
 * When `editable`, the reviewer draws with the pointer: a pen follows the pointer, an arrow, a rectangle and an ellipse go from where
 * the pointer went down to where it came up. Each finished shape is emitted as `add` (points relative to the picture, 4 decimals).
 */
import { computed, ref } from 'vue'
import type {
  EditingDrawingColor,
  EditingDrawingShape,
  EditingDrawingType,
} from '@catalyst/api-client'

import {
  DRAWING_COLORS,
  arrowHead,
  makeShape,
  strokePx,
  toPicture,
  type Box,
} from '@/modules/editing/review/reviewMath'

const props = defineProps<{
  picture: Box
  shapes: readonly EditingDrawingShape[]
  editable: boolean
  tool: EditingDrawingType
  color: EditingDrawingColor
  width: number
}>()
const emit = defineEmits<{ add: [shape: EditingDrawingShape] }>()

const svg = ref<SVGSVGElement | null>(null)
const drawing = ref<Array<[number, number]> | null>(null)

const style = computed(() => ({
  left: `${props.picture.left}px`,
  top: `${props.picture.top}px`,
  width: `${props.picture.width}px`,
  height: `${props.picture.height}px`,
}))

const draft = computed<EditingDrawingShape | null>(() =>
  drawing.value === null ? null : makeShape(props.tool, props.color, props.width, drawing.value),
)

const shown = computed(() => {
  const list = [...props.shapes]
  if (draft.value !== null) list.push(draft.value)
  return list
})

function point(e: PointerEvent): [number, number] | null {
  const el = svg.value
  if (el === null) return null
  const r = el.getBoundingClientRect()
  return toPicture(e.clientX - r.left, e.clientY - r.top, {
    left: 0,
    top: 0,
    width: r.width,
    height: r.height,
  })
}

function down(e: PointerEvent): void {
  if (!props.editable) return
  const p = point(e)
  if (p === null) return
  ;(e.target as Element).setPointerCapture?.(e.pointerId)
  drawing.value = [p]
  e.preventDefault()
}

function move(e: PointerEvent): void {
  if (drawing.value === null) return
  const p = point(e)
  if (p === null) return
  if (props.tool === 'pen') {
    const last = drawing.value[drawing.value.length - 1]!
    if (Math.abs(last[0] - p[0]) + Math.abs(last[1] - p[1]) >= 0.002) {
      drawing.value = [...drawing.value, p]
    }
  } else {
    drawing.value = [drawing.value[0]!, p]
  }
}

function up(e: PointerEvent): void {
  if (drawing.value === null) return
  const p = point(e)
  const pts = drawing.value
  if (p !== null && props.tool !== 'pen') pts.splice(1, pts.length - 1, p)
  const shape = makeShape(props.tool, props.color, props.width, pts)
  drawing.value = null
  if (shape !== null) emit('add', shape)
}

function stroke(s: EditingDrawingShape): number {
  return strokePx(s.width, props.picture)
}

function polyline(points: ReadonlyArray<readonly [number, number]>): string {
  return points.map((p) => `${p[0]},${p[1]}`).join(' ')
}

function head(s: EditingDrawingShape): string {
  const [a, b] = [s.points[0]!, s.points[1]!]
  const [l, r] = arrowHead(a, b, props.picture, stroke(s) * 3 + 6)
  return polyline([l, b, r])
}
</script>

<template>
  <svg
    ref="svg"
    class="drawing-layer"
    :class="{ 'drawing-layer--editable': editable }"
    :style="style"
    viewBox="0 0 1 1"
    preserveAspectRatio="none"
    data-test="review-drawing-layer"
    :data-editable="editable ? 'yes' : 'no'"
    @pointerdown="down"
    @pointermove="move"
    @pointerup="up"
    @pointercancel="drawing = null"
  >
    <g
      v-for="(s, i) in shown"
      :key="i"
      :stroke="DRAWING_COLORS[s.color]"
      :stroke-width="stroke(s)"
      fill="none"
      stroke-linecap="round"
      stroke-linejoin="round"
      data-test="review-shape"
      :data-type="s.type"
      :data-x="s.points[0]![0]"
      :data-y="s.points[0]![1]"
    >
      <polyline
        v-if="s.type === 'pen'"
        :points="polyline(s.points)"
        vector-effect="non-scaling-stroke"
      />
      <rect
        v-else-if="s.type === 'rect'"
        :x="Math.min(s.points[0]![0], s.points[1]![0])"
        :y="Math.min(s.points[0]![1], s.points[1]![1])"
        :width="Math.abs(s.points[1]![0] - s.points[0]![0])"
        :height="Math.abs(s.points[1]![1] - s.points[0]![1])"
        vector-effect="non-scaling-stroke"
      />
      <ellipse
        v-else-if="s.type === 'ellipse'"
        :cx="(s.points[0]![0] + s.points[1]![0]) / 2"
        :cy="(s.points[0]![1] + s.points[1]![1]) / 2"
        :rx="Math.abs(s.points[1]![0] - s.points[0]![0]) / 2"
        :ry="Math.abs(s.points[1]![1] - s.points[0]![1]) / 2"
        vector-effect="non-scaling-stroke"
      />
      <template v-else>
        <line
          :x1="s.points[0]![0]"
          :y1="s.points[0]![1]"
          :x2="s.points[1]![0]"
          :y2="s.points[1]![1]"
          vector-effect="non-scaling-stroke"
        />
        <polyline :points="head(s)" vector-effect="non-scaling-stroke" />
      </template>
    </g>
  </svg>
</template>

<style scoped>
.drawing-layer {
  position: absolute;
  overflow: visible;
  pointer-events: none;
}
.drawing-layer--editable {
  pointer-events: auto;
  cursor: crosshair;
  touch-action: none;
  outline: 1px dashed rgba(var(--v-theme-on-primary), 0.35);
}
</style>
