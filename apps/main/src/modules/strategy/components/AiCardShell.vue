<script setup lang="ts">
/**
 * PL-9.2 — what every draft of a concept, a script and a translation has in common: the dashed violet card with its label, why it cannot
 * be accepted yet, and the three things to do with it. The card inside draws the fields (slot `default`) and the form (slot `form`).
 *
 * Three things stop the accepting, as on the server: a text that is too long, a code of ours in a text, and a place somebody wrote in
 * since. Everything else is only said (ruling D6).
 */
import type { AiDraft } from '@catalyst/api-client'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps<{
  draft: AiDraft
  heading: string
  /** More than one draft can wait here, so they can be chosen together. */
  choosable?: boolean
  selected?: boolean
  /** A decision of this box is on its way. */
  busy: boolean
  /** Nothing can be accepted here now; the box says why. */
  approved: boolean
  editing: boolean
  saving: boolean
  error: string | null
}>()
const emit = defineEmits<{
  select: [on: boolean]
  accept: []
  throwAway: []
  edit: []
  cancel: []
  submit: []
}>()
const { t } = useI18n()

const tooLong = computed(() => props.draft.too_long.length > 0)
const hasCode = computed(() => props.draft.has_code.length > 0)
const taken = computed(() => (props.draft.place_taken ?? []).length > 0)
const acceptOff = computed(
  () => props.busy || props.approved || tooLong.value || hasCode.value || taken.value,
)
</script>

<template>
  <article
    class="ai-shell"
    :class="{ 'ai-shell--chosen': selected }"
    data-test="ai-draft"
    :data-draft-id="draft.id"
  >
    <header class="ai-shell__head">
      <v-checkbox-btn
        v-if="choosable"
        :model-value="selected"
        density="compact"
        color="primary"
        class="ai-shell__check"
        :disabled="busy || editing"
        :aria-label="t('app.strategy.ai.draft.choose', { title: heading })"
        data-test="ai-draft-choose"
        @update:model-value="(v: boolean) => emit('select', v)"
      />
      <h4 class="ai-shell__title" data-test="ai-draft-title">{{ heading }}</h4>
      <span class="ai-shell__tag" data-test="ai-draft-tag">
        <v-icon icon="mdi-creation-outline" size="12" aria-hidden="true" />
        {{ t('app.strategy.ai.label') }}
      </span>
    </header>
    <slot name="chips" />

    <div v-if="draft.edited || tooLong || hasCode" class="ai-shell__marks">
      <span v-if="draft.edited" class="ai-shell__mark" data-test="ai-draft-edited">
        <v-icon icon="mdi-pencil-outline" size="11" aria-hidden="true" />
        {{ t('app.strategy.ai.draft.edited') }}
      </span>
      <span
        v-if="tooLong"
        class="ai-shell__mark ai-shell__mark--stop"
        data-test="ai-draft-too-long"
      >
        <v-icon icon="mdi-alert-outline" size="12" aria-hidden="true" />
        {{ t('app.strategy.ai.draft.tooLong') }}
      </span>
      <span
        v-if="hasCode"
        class="ai-shell__mark ai-shell__mark--stop"
        data-test="ai-draft-has-code"
      >
        <v-icon icon="mdi-alert-outline" size="12" aria-hidden="true" />
        {{ t('app.strategy.ai.draft.hasCode') }}
      </span>
    </div>
    <p v-if="taken" class="ai-shell__taken" role="status" data-test="ai-draft-place-taken">
      <v-icon icon="mdi-alert-outline" size="16" aria-hidden="true" />
      {{ t('app.strategy.ai.why.placeTaken') }}
    </p>

    <form
      v-if="editing"
      class="ai-shell__form"
      data-test="ai-draft-form"
      @submit.prevent="emit('submit')"
    >
      <slot name="form" />
      <p v-if="error" class="ai-shell__error" role="alert" data-test="ai-draft-error">
        {{ error }}
      </p>
      <div class="ai-shell__actions">
        <v-btn
          size="small"
          variant="text"
          :disabled="saving"
          data-test="ai-draft-cancel"
          @click="emit('cancel')"
        >
          {{ t('app.strategy.cancel') }}
        </v-btn>
        <v-btn
          size="small"
          variant="flat"
          color="primary"
          type="submit"
          :loading="saving"
          data-test="ai-draft-save"
        >
          {{ t('app.strategy.save') }}
        </v-btn>
      </div>
    </form>
    <template v-else>
      <slot />
      <p v-if="error" class="ai-shell__error" role="alert" data-test="ai-draft-error">
        {{ error }}
      </p>
      <div class="ai-shell__actions ai-shell__actions--foot">
        <v-btn
          size="small"
          variant="text"
          :disabled="busy"
          data-test="ai-draft-throw-away"
          @click="emit('throwAway')"
        >
          {{ t('app.strategy.ai.draft.throwAway') }}
        </v-btn>
        <v-btn
          size="small"
          variant="outlined"
          :disabled="busy"
          data-test="ai-draft-edit"
          @click="emit('edit')"
        >
          {{ t('app.strategy.usp.edit') }}
        </v-btn>
        <v-btn
          size="small"
          variant="flat"
          color="primary"
          :disabled="acceptOff"
          data-test="ai-draft-accept"
          @click="emit('accept')"
        >
          {{ t('app.strategy.ai.draft.accept') }}
        </v-btn>
      </div>
    </template>
  </article>
</template>

<style scoped>
/* The same dashed violet card as a USP's draft (`AiDraftCard.vue`): no frame draws a draft that waits (plan 5.2). */
.ai-shell {
  /* A narrow card (a laptop): what is inside puts its names above its texts. */
  container-type: inline-size;
  --ai: var(--agency-brand-violet);
  display: flex;
  flex-direction: column;
  gap: 12px;
  min-width: 0;
  padding: 16px;
  border: 1px dashed color-mix(in srgb, var(--ai) 55%, transparent);
  border-radius: 12px;
  background: rgb(var(--v-theme-surface));
}
.ai-shell--chosen {
  border-style: solid;
  border-color: var(--ai);
}
.ai-shell__head {
  display: flex;
  align-items: flex-start;
  gap: 8px;
}
.ai-shell__check {
  flex: none;
  margin: -6px 0 0 -8px;
}
.ai-shell__title {
  flex: 1 1 auto;
  min-width: 0;
  margin: 0;
  font-size: 16px;
  font-weight: 600;
  line-height: normal;
  color: rgb(var(--v-theme-on-surface));
  overflow-wrap: anywhere;
}
.ai-shell__tag {
  display: inline-flex;
  flex: none;
  align-items: center;
  gap: 4px;
  font-size: 11px;
  line-height: 18px;
  color: var(--ai);
  white-space: nowrap;
}
.ai-shell__marks {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}
.ai-shell__mark {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 2px 8px;
  border-radius: 9999px;
  font-size: 11px;
  line-height: normal;
  color: rgb(var(--v-theme-on-surface-variant));
  background: color-mix(in srgb, rgb(var(--v-theme-on-surface)) 8%, transparent);
}
.ai-shell__mark--stop {
  color: rgb(var(--v-theme-warning-text));
  background: color-mix(in srgb, var(--agency-brand-amber) 14%, transparent);
}
.ai-shell__taken {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0;
  padding: 10px 12px;
  border: 1px solid color-mix(in srgb, var(--agency-brand-amber) 40%, transparent);
  border-radius: 8px;
  background: color-mix(in srgb, var(--agency-brand-amber) 10%, transparent);
  font-size: 13px;
  line-height: 19px;
  color: rgb(var(--v-theme-on-surface));
}
.ai-shell__taken .v-icon {
  flex: none;
  margin-top: 2px;
  color: var(--agency-brand-amber);
}
.ai-shell__form {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.ai-shell__error {
  margin: 0;
  font-size: 13px;
  color: rgb(var(--v-theme-error));
}
.ai-shell__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 8px;
}
.ai-shell__actions--foot {
  margin-top: auto;
  padding-top: 10px;
  border-top: 1px solid rgb(var(--v-theme-border-color));
}
.ai-shell__actions :deep(.v-btn) {
  text-transform: none;
  letter-spacing: normal;
}
</style>
