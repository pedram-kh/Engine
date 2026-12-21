<script setup lang="ts">
/**
 * PL-6.3 — the scripts of the brief with the footage inside them. Each script is one collapsible group (the first is open); inside
 * it every hook, line and B-roll shot carries ITS OWN upload slot, so there is no second list repeating the texts. The overall
 * progress, the "keep open" line and Submit stay at the bottom of the page. The same component runs on the web and in the app.
 * Rendered only when the hand-off flag is on (the page itself does not exist otherwise) and the brief is not declined. Until the
 * creator has acknowledged the brief every slot is closed; after a submit only the slots the agency asked again stay open.
 */
import type { CreatorBrief, CreatorFootageSlot as Slot, FootageState } from '@catalyst/api-client'
import { computed, onMounted, ref, toRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { VBottomSheet } from 'vuetify/components/VBottomSheet'
import { VDialog } from 'vuetify/components/VDialog'

import { useNativeLook } from '@/composables/useNativeLook'
import { isNativePlatform } from '@/core/platform/isNativePlatform'
import {
  clipsToSend,
  overall,
  scriptProgress,
  slotOf,
  unplacedSlots,
  type FootageMedia,
  type SaidStatus,
} from '../footage/footageLogic'
import { useCreatorExtras } from '../footage/useCreatorExtras'
import { upKey, useCreatorFootage, type SlotUpload } from '../footage/useCreatorFootage'
import CreatorBriefScript from './CreatorBriefScript.vue'
import CreatorFootageExtras from './CreatorFootageExtras.vue'
import CreatorFootageSlot from './CreatorFootageSlot.vue'

const props = defineProps<{ assignment: string; brief: CreatorBrief; acknowledged: boolean }>()
const emit = defineEmits<{ state: [state: FootageState]; unknown: [] }>()
const { t } = useI18n()
const isNative = useNativeLook()
// A4: the wording follows the platform (the app), not the look (the creator web wears the app's look too).
const inApp = isNativePlatform()

const f = useCreatorFootage(toRef(props, 'assignment'))
const { footage, uploads, check } = f
// PL-6X.1: the extra files of each script share the page's footage state and reload it after every change.
const ex = useCreatorExtras(toRef(props, 'assignment'), footage, f.load)

const working = computed(
  () => f.busy.value || f.submitting.value || ex.busy.value || ex.saving.value,
)
defineExpose({
  /** Something is being sent: the page must not offer a refresh that could look as if it stops it (staging walk B10). */
  working,
  refresh: async (): Promise<void> => {
    if (!working.value) await f.refresh()
  },
})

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
const orphans = computed(() =>
  footage.value === null ? [] : unplacedSlots(footage.value, props.brief),
)

onMounted(() => void f.load())
// A3: the page loaded the footage while the brief was still unread, so the server said "not open yet" for the extra files. The moment she
// confirms she has read it, ask again: "Add files" must be there without a first clip upload (which used to be what reloaded the page).
watch(
  () => props.acknowledged,
  (now, was) => {
    if (now && !was) void f.load()
  },
)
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

function progressOf(script: number): { done: number; total: number } | null {
  return footage.value === null ? null : scriptProgress(footage.value, script)
}

interface SlotView {
  props: {
    item: Slot
    uploads: { video?: SlotUpload; voice?: SlotUpload }
    locked: boolean
    closed: boolean
    saidStatus: SaidStatus | undefined
  }
  on: {
    choose: (record: boolean, media: FootageMedia) => void
    retry: (media: FootageMedia) => void
    cancel: (media: FootageMedia) => void
    dismiss: (media: FootageMedia) => void
    say: (text: string) => void
  }
}

/** The props and listeners of one slot's card. */
function view(slot: Slot): SlotView {
  return {
    props: {
      item: slot,
      uploads: {
        video: uploads.value[upKey(slot.id, 'video')],
        voice: uploads.value[upKey(slot.id, 'audio')],
      },
      locked: locked.value && !slot.editable,
      closed: !props.acknowledged,
      saidStatus: f.saidStatus.value[slot.id],
    },
    on: {
      choose: (record: boolean, media: FootageMedia) => void f.choose(slot.id, record, media),
      retry: (media: FootageMedia) => void f.retry(slot.id, media),
      cancel: (media: FootageMedia) => f.cancel(slot.id, media),
      dismiss: (media: FootageMedia) => f.dismiss(slot.id, media),
      say: (text: string) => void f.say(slot.id, text),
    },
  }
}
function viewOf(script: number, kind: Slot['kind'], key: string): SlotView | null {
  const slot = slotOf(footage.value, script, kind, key)
  return slot === null ? null : view(slot)
}

// Staging walk C7: Submit always asks first (how many clips, that they cannot be replaced afterwards, and which B-roll is missing, in one box);
// what was sent is then said on a screen of its own, not only in a line at the top of the page.
const confirmOpen = ref(false)
const doneOpen = ref(false)
const again = ref(false)
const sending = ref(0)
const brollMissing = ref(0)
function submit(): void {
  const c = check.value
  if (c === null || !c.canSubmit || footage.value === null) return
  again.value = footage.value.state === 'refilm_asked'
  sending.value = clipsToSend(footage.value)
  brollMissing.value = c.needsBrollWarning ? c.brollMissing : 0
  confirmOpen.value = true
}
async function confirmSubmit(): Promise<void> {
  confirmOpen.value = false
  if (await f.submit(brollMissing.value > 0)) doneOpen.value = true
}
</script>

<template>
  <section class="cfsec" :aria-label="t('creator.ui.footage.title')" data-testid="creator-footage">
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
        type="error"
        variant="tonal"
        density="compact"
        data-testid="creator-footage-refilm"
      >
        {{ t('creator.ui.footage.refilmNotice', refilmCount) }}
      </v-alert>
      <p v-else-if="acknowledged" class="cfsec__intro">{{ t('creator.ui.footage.intro') }}</p>
      <p v-else class="cfsec__intro" data-testid="creator-footage-closed">
        {{ t('creator.ui.footage.closed') }}
      </p>
    </template>

    <CreatorBriefScript
      v-for="(s, i) in brief.scripts"
      :key="s.number"
      :script="s"
      :show-updated="brief.updated"
      :default-open="i === 0"
      :progress="progressOf(s.number)"
      :broll-in-slot="footage !== null"
    >
      <template #hook="{ hook }">
        <CreatorFootageSlot
          v-if="viewOf(s.number, 'hook', hook.id)"
          v-bind="viewOf(s.number, 'hook', hook.id)!.props"
          v-on="viewOf(s.number, 'hook', hook.id)!.on"
        />
      </template>
      <template #line="{ line }">
        <CreatorFootageSlot
          v-if="viewOf(s.number, 'line', line.id)"
          v-bind="viewOf(s.number, 'line', line.id)!.props"
          v-on="viewOf(s.number, 'line', line.id)!.on"
        />
      </template>
      <template #broll="{ broll }">
        <CreatorFootageSlot
          v-if="viewOf(s.number, 'broll', broll.code)"
          v-bind="viewOf(s.number, 'broll', broll.code)!.props"
          :shot-type="broll.shot_type"
          :description="broll.description"
          v-on="viewOf(s.number, 'broll', broll.code)!.on"
        />
      </template>
      <template #extras>
        <CreatorFootageExtras
          v-if="ex.scriptId(s.number) !== null"
          :script-number="s.number"
          :ex="ex"
          :acknowledged="acknowledged"
        />
      </template>
    </CreatorBriefScript>

    <div v-if="orphans.length > 0" class="cfsec__orphans" data-testid="creator-footage-orphans">
      <CreatorFootageSlot
        v-for="o in orphans"
        :key="o.id"
        v-bind="view(o).props"
        v-on="view(o).on"
      />
    </div>

    <template v-if="footage !== null">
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

      <p v-if="!locked && acknowledged" class="cfsec__keep" data-testid="creator-footage-keep-open">
        <v-icon size="16" icon="mdi-information-outline" />
        {{ inApp ? t('creator.ui.footage.keepOpenApp') : t('creator.ui.footage.keepOpen') }}
      </p>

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
          :disabled="!acknowledged || !check || !check.canSubmit"
          :loading="f.submitting.value"
          data-testid="creator-footage-submit"
          @click="submit"
        >
          {{
            t(`creator.ui.footage.${footage.state === 'refilm_asked' ? 'submitAgain' : 'submit'}`)
          }}
        </v-btn>
      </div>
    </template>

    <component
      :is="isNative ? VBottomSheet : VDialog"
      v-model="confirmOpen"
      max-width="440"
      data-testid="creator-footage-confirm"
    >
      <v-card>
        <v-card-title
          class="text-h6 text-wrap pt-4 px-6"
          data-testid="creator-footage-confirm-title"
          >{{
            t(
              again ? 'creator.ui.footage.confirm.titleAgain' : 'creator.ui.footage.confirm.title',
              sending,
            )
          }}</v-card-title
        >
        <v-card-text class="px-6">
          <p class="text-body-2">
            {{
              sending === 1
                ? t('creator.ui.footage.confirm.bodyOne')
                : t('creator.ui.footage.confirm.body')
            }}
          </p>
          <p
            v-if="brollMissing > 0"
            class="text-body-2 mt-3"
            data-testid="creator-footage-broll-warning"
          >
            {{ t('creator.ui.footage.broll.body', brollMissing) }}
          </p>
        </v-card-text>
        <v-card-actions class="px-6 pb-4">
          <v-spacer />
          <v-btn
            variant="text"
            data-testid="creator-footage-confirm-back"
            @click="confirmOpen = false"
            >{{ t('creator.ui.footage.broll.back') }}</v-btn
          >
          <v-btn
            color="primary"
            variant="flat"
            data-testid="creator-footage-confirm-submit"
            @click="confirmSubmit"
            >{{
              brollMissing > 0
                ? t('creator.ui.footage.broll.confirm')
                : t(again ? 'creator.ui.footage.submitAgain' : 'creator.ui.footage.submit')
            }}</v-btn
          >
        </v-card-actions>
      </v-card>
    </component>

    <v-dialog v-model="doneOpen" fullscreen data-testid="creator-footage-done">
      <v-card class="cfsec__done">
        <v-icon icon="mdi-check-circle" size="72" color="success" aria-hidden="true" />
        <h2 class="cfsec__done-title" data-testid="creator-footage-done-title">
          {{ t(again ? 'creator.ui.footage.done.titleAgain' : 'creator.ui.footage.done.title') }}
        </h2>
        <p class="cfsec__done-text" role="status" data-testid="creator-footage-done-count">
          {{ t('creator.ui.footage.done.count', sending) }}
        </p>
        <p class="cfsec__done-text">{{ t('creator.ui.footage.done.next') }}</p>
        <v-btn
          color="primary"
          size="large"
          class="cfsec__done-btn"
          data-testid="creator-footage-done-close"
          @click="doneOpen = false"
          >{{ t('creator.ui.footage.done.close') }}</v-btn
        >
      </v-card>
    </v-dialog>
  </section>
</template>

<style scoped>
.cfsec {
  display: flex;
  flex-direction: column;
  gap: 12px;
  min-width: 0;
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
.cfsec__done.v-card {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 14px;
  padding: calc(24px + env(safe-area-inset-top)) 24px calc(24px + env(safe-area-inset-bottom));
  text-align: center;
}
.cfsec__done-title {
  margin: 0;
  font-size: 24px;
  font-weight: 700;
  line-height: 30px;
}
.cfsec__done-text {
  max-width: 380px;
  margin: 0;
  font-size: 15px;
  line-height: 22px;
}
.cfsec__done-btn {
  width: 100%;
  max-width: 380px;
  margin-top: 12px;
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
.cfsec__orphans {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
</style>
