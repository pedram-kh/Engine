<script setup lang="ts">
import { useI18n } from 'vue-i18n'

defineProps<{ icon: string; title: string; body?: string; retry?: boolean }>()
const emit = defineEmits<{ retry: [] }>()
const { t } = useI18n()
</script>

<template>
  <div class="cv-state" role="status" data-test="cv-state">
    <span class="mdi" :class="icon" aria-hidden="true"></span>
    <p class="cv-state__title" data-test="cv-state-title">{{ title }}</p>
    <p v-if="body" class="cv-muted" data-test="cv-state-body">{{ body }}</p>
    <button v-if="retry" type="button" class="cv-btn" data-test="cv-retry" @click="emit('retry')">
      {{ t('cv.state.retry') }}
    </button>
  </div>
</template>
