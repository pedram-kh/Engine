<script setup lang="ts">
/**
 * PL-6X.1 — "Extra files" at the bottom of one script group: photos, voice notes and video that help the editor. Add, watch the progress,
 * write a note (300 characters, "Saved"), remove. Allowed after Submit and until editing starts (the server says `open`). "n of 30".
 * Everything shown is plain text: a file name is drawn as text and the file itself is never put on this page.
 */
import { formatFileSize } from '@catalyst/api-client'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import type { useCreatorExtras } from '../footage/useCreatorExtras'
import CreatorExtraRow from './CreatorExtraRow.vue'

const props = defineProps<{
  scriptNumber: number
  ex: ReturnType<typeof useCreatorExtras>
  /** The brief is read: until then nothing can be added. */
  acknowledged: boolean
}>()
const { t } = useI18n()

const items = computed(() => props.ex.itemsOf(props.scriptNumber))
const scriptId = computed(() => props.ex.scriptId(props.scriptNumber))
const pending = computed(() => (scriptId.value === null ? [] : props.ex.pendingOf(scriptId.value)))
const count = computed(() => props.ex.countOf(props.scriptNumber))
const full = computed(() => count.value >= props.ex.perScript.value)
</script>

<template>
  <section class="cfx" :data-testid="`creator-extras-${scriptNumber}`">
    <div class="cfx__head">
      <h3 class="cfx__title">{{ t('creator.ui.footage.extras.title') }}</h3>
      <span class="cfx__count" data-testid="extras-count">{{
        t('creator.ui.footage.extras.count', { n: count, max: ex.perScript.value })
      }}</span>
    </div>
    <p class="cfx__hint">{{ t('creator.ui.footage.extras.hint') }}</p>

    <ul v-if="items.length > 0" class="cfx__list" data-testid="extras-list">
      <CreatorExtraRow
        v-for="e in items"
        :key="e.id"
        :item="e"
        :open="ex.open.value"
        :note-max="ex.noteMax.value"
        :status="ex.noteStatus.value[e.id]"
        :remove-error="ex.removeError.value[e.id]"
        @note="(text) => void ex.saveNote(e.id, text)"
        @remove="void ex.remove(e.id)"
      />
    </ul>
    <p v-else-if="pending.length === 0" class="cfx__empty" data-testid="extras-empty">
      {{ t('creator.ui.footage.extras.empty') }}
    </p>

    <ul v-if="pending.length > 0" class="cfx__list" data-testid="extras-pending">
      <li
        v-for="p in pending"
        :key="p.key"
        class="cfx__pending"
        :data-phase="p.phase"
        data-testid="extra-pending"
      >
        <span class="cfx__pname">{{ p.name ?? '' }}</span>
        <template v-if="p.phase !== 'failed'">
          <v-progress-linear
            :model-value="p.percent"
            :indeterminate="p.phase === 'finishing'"
            height="6"
            rounded
            color="primary"
            :aria-label="t('creator.ui.footage.extras.title')"
            data-testid="extra-progress"
          />
          <span class="cfx__pstate">{{
            p.phase === 'finishing'
              ? t('creator.ui.footage.state.finishing')
              : t('creator.ui.footage.state.uploading', { percent: p.percent })
          }}</span>
          <v-btn size="small" variant="text" data-testid="extra-cancel" @click="ex.cancel(p.key)">{{
            t('creator.ui.footage.cancel')
          }}</v-btn>
        </template>
        <template v-else>
          <p v-if="p.error" class="cfx__err" role="alert" data-testid="extra-error">
            {{
              p.error === 'extraType'
                ? t('creator.ui.footage.extras.errors.type')
                : p.error === 'extrasLimit'
                  ? t('creator.ui.footage.errors.extrasLimit', { max: ex.perScript.value })
                  : t(`creator.ui.footage.errors.${p.error}`)
            }}
          </p>
          <div class="cfx__pact">
            <v-btn
              v-if="p.source"
              size="small"
              variant="flat"
              color="primary"
              data-testid="extra-retry"
              @click="void ex.retry(p.key)"
              >{{ t('creator.ui.footage.retry') }}</v-btn
            >
            <v-btn
              size="small"
              variant="text"
              data-testid="extra-dismiss"
              @click="ex.dismiss(p.key)"
              >{{ t('creator.ui.footage.extras.dismiss') }}</v-btn
            >
          </div>
        </template>
      </li>
    </ul>

    <p v-if="!acknowledged" class="cfx__note" data-testid="extras-closed">
      {{ t('creator.ui.footage.extras.closedBrief') }}
    </p>
    <p v-else-if="!ex.open.value" class="cfx__note" data-testid="extras-locked">
      {{ t('creator.ui.footage.errors.editingStarted') }}
    </p>
    <template v-else>
      <v-btn
        size="small"
        variant="outlined"
        prepend-icon="mdi-paperclip"
        :disabled="full"
        data-testid="extras-add"
        @click="void ex.add(scriptNumber)"
        >{{ t('creator.ui.footage.extras.add') }}</v-btn
      >
      <p v-if="full" class="cfx__note" data-testid="extras-full">
        {{ t('creator.ui.footage.errors.extrasLimit', { max: ex.perScript.value }) }}
      </p>
      <p class="cfx__types">
        {{ t('creator.ui.footage.extras.types', { size: formatFileSize(2147483648) }) }}
      </p>
    </template>
  </section>
</template>

<style scoped>
.cfx {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 8px;
  padding: 14px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 12px;
  min-width: 0;
}
.cfx__head {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 8px;
  width: 100%;
}
.cfx__title {
  margin: 0;
  font-size: 15px;
  font-weight: 700;
}
.cfx__count,
.cfx__hint,
.cfx__types,
.cfx__empty,
.cfx__pstate {
  margin: 0;
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.cfx__list {
  display: flex;
  flex-direction: column;
  gap: 8px;
  width: 100%;
  margin: 0;
  padding: 0;
}
.cfx__pending {
  display: flex;
  flex-direction: column;
  gap: 4px;
  padding: 10px 12px;
  list-style: none;
  border: 1px dashed rgb(var(--v-theme-primary));
  border-radius: 10px;
}
.cfx__pending[data-phase='failed'] {
  border-color: rgb(var(--v-theme-error));
}
.cfx__pname {
  font-size: 13px;
  overflow-wrap: anywhere;
}
.cfx__err {
  margin: 0;
  font-size: 13px;
  color: rgb(var(--v-theme-error));
}
.cfx__note {
  margin: 0;
  font-size: 13px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.cfx__pact {
  display: flex;
  gap: 8px;
}
</style>
