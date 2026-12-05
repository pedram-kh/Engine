<script setup lang="ts">
/**
 * PL-6.3 — one upload slot (one hook, one line or one B-roll shot), in the states of frame 12h: empty, uploading, uploaded, failed,
 * re-film requested, approved. Everything shown is plain text. The slot never holds a file or a link: the page's composable does.
 */
import type { CreatorFootageSlot } from '@catalyst/api-client'
import { formatFileSize } from '@catalyst/api-client'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import type { SaidStatus } from '../footage/footageLogic'
import type { SlotUpload } from '../footage/useCreatorFootage'

const props = defineProps<{
  item: CreatorFootageSlot
  upload: SlotUpload | undefined
  locked: boolean
  /** A2: the brief is not acknowledged yet, so no clip can be added. */
  closed?: boolean
  /** A3: the state of the last save of the "What I actually said" box. */
  saidStatus?: SaidStatus
}>()
const emit = defineEmits<{
  choose: [record: boolean]
  retry: []
  cancel: []
  dismiss: []
  say: [text: string]
}>()
const { t } = useI18n()

const label = computed(() => t('creator.ui.footage.yourClip'))
const sendsNow = computed(
  () => props.upload?.phase === 'uploading' || props.upload?.phase === 'finishing',
)
const FILE_REFUSALS = ['notVideo', 'tooLarge', 'empty']
const failed = computed(() => props.upload?.phase === 'failed')
const open = computed(
  () => props.item.editable && !props.locked && !sendsNow.value && props.closed !== true,
)
// A box that cannot be written in (footage submitted, clip approved) and has nothing in it is not shown at all.
const canSay = computed(
  () =>
    props.item.kind !== 'broll' &&
    props.item.state !== 'empty' &&
    props.closed !== true &&
    ((props.item.editable && !props.locked) || (props.item.said_text ?? '').trim() !== ''),
)
const resumable = computed(
  () =>
    props.item.open_upload !== null &&
    props.upload === undefined &&
    props.item.state !== 'uploaded',
)

const stateKey = computed(() => {
  if (props.upload?.phase === 'uploading') return 'uploading'
  if (props.upload?.phase === 'finishing') return 'finishing'
  // A file the page itself refused (not a video, too big, empty) was never an upload: the slot stays as it was.
  if (failed.value && !FILE_REFUSALS.includes(String(props.upload?.error))) return 'failed'
  return props.item.state
})

const said = ref(props.item.said_text ?? '')
watch(
  () => props.item.said_text,
  (v) => {
    said.value = v ?? ''
  },
)
const SAID_MAX = 2000

// A3: nothing is lost. The words are saved when she leaves the box, a moment after she stops typing, and when she leaves the page.
const SAVE_AFTER_MS = 800
let timer: ReturnType<typeof setTimeout> | null = null
function flush(): void {
  if (timer !== null) clearTimeout(timer)
  timer = null
  if (said.value !== (props.item.said_text ?? '')) emit('say', said.value)
}
watch(said, () => {
  if (said.value === (props.item.said_text ?? '')) return
  if (timer !== null) clearTimeout(timer)
  timer = setTimeout(flush, SAVE_AFTER_MS)
})
onMounted(() => window.addEventListener('pagehide', flush))
onBeforeUnmount(() => {
  window.removeEventListener('pagehide', flush)
  flush()
})
</script>

<template>
  <div
    class="cfs"
    :class="`cfs--${stateKey}`"
    :data-testid="`footage-slot-${item.id}`"
    :data-state="stateKey"
  >
    <div class="cfs__top">
      <div class="cfs__what">
        <span class="cfs__label" data-testid="footage-slot-label">{{ label }}</span>
        <span v-if="!item.required" class="cfs__opt">{{ t('creator.ui.footage.optional') }}</span>
      </div>
      <span class="cfs__state" data-testid="footage-slot-state">{{
        t(`creator.ui.footage.state.${stateKey}`, { percent: upload?.percent ?? 0 })
      }}</span>
    </div>

    <p v-if="closed" class="cfs__closed" data-testid="footage-slot-closed">
      {{ t('creator.ui.footage.closed') }}
    </p>

    <p
      v-if="item.refilm_note && item.state === 'refilm_asked'"
      class="cfs__note"
      data-testid="footage-slot-refilm-note"
    >
      <strong>{{ t('creator.ui.footage.agencyNote') }}</strong>
      {{ item.refilm_note }}
    </p>
    <p
      v-if="item.changed && item.state !== 'empty'"
      class="cfs__changed"
      data-testid="footage-slot-changed"
    >
      {{ open ? t('creator.ui.footage.changed') : t('creator.ui.footage.changedLocked') }}
    </p>

    <div v-if="sendsNow && upload" class="cfs__progress">
      <v-progress-linear
        :model-value="upload.percent"
        :indeterminate="upload.phase === 'finishing'"
        height="6"
        rounded
        color="primary"
        :aria-label="label"
        data-testid="footage-slot-progress"
      />
      <span class="cfs__bytes">{{
        t('creator.ui.footage.sent', {
          done: formatFileSize(upload.bytes),
          total: formatFileSize(upload.total),
        })
      }}</span>
    </div>

    <p
      v-if="failed && upload?.error"
      class="cfs__err"
      role="alert"
      data-testid="footage-slot-error"
    >
      {{ t(`creator.ui.footage.errors.${upload.error}`) }}
    </p>
    <p v-else-if="resumable" class="cfs__resume" data-testid="footage-slot-resume">
      {{ t('creator.ui.footage.resume') }}
    </p>
    <p
      v-if="item.clip && item.state !== 'empty' && !sendsNow"
      class="cfs__file"
      data-testid="footage-slot-file"
    >
      {{ item.clip.name ?? '' }}
      <template v-if="item.clip.bytes !== null"> · {{ formatFileSize(item.clip.bytes) }}</template>
    </p>

    <div class="cfs__actions">
      <template v-if="sendsNow">
        <v-btn
          size="small"
          variant="text"
          data-testid="footage-slot-cancel"
          @click="emit('cancel')"
        >
          {{ t('creator.ui.footage.cancel') }}
        </v-btn>
      </template>
      <template v-else-if="failed && upload?.source">
        <v-btn
          size="small"
          color="primary"
          variant="flat"
          data-testid="footage-slot-retry"
          @click="emit('retry')"
        >
          {{ t('creator.ui.footage.retry') }}
        </v-btn>
        <v-btn
          size="small"
          variant="text"
          data-testid="footage-slot-another"
          @click="emit('choose', false)"
        >
          {{ t('creator.ui.footage.another') }}
        </v-btn>
      </template>
      <template v-else-if="open && item.state !== 'approved'">
        <v-btn
          size="small"
          :color="item.state === 'empty' || item.state === 'refilm_asked' ? 'primary' : undefined"
          :variant="item.state === 'empty' || item.state === 'refilm_asked' ? 'flat' : 'outlined'"
          prepend-icon="mdi-upload"
          data-testid="footage-slot-choose"
          @click="emit('choose', false)"
        >
          {{
            item.state === 'uploaded'
              ? t('creator.ui.footage.replace')
              : item.state === 'refilm_asked'
                ? t('creator.ui.footage.newTake')
                : resumable
                  ? t('creator.ui.footage.pickSame')
                  : t('creator.ui.footage.upload')
          }}
        </v-btn>
        <v-btn
          size="small"
          variant="text"
          prepend-icon="mdi-video-outline"
          data-testid="footage-slot-record"
          @click="emit('choose', true)"
        >
          {{ t('creator.ui.footage.record') }}
        </v-btn>
      </template>
    </div>

    <div v-if="canSay" class="cfs__said">
      <v-textarea
        v-model="said"
        :label="t('creator.ui.footage.said')"
        :hint="t('creator.ui.footage.saidHint')"
        variant="outlined"
        density="comfortable"
        rows="2"
        auto-grow
        :readonly="!item.editable || locked"
        :counter="said.length > SAID_MAX * 0.8 ? SAID_MAX : undefined"
        :maxlength="SAID_MAX"
        data-testid="footage-slot-said"
        @blur="flush"
      />
      <span
        class="cfs__said-status"
        :class="saidStatus ? `cfs__said-status--${saidStatus}` : ''"
        role="status"
        aria-live="polite"
        data-testid="footage-slot-said-status"
        :data-status="saidStatus ?? 'idle'"
        >{{ saidStatus ? t(`creator.ui.footage.saidStatus.${saidStatus}`) : '' }}</span
      >
    </div>
  </div>
</template>

<style scoped>
.cfs {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 12px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 12px;
  background: rgb(var(--v-theme-surface));
  min-width: 0;
}
.cfs--approved {
  border-color: rgb(var(--v-theme-success));
}
/* Frame 12h: an empty slot has a dashed accent border; a failed upload and a re-film ask are red. */
.cfs--empty {
  border: 1px dashed rgb(var(--v-theme-primary));
}
.cfs--refilm_asked,
.cfs--failed {
  border-color: rgb(var(--v-theme-error));
}
.cfs--refilm_asked .cfs__state,
.cfs--failed .cfs__state {
  color: rgb(var(--v-theme-error));
}
.cfs--uploaded .cfs__state {
  color: rgb(var(--v-theme-success));
}
.cfs__top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}
.cfs__what {
  display: flex;
  align-items: baseline;
  gap: 8px;
  min-width: 0;
}
.cfs__label {
  font-size: 14px;
  font-weight: 700;
}
.cfs__opt,
.cfs__state,
.cfs__bytes,
.cfs__file {
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.cfs__state {
  flex: none;
  font-weight: 600;
}
.cfs--approved .cfs__state {
  color: rgb(var(--v-theme-success));
}
.cfs__closed,
.cfs__note,
.cfs__changed,
.cfs__err,
.cfs__resume,
.cfs__file {
  margin: 0;
  font-size: 13px;
  line-height: 1.45;
  overflow-wrap: anywhere;
  white-space: pre-wrap;
}
.cfs__closed {
  color: rgb(var(--v-theme-on-surface-variant));
}
.cfs__said-status {
  display: block;
  min-height: 18px;
  margin-top: -4px;
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.cfs__said-status--saved {
  color: rgb(var(--v-theme-success));
}
.cfs__said-status--error {
  color: rgb(var(--v-theme-error));
}
.cfs__note {
  padding: 8px 10px;
  border-radius: 8px;
  background: color-mix(in srgb, rgb(var(--v-theme-warning)) 14%, transparent);
}
.cfs__err {
  color: rgb(var(--v-theme-error));
}
.cfs__progress {
  display: flex;
  flex-direction: column;
  gap: 4px;
}
.cfs__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
