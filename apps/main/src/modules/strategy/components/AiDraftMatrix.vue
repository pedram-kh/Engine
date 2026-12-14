<script setup lang="ts">
/**
 * PL-9.1 walk F7 — the matrix drafts laid out like the matrix they are for: personas as columns, USPs as rows, each draft where its cell
 * is. A cell without a draft is empty and quiet. The sizes are MatrixTable's (frame 13:1375): the USP column is pinned, a persona column is
 * at least 280 px, and only this box scrolls sideways, never the page. The card itself comes from the box, through the slot.
 */
import type { AiDraft } from '@catalyst/api-client'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { brandColorVar } from '@/modules/agency/composables/brandColor'
import { cellKey } from '../matrixLogic'

const props = defineProps<{
  usps: Array<{ id: string; title: string; color_key: string }>
  personas: Array<{ id: string; code: string; title: string }>
  drafts: AiDraft[]
}>()
defineSlots<{ default(props: { draft: AiDraft }): unknown }>()

const { t } = useI18n()
const scrolled = ref(false)
const at = computed(
  () => new Map(props.drafts.map((d) => [cellKey(d.persona ?? '', d.usp ?? ''), d])),
)

function onScroll(e: Event): void {
  scrolled.value = (e.currentTarget as HTMLElement).scrollLeft > 0
}
</script>

<template>
  <div class="aim" data-test="ai-matrix" @scroll.passive="onScroll">
    <div
      class="aim__grid"
      :class="{ 'aim__grid--scrolled': scrolled }"
      :style="{ '--aim-cols': personas.length }"
    >
      <div class="aim__corner">{{ t('app.strategy.matrix.corner') }}</div>
      <div v-for="p in personas" :key="p.id" class="aim__persona" data-test="ai-matrix-persona">
        <span class="aim__code">{{ p.code }}</span
        >{{ p.title }}
      </div>
      <template v-for="u in usps" :key="u.id">
        <div
          class="aim__usp"
          :style="{ '--usp-color': brandColorVar(u.color_key) }"
          data-test="ai-matrix-usp"
        >
          <span class="aim__dot" aria-hidden="true" /><span class="aim__name">{{ u.title }}</span>
        </div>
        <div
          v-for="p in personas"
          :key="`${u.id}:${p.id}`"
          class="aim__cell"
          data-test="ai-matrix-cell"
          :data-persona-id="p.id"
          :data-usp-id="u.id"
        >
          <template v-for="d in [at.get(cellKey(p.id, u.id))]" :key="d?.id ?? 'none'">
            <slot v-if="d" :draft="d" />
          </template>
        </div>
      </template>
    </div>
  </div>
</template>

<style scoped>
.aim {
  overflow-x: auto;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 10px;
  background: rgb(var(--v-theme-surface));
}
.aim__grid {
  --aim-pin: 230px;
  display: grid;
  grid-template-columns: var(--aim-pin) repeat(var(--aim-cols), minmax(280px, 1fr));
  min-width: calc(var(--aim-pin) + var(--aim-cols) * 280px);
}
@media (max-width: 719px) {
  .aim__grid {
    --aim-pin: 120px;
  }
}
.aim__corner,
.aim__usp {
  position: sticky;
  left: 0;
  z-index: 2;
  border-right: 1px solid rgb(var(--v-theme-border-color));
  transition: box-shadow 0.15s;
}
.aim__grid--scrolled .aim__corner,
.aim__grid--scrolled .aim__usp {
  box-shadow: 6px 0 12px -6px var(--agency-matrix-shadow-soft);
}
.aim__corner,
.aim__persona {
  padding: 10px 16px;
  background: rgb(var(--v-theme-surface-bright));
}
.aim__corner {
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.6px;
  text-transform: uppercase;
  color: rgb(var(--v-theme-text-tertiary));
}
.aim__persona {
  font-size: 13px;
  font-weight: 600;
  line-height: 18px;
  color: rgb(var(--v-theme-on-surface));
  overflow-wrap: anywhere;
}
.aim__code {
  margin-right: 8px;
  color: rgb(var(--v-theme-text-tertiary));
}
.aim__usp {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  padding: 14px 16px;
  border-top: 1px solid rgb(var(--v-theme-border-color));
  background: rgb(var(--v-theme-surface));
}
.aim__dot {
  flex: none;
  width: 8px;
  height: 8px;
  margin-top: 5px;
  border-radius: 9999px;
  background: var(--usp-color);
}
.aim__name {
  min-width: 0;
  font-size: 13px;
  font-weight: 600;
  line-height: 18px;
  color: rgb(var(--v-theme-on-surface));
  overflow-wrap: anywhere;
}
.aim__cell {
  min-width: 0;
  padding: 8px;
  border-top: 1px solid rgb(var(--v-theme-border-color));
}
.aim__cell + .aim__cell {
  border-left: 1px solid rgb(var(--v-theme-border-color));
}
</style>
