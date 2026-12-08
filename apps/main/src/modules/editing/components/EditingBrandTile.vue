<script setup lang="ts">
/** PL-7.1 — frame 01's brand square: the brand's first letters on its colour (the agency's brand palette, seeded by the brand id). */
import { computed } from 'vue'

import { brandColorVar, effectiveBrandColor } from '@/modules/agency/composables/brandColor'

const props = withDefaults(defineProps<{ name: string | null; seed: string; size?: number }>(), {
  size: 36,
})

const initials = computed(() =>
  (props.name ?? '?')
    .split(/\s+/)
    .filter((w) => w !== '')
    .slice(0, 2)
    .map((w) => w[0]?.toUpperCase() ?? '')
    .join(''),
)
const background = computed(() => brandColorVar(effectiveBrandColor(null, props.seed)))
</script>

<template>
  <span
    class="editing-brand-tile"
    :style="{ background, width: `${size}px`, height: `${size}px` }"
    aria-hidden="true"
  >
    {{ initials }}
  </span>
</template>

<style scoped>
.editing-brand-tile {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  border-radius: 8px;
  color: rgb(var(--v-theme-on-primary));
  font-size: 11px;
  font-weight: 800;
  letter-spacing: 0.2px;
}
</style>
