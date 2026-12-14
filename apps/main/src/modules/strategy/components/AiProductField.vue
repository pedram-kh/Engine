<script setup lang="ts">
/**
 * PL-9.2 (ruling T2) — the one line that says what the product is, sent with every script and translation. It is filled in from what the
 * brand's own texts give and can be typed over. When the brand has several products nothing is guessed: their names are there to press.
 */
import { AI_PRODUCT_MAX } from '@catalyst/api-client'
import { useI18n } from 'vue-i18n'

defineProps<{ modelValue: string; names: string[] }>()
const emit = defineEmits<{ 'update:modelValue': [value: string] }>()
const { t } = useI18n()
</script>

<template>
  <div class="ai-product">
    <v-text-field
      :model-value="modelValue"
      :label="t('app.strategy.ai.ask.product')"
      :hint="t('app.strategy.ai.ask.productHint')"
      persistent-hint
      variant="outlined"
      density="comfortable"
      :maxlength="AI_PRODUCT_MAX"
      data-test="ai-ask-product"
      @update:model-value="(v: string | null) => emit('update:modelValue', v ?? '')"
    />
    <div v-if="names.length > 1" class="ai-product__names" data-test="ai-ask-product-names">
      <button
        v-for="name in names"
        :key="name"
        type="button"
        class="ai-product__name"
        :class="{ 'ai-product__name--on': name === modelValue }"
        :aria-pressed="name === modelValue"
        data-test="ai-ask-product-name"
        @click="emit('update:modelValue', name)"
      >
        {{ name }}
      </button>
    </div>
  </div>
</template>

<style scoped>
.ai-product {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.ai-product__names {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}
.ai-product__name {
  max-width: 100%;
  padding: 4px 10px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 9999px;
  background: none;
  font: inherit;
  font-size: 12px;
  line-height: normal;
  color: rgb(var(--v-theme-on-surface));
  overflow-wrap: anywhere;
  cursor: pointer;
}
.ai-product__name--on {
  border-color: var(--agency-brand-violet);
  background: color-mix(in srgb, var(--agency-brand-violet) 16%, transparent);
}
.ai-product__name:focus-visible {
  outline: 2px solid rgb(var(--v-theme-primary));
  outline-offset: 1px;
}
</style>
