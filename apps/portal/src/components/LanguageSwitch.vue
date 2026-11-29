<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import { LANGUAGE_NAMES } from '@/i18n/languageNames'
import { SUPPORTED, setLocale } from '@/i18n'

const { locale, t } = useI18n()
const items = computed(() =>
  SUPPORTED.map((code) => ({ value: code, title: LANGUAGE_NAMES[code] ?? code })),
)

function onChange(next: string): void {
  void setLocale(next, true)
}
</script>

<template>
  <v-select
    :model-value="locale"
    :items="items"
    :label="t('language.label')"
    variant="outlined"
    density="compact"
    hide-details
    class="portal-language"
    data-test="portal-language"
    @update:model-value="onChange"
  />
</template>

<style scoped>
.portal-language {
  /* A small quiet control. Vuetify gives an input `flex: 1 1 auto`; in a column that once stretched it to the page height. */
  flex: none;
  width: 120px;
}
</style>
