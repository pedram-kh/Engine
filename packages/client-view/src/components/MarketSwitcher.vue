<script setup lang="ts">
import { useI18n } from 'vue-i18n'

import type { CvMarket } from '../types'

defineProps<{ markets: CvMarket[]; selected: string | null; languages: string }>()
const emit = defineEmits<{ select: [market: string] }>()
const { t } = useI18n()
</script>

<template>
  <div class="cv-markets" data-test="cv-markets">
    <span class="cv-markets__label">{{ t('cv.market.label') }}</span>
    <button
      v-for="m in markets"
      :key="m.id"
      type="button"
      class="cv-market"
      :class="{ 'cv-market--on': m.id === selected }"
      :aria-pressed="m.id === selected"
      data-test="cv-market"
      :data-market="m.id"
      @click="emit('select', m.id)"
    >
      <span class="cv-market__code">{{ m.code }}</span
      >{{ m.name }}
    </button>
    <span v-if="languages" class="cv-markets__languages" data-test="cv-languages">
      <span class="mdi mdi-translate" aria-hidden="true"></span
      >{{ t('cv.market.showing', { languages }) }}
    </span>
  </div>
</template>
