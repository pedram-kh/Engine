<script setup lang="ts">
/**
 * PL-7.1 (plan §3 "Web") — what an editor sees at any agency address: one plain sentence and the way back to My jobs. It names
 * nothing about the page that was asked for and loads nothing.
 */
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
</script>

<template>
  <div class="not-available" role="status" data-test="editor-not-available">
    <v-icon icon="mdi-lock-outline" size="40" class="mb-3" />
    <h1 class="text-h6 mb-1">{{ t('app.editing.notAvailable.title') }}</h1>
    <p class="text-body-2 text-medium-emphasis mb-4">{{ t('app.editing.notAvailable.body') }}</p>
    <v-btn
      :to="{ name: 'editor.jobs' }"
      color="primary"
      class="text-none"
      data-test="editor-not-available-back"
    >
      {{ t('app.editing.notAvailable.back') }}
    </v-btn>
  </div>
</template>

<style scoped>
.not-available {
  max-width: 480px;
  margin: 64px auto;
  text-align: center;
}
</style>
