<script setup lang="ts">
/**
 * PL-6.3 — "Your footage" on the brief page: one slot per hook, line and B-roll shot, the overall progress, and Submit. The same
 * component runs on the web and in the app. Rendered only when the hand-off flag is on (the page itself does not exist otherwise)
 * and the brief is not declined. After a submit only the slots the agency asked again stay open.
 */
import type { CreatorBrief, FootageState } from '@catalyst/api-client'
import { computed, onMounted, toRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { VBottomSheet } from 'vuetify/components/VBottomSheet'
import { VDialog } from 'vuetify/components/VDialog'
import { ref } from 'vue'

import { useNativeLook } from '@/composables/useNativeLook'
import { groupSlots, overall, scriptedText } from '../footage/footageLogic'
import { useCreatorFootage } from '../footage/useCreatorFootage'
import CreatorFootageSlot from './CreatorFootageSlot.vue'

const props = defineProps<{ assignment: string; brief: CreatorBrief }>()
const emit = defineEmits<{ state: [state: FootageState]; unknown: [] }>()
const { t } = useI18n()
const isNative = useNativeLook()

const f = useCreatorFootage(toRef(props, 'assignment'))
const { footage, uploads, check } = f

const groups = computed(() => (footage.value === null ? [] : groupSlots(footage.value)))
const total = computed(() => (footage.value === null ? null : overall(footage.value)))
const percent = computed(() =>
  total.value === null || total.value.total === 0
    ? 0
    : Math.round((total.value.done / total.value.total) * 100),
)
const locked = computed(
  () => footage.value?.state === 'submitted' || footage.value?.state === 'approved',
)
const refilmCount = computed(
  () => footage.value?.slots.filter((s) => s.state === 'refilm_asked').length ?? 0,
)

onMounted(() => void f.load())
watch(f.loadError, (bad) => {
  if (bad) emit('unknown')
})
watch(
  () => footage.value?.state,
  (s) => {
    if (s !== undefined) emit('state', s)
  },
  { immediate: true },
)

const warnOpen = ref(false)
async function submit(): Promise<void> {
  const c = check.value
  if (c === null || !c.canSubmit) return
  if (c.needsBrollWarning) {
    warnOpen.value = true
    return
  }
  await f.submit(false)
}
async function submitAnyway(): Promise<void> {
  warnOpen.value = false
  await f.submit(true)
}
</script>

<template>
  <section class="cfsec" data-testid="creator-footage">
    <h2 class="cfsec__title">{{ t('creator.ui.footage.title') }}</h2>

    <v-alert
      v-if="f.loadError.value"
      type="error"
      variant="tonal"
      density="compact"
      data-testid="creator-footage-error"
    >
      {{ t('creator.ui.footage.loadFailed') }}
      <template #append>
        <v-btn variant="text" size="small" @click="f.load">{{ t('creator.ui.brief.retry') }}</v-btn>
      </template>
    </v-alert>
    <v-skeleton-loader
      v-else-if="footage === null"
      type="article"
      data-testid="creator-footage-loading"
    />

    <template v-else>
      <v-alert
        v-if="footage.state === 'approved'"
        type="success"
        variant="tonal"
        density="compact"
        data-testid="creator-footage-approved"
      >
        {{ t('creator.ui.footage.approvedNotice') }}
      </v-alert>
      <v-alert
        v-else-if="footage.state === 'submitted'"
        type="info"
        variant="tonal"
        density="compact"
        data-testid="creator-footage-submitted"
      >
        {{ t('creator.ui.footage.submittedNotice') }}
      </v-alert>
      <v-alert
        v-else-if="footage.state === 'refilm_asked' || refilmCount > 0"
        type="warning"
        variant="tonal"
        density="compact"
        data-testid="creator-footage-refilm"
      >
        {{ t('creator.ui.footage.refilmNotice', refilmCount) }}
      </v-alert>
      <p v-else class="cfsec__intro">{{ t('creator.ui.footage.intro') }}</p>

      <div v-if="total" class="cfsec__overall" data-testid="creator-footage-overall">
        <div class="cfsec__overall-row">
          <span class="cfsec__count" data-testid="creator-footage-count">{{
            t('creator.ui.footage.overall', { done: total.done, total: total.total })
          }}</span>
        </div>
        <v-progress-linear
          :model-value="percent"
          height="6"
          rounded
          color="primary"
          :aria-label="t('creator.ui.footage.title')"
        />
      </div>

      <p v-if="!locked" class="cfsec__keep" data-testid="creator-footage-keep-open">
        <v-icon size="16" icon="mdi-information-outline" />
        {{ t('creator.ui.footage.keepOpen') }}
      </p>

      <div
        v-for="g in groups"
        :key="g.script"
        class="cfsec__group"
        :data-testid="`creator-footage-script-${g.script}`"
      >
        <h3 class="cfsec__h">{{ t('creator.ui.brief.script', { number: g.script }) }}</h3>
        <ul class="cfsec__list">
          <CreatorFootageSlot
            v-for="s in g.slots"
            :key="s.id"
            :item="s"
            :scripted="scriptedText(s, brief)"
            :upload="uploads[s.id]"
            :locked="locked && !s.editable"
            @choose="(rec) => f.choose(s.id, rec)"
            @retry="f.retry(s.id)"
            @cancel="f.cancel(s.id)"
            @dismiss="f.dismiss(s.id)"
            @say="(text) => f.say(s.id, text)"
          />
        </ul>
      </div>

      <v-alert
        v-if="f.submitError.value"
        type="error"
        variant="tonal"
        density="compact"
        role="alert"
        data-testid="creator-footage-submit-error"
      >
        {{ t(`creator.ui.footage.errors.${f.submitError.value}`) }}
      </v-alert>

      <div v-if="!locked" class="cfsec__submit">
        <p
          v-if="check && check.requiredMissing > 0"
          class="cfsec__need"
          data-testid="creator-footage-need"
        >
          {{ t('creator.ui.footage.need', check.requiredMissing) }}
        </p>
        <v-btn
          color="primary"
          size="large"
          block
          :disabled="!check || !check.canSubmit"
          :loading="f.submitting.value"
          data-testid="creator-footage-submit"
          @click="submit"
        >
          {{ t('creator.ui.footage.submit') }}
        </v-btn>
      </div>

      <component
        :is="isNative ? VBottomSheet : VDialog"
        v-model="warnOpen"
        max-width="440"
        data-testid="creator-footage-broll-warning"
      >
        <v-card>
          <v-card-title class="text-h6 text-wrap pt-4 px-6">{{
            t('creator.ui.footage.broll.title')
          }}</v-card-title>
          <v-card-text class="px-6">
            <p class="text-body-2">
              {{ t('creator.ui.footage.broll.body', check?.brollMissing ?? 0) }}
            </p>
          </v-card-text>
          <v-card-actions class="px-6 pb-4">
            <v-spacer />
            <v-btn
              variant="text"
              data-testid="creator-footage-broll-back"
              @click="warnOpen = false"
              >{{ t('creator.ui.footage.broll.back') }}</v-btn
            >
            <v-btn
              color="primary"
              variant="flat"
              data-testid="creator-footage-broll-confirm"
              @click="submitAnyway"
              >{{ t('creator.ui.footage.broll.confirm') }}</v-btn
            >
          </v-card-actions>
        </v-card>
      </component>
    </template>
  </section>
</template>

<style scoped>
.cfsec {
  display: flex;
  flex-direction: column;
  gap: 12px;
  min-width: 0;
}
.cfsec__title {
  margin: 0;
  font-size: 18px;
  font-weight: 700;
}
.cfsec__intro,
.cfsec__keep,
.cfsec__need {
  margin: 0;
  font-size: 13px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.cfsec__keep {
  display: flex;
  align-items: center;
  gap: 6px;
}
.cfsec__need {
  margin-bottom: 8px;
}
.cfsec__overall {
  display: flex;
  flex-direction: column;
  gap: 6px;
}
.cfsec__count {
  font-size: 14px;
  font-weight: 700;
}
.cfsec__group {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.cfsec__h {
  margin: 4px 0 0;
  font-size: 15px;
  font-weight: 700;
}
.cfsec__list {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}
</style>
