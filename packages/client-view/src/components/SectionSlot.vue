<script setup lang="ts">
/**
 * One mounted copy of a section. `shown` is what the person sees; `staged` is a copy that is still loading, kept out of sight (laid
 * over the box, invisible, not focusable) so the previous content stays on screen until this one is ready; `cached` is a copy
 * already opened in this visit, kept hidden so coming back to it shows at once.
 */
import { provide } from 'vue'

import { CV_SETTLE } from './slotKey'

defineProps<{ mode: 'shown' | 'staged' | 'cached' }>()
const emit = defineEmits<{ settled: [] }>()
provide(CV_SETTLE, () => emit('settled'))
</script>

<template>
  <div
    class="cv-slot"
    :class="`cv-slot--${mode}`"
    :aria-hidden="mode === 'shown' ? undefined : 'true'"
    :inert="mode !== 'shown'"
    :data-slot="mode"
  >
    <slot />
  </div>
</template>

<style scoped>
.cv-slot--staged {
  position: absolute;
  top: 0;
  left: 0;
  width: 100%;
  visibility: hidden;
  pointer-events: none;
}
.cv-slot--cached {
  display: none;
}
</style>
