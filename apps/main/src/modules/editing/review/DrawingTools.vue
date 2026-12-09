<script setup lang="ts">
/**
 * PL-7.3 Stage 2 — the drawing tools (plan Q17): pen, arrow, rectangle, ellipse; five colours; three widths; undo and clear. Shown
 * only on a computer (the page hides them at phone width with one line saying why). The shape count against the limit of 20.
 */
import { useI18n } from 'vue-i18n'
import {
  EDITING_DRAWING_COLORS,
  EDITING_DRAWING_LIMITS,
  EDITING_DRAWING_TYPES,
  type EditingDrawingColor,
  type EditingDrawingType,
} from '@catalyst/api-client'

import { DRAWING_COLORS } from '@/modules/editing/review/reviewMath'

defineProps<{ count: number; full: boolean }>()
const tool = defineModel<EditingDrawingType>('tool', { required: true })
const color = defineModel<EditingDrawingColor>('color', { required: true })
const width = defineModel<number>('width', { required: true })
const emit = defineEmits<{ undo: []; clear: [] }>()

const { t } = useI18n()

const ICONS: Record<EditingDrawingType, string> = {
  pen: 'mdi-draw',
  arrow: 'mdi-arrow-top-right',
  rect: 'mdi-rectangle-outline',
  ellipse: 'mdi-ellipse-outline',
}
</script>

<template>
  <div
    class="drawing-tools"
    role="toolbar"
    :aria-label="t('app.editing.review.draw.tools')"
    data-test="review-draw-tools"
  >
    <div class="drawing-tools__group">
      <v-btn
        v-for="k in EDITING_DRAWING_TYPES"
        :key="k"
        :icon="ICONS[k]"
        size="small"
        :variant="tool === k ? 'tonal' : 'text'"
        :color="tool === k ? 'primary' : undefined"
        :aria-label="t(`app.editing.review.draw.tool.${k}`)"
        :aria-pressed="tool === k"
        :data-test="`review-draw-tool-${k}`"
        @click="tool = k"
      />
    </div>
    <div class="drawing-tools__group">
      <button
        v-for="c in EDITING_DRAWING_COLORS"
        :key="c"
        type="button"
        class="drawing-tools__swatch"
        :class="{ 'drawing-tools__swatch--on': color === c }"
        :style="{ '--swatch': DRAWING_COLORS[c] }"
        :aria-label="t(`app.editing.review.draw.color.${c}`)"
        :aria-pressed="color === c"
        :data-test="`review-draw-color-${c}`"
        @click="color = c"
      />
    </div>
    <div class="drawing-tools__group">
      <button
        v-for="w in [1, 2, 3]"
        :key="w"
        type="button"
        class="drawing-tools__width"
        :class="{ 'drawing-tools__width--on': width === w }"
        :aria-label="t('app.editing.review.draw.width', { n: w })"
        :aria-pressed="width === w"
        :data-test="`review-draw-width-${w}`"
        @click="width = w"
      >
        <span :style="{ height: `${w * 2}px` }" />
      </button>
    </div>
    <div class="drawing-tools__group">
      <v-btn
        icon="mdi-undo"
        size="small"
        variant="text"
        :disabled="count === 0"
        :aria-label="t('app.editing.review.draw.undo')"
        data-test="review-draw-undo"
        @click="emit('undo')"
      />
      <v-btn
        icon="mdi-delete-outline"
        size="small"
        variant="text"
        :disabled="count === 0"
        :aria-label="t('app.editing.review.draw.clear')"
        data-test="review-draw-clear"
        @click="emit('clear')"
      />
      <span class="drawing-tools__count" data-test="review-draw-count">
        {{ t('app.editing.review.draw.count', { n: count, max: EDITING_DRAWING_LIMITS.shapes }) }}
      </span>
    </div>
    <p v-if="full" class="drawing-tools__full" role="status" data-test="review-draw-full">
      {{ t('app.editing.review.draw.full') }}
    </p>
  </div>
</template>

<style scoped>
.drawing-tools {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
  padding: 8px 0 0;
}
.drawing-tools__group {
  display: flex;
  align-items: center;
  gap: 6px;
}
.drawing-tools__swatch {
  background: var(--swatch);
  width: 20px;
  height: 20px;
  border-radius: 50%;
  border: 2px solid transparent;
  cursor: pointer;
}
.drawing-tools__swatch--on {
  border-color: rgb(var(--v-theme-on-surface));
  box-shadow: 0 0 0 2px rgb(var(--v-theme-background));
}
.drawing-tools__width {
  width: 28px;
  height: 24px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: 6px;
  border: 1px solid transparent;
  background: none;
  cursor: pointer;
}
.drawing-tools__width span {
  display: block;
  width: 16px;
  border-radius: 2px;
  background: rgb(var(--v-theme-on-surface));
}
.drawing-tools__width--on {
  border-color: rgba(var(--v-theme-on-surface), 0.4);
}
.drawing-tools__count {
  font-size: 12px;
  color: rgb(var(--v-theme-text-tertiary));
}
.drawing-tools__full {
  width: 100%;
  margin: 0;
  font-size: 12px;
  color: rgb(var(--v-theme-warning));
}
</style>
