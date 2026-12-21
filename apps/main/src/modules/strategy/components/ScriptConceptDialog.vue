<script setup lang="ts">
/**
 * Staging walk, part 2 — "Choose a concept": every script is made from ONE concept, so it is picked when a script is added, and in the
 * Brief of a script from before concepts or of a Draft. The market's concepts, those of the creator's persona first, each with its
 * status: any status can be chosen. One concept is still shown (nothing is picked in silence). A market with none says so, with
 * the way to step 4. The list is read on every open. No design frame: built from the module's confirm dialog and the concept card's pill.
 */
import type { WaveConceptResource } from '@catalyst/api-client'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { RouteLocationRaw } from 'vue-router'

import { strategyApi, type WaveScope } from '../api/strategy.api'
import { conceptGroups } from '../scriptsLogic'
import ConceptStatusPill from './ConceptStatusPill.vue'

const props = defineProps<{
  modelValue: boolean
  scope: WaveScope
  /** The market's id. */
  market: string
  marketName: string
  /** The creator's persona, whose concepts come first; null when the creator has none. */
  persona: string | null
  /** The concept the script names now. */
  current: string | null
  title: string
  confirmLabel: string
  busy: boolean
  error: string | null
  conceptsTo: RouteLocationRaw
}>()
const emit = defineEmits<{ 'update:modelValue': [value: boolean]; pick: [concept: string] }>()
const { t } = useI18n()

const concepts = ref<WaveConceptResource[] | null>(null)
const failed = ref(false)
const picked = ref<string | null>(null)
let session = 0

async function load(): Promise<void> {
  const mine = ++session
  failed.value = false
  concepts.value = null
  try {
    const list = (await strategyApi.listConcepts(props.scope, props.market)).data
    if (mine !== session) return
    concepts.value = list
    if (!list.some((c) => c.id === picked.value)) picked.value = null
  } catch {
    if (mine === session) failed.value = true
  }
}
watch(
  () => props.modelValue,
  (open) => {
    if (!open) {
      session++
      return
    }
    picked.value = props.current
    void load()
  },
  { immediate: true },
)
// The concept that was picked was deleted meanwhile: the list on the screen is read again under the message.
watch(
  () => props.error,
  (e) => {
    if (e !== null && props.modelValue) void load()
  },
)

const groups = computed(() => conceptGroups(concepts.value ?? [], props.persona))
const none = computed(() => concepts.value !== null && concepts.value.length === 0)
const ready = computed(() => picked.value !== null && picked.value !== props.current)

function close(): void {
  if (!props.busy) emit('update:modelValue', false)
}
function confirm(): void {
  if (picked.value !== null && ready.value && !props.busy) emit('pick', picked.value)
}
</script>

<template>
  <v-dialog
    :model-value="modelValue"
    max-width="560"
    scrollable
    data-test="script-concept-dialog"
    @update:model-value="
      (v: boolean) => {
        if (!v) close()
      }
    "
  >
    <v-card>
      <v-card-title class="text-h6 text-wrap text-break pt-4 px-6" data-test="script-concept-title">
        {{ title }}
      </v-card-title>
      <v-card-text class="cpick px-6">
        <div v-if="none" data-test="script-concept-none">
          <p class="cpick__strong">{{ t('app.strategy.scripts.concept.none.title') }}</p>
          <p class="cpick__p">
            {{ t('app.strategy.scripts.concept.none.body', { market: marketName }) }}
          </p>
        </div>
        <p v-else class="cpick__p">{{ t('app.strategy.scripts.concept.pick.body') }}</p>

        <v-skeleton-loader
          v-if="concepts === null && !failed"
          type="list-item-two-line, list-item-two-line"
          data-test="script-concept-loading"
        />
        <v-alert v-if="failed" type="error" variant="tonal" density="compact">
          {{ t('app.strategy.errors.loadFailed') }}
          <template #append>
            <v-btn size="small" variant="outlined" data-test="script-concept-retry" @click="load">{{
              t('app.strategy.scripts.save.retry')
            }}</v-btn>
          </template>
        </v-alert>

        <v-radio-group
          v-if="concepts !== null && concepts.length > 0"
          v-model="picked"
          :aria-label="t('app.strategy.scripts.concept.pick.title')"
          hide-details
          data-test="script-concept-list"
        >
          <template v-for="g in groups" :key="g.key">
            <p v-if="groups.length > 1" class="cpick__group" :data-test="`script-concept-${g.key}`">
              {{ t(`app.strategy.scripts.concept.pick.${g.key}`) }}
            </p>
            <v-radio
              v-for="c in g.concepts"
              :key="c.id"
              :value="c.id"
              class="cpick__row"
              :class="{ 'cpick__row--on': picked === c.id }"
              :data-test="`script-concept-option-${c.id}`"
            >
              <template #label>
                <span class="cpick__label">
                  <span class="cpick__name"
                    >{{ c.attributes.number }}. {{ c.attributes.title }}</span
                  >
                  <ConceptStatusPill :status="c.attributes.status" />
                  <span class="cpick__meta">{{
                    [c.attributes.persona.title, c.attributes.angle].filter(Boolean).join(' · ')
                  }}</span>
                </span>
              </template>
            </v-radio>
          </template>
        </v-radio-group>
      </v-card-text>
      <v-alert
        v-if="error"
        class="mx-6 mb-3"
        type="error"
        variant="tonal"
        density="compact"
        data-test="script-concept-error"
        >{{ error }}</v-alert
      >
      <v-card-actions class="px-6 pb-4">
        <v-spacer />
        <v-btn variant="text" :disabled="busy" data-test="script-concept-cancel" @click="close">{{
          t('app.strategy.cancel')
        }}</v-btn>
        <v-btn
          v-if="none"
          color="primary"
          variant="flat"
          :to="conceptsTo"
          data-test="script-concept-to-step4"
          >{{ t('app.strategy.scripts.concept.none.action') }}</v-btn
        >
        <v-btn
          v-else
          color="primary"
          variant="flat"
          :disabled="!ready"
          :loading="busy"
          data-test="script-concept-confirm"
          @click="confirm"
          >{{ confirmLabel }}</v-btn
        >
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.cpick {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.cpick__p,
.cpick__strong,
.cpick__group {
  margin: 0;
  font-size: 14px;
  line-height: 21px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.cpick__strong {
  font-weight: 600;
  color: rgb(var(--v-theme-on-surface));
}
.cpick__group {
  padding: 8px 0 4px;
  font-size: 12px;
  line-height: normal;
}
.cpick__row {
  align-items: flex-start;
  margin-bottom: 8px;
  padding: 6px 10px 6px 4px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 8px;
}
.cpick__row--on {
  border-color: rgb(var(--v-theme-primary));
}
.cpick__row :deep(.v-label) {
  opacity: 1;
  white-space: normal;
}
.cpick__label {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 8px;
  min-width: 0;
  padding: 8px 0;
}
.cpick__name {
  font-size: 14px;
  font-weight: 500;
  line-height: 20px;
  color: rgb(var(--v-theme-on-surface));
  overflow-wrap: anywhere;
}
.cpick__meta {
  flex: 1 0 100%;
  font-size: 12px;
  line-height: 18px;
  color: rgb(var(--v-theme-on-surface-variant));
  overflow-wrap: anywhere;
}
</style>
