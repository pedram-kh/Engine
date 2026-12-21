<script setup lang="ts">
/**
 * PL-6.3 — one upload slot (one hook, one line or one B-roll shot), in the states of frame 12h: empty, uploading, uploaded, failed,
 * re-film requested, approved. Everything shown is plain text. The slot never holds a file or a link: the page's composable does.
 */
import type { CreatorFootageFile, CreatorFootageSlot, FootageLane } from '@catalyst/api-client'
import { formatFileSize } from '@catalyst/api-client'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import type { FootageMedia, SaidStatus } from '../footage/footageLogic'
import type { SlotUpload } from '../footage/useCreatorFootage'

const props = defineProps<{
  item: CreatorFootageSlot
  /** A1: the upload in flight (or failed) of each file of the block. */
  uploads: Partial<Record<FootageLane, SlotUpload>>
  locked: boolean
  /** A2: the brief is not acknowledged yet, so no clip can be added. */
  closed?: boolean
  /** A3: the state of the last save of the "What I actually said" box. */
  saidStatus?: SaidStatus
  /** PL-6X.1: a B-roll shot's own words (its shot type and what to film), drawn inside its card under "B-roll <code> · optional". */
  shotType?: string | null
  description?: string | null
}>()
const emit = defineEmits<{
  choose: [record: boolean, media: FootageMedia]
  retry: [media: FootageMedia]
  cancel: [media: FootageMedia]
  dismiss: [media: FootageMedia]
  say: [text: string]
}>()
const { t, te } = useI18n()

// PL-6X.1: the labels say what the card is for. A line's own card is "Your take of this line"; a B-roll shot is "B-roll <code> · optional".
const label = computed(() =>
  props.item.kind === 'line'
    ? t('creator.ui.footage.yourTakeLine')
    : props.item.kind === 'broll'
      ? t('creator.ui.footage.brollOptional', { code: props.item.code ?? '' })
      : t('creator.ui.footage.yourClip'),
)
const shotLabel = computed(() => {
  const key = `app.strategy.scripts.shot.${props.shotType ?? ''}`
  return props.shotType && te(key) ? t(key) : null
})
const FILE_REFUSALS = ['notVideo', 'notAudio', 'tooLarge', 'empty']

interface LaneView {
  lane: FootageLane
  media: FootageMedia
  file: CreatorFootageFile | null
  upload: SlotUpload | undefined
  sendsNow: boolean
  failed: boolean
  open: boolean
  resumable: boolean
  stateKey: string
}

/** A1: a hook or a line has a Video and a Voice part, side by side; a B-roll shot has a Video part only. */
const lanes = computed<LaneView[]>(() =>
  (props.item.kind === 'broll' ? (['video'] as const) : (['video', 'voice'] as const)).map(
    (lane): LaneView => {
      const file = props.item[lane]
      const upload = props.uploads[lane]
      const sendsNow = upload?.phase === 'uploading' || upload?.phase === 'finishing'
      const failed = upload?.phase === 'failed'
      const state = file?.state ?? 'empty'
      // A file the page itself refused (not a video, too big, empty) was never an upload: the part stays as it was.
      const stateKey = sendsNow
        ? upload.phase
        : failed && !FILE_REFUSALS.includes(String(upload?.error))
          ? 'failed'
          : state
      return {
        lane,
        media: lane === 'voice' ? 'audio' : 'video',
        file,
        upload,
        sendsNow,
        failed,
        // A part with no file yet follows the block (a voice file may be added wherever the block is open).
        open:
          (file?.editable ?? props.item.editable) &&
          !props.locked &&
          !sendsNow &&
          props.closed !== true,
        resumable:
          (file?.open_upload ?? null) !== null && upload === undefined && state !== 'uploaded',
        stateKey,
      }
    },
  ),
)
const anySends = computed(() => lanes.value.some((l) => l.sendsNow))
// A box that cannot be written in (footage submitted, files approved) and has nothing in it is not shown at all.
const canSay = computed(
  () =>
    props.item.kind !== 'broll' &&
    props.item.state !== 'empty' &&
    props.closed !== true &&
    ((props.item.editable && !props.locked) || (props.item.said_text ?? '').trim() !== ''),
)
const stateKey = computed(() =>
  anySends.value
    ? 'uploading'
    : lanes.value.some((l) => l.stateKey === 'failed')
      ? 'failed'
      : props.item.state,
)
const fail = (l: LaneView): boolean => l.failed && !!l.upload?.error

const said = ref(props.item.said_text ?? '')
watch(
  () => props.item.said_text,
  (v, was) => {
    // Words typed and not saved yet stay: a page that refreshes itself (staging walk B10) must not take them away.
    if (said.value !== (was ?? '')) return
    said.value = v ?? ''
  },
)
const SAID_MAX = 2000
// "I said it differently" is a link; it opens the box, and the box stays open once it has words in it.
const saidOpen = ref(said.value.trim() !== '')
watch(said, (v) => {
  if (v.trim() !== '') saidOpen.value = true
})
async function openSaid(): Promise<void> {
  saidOpen.value = true
  await nextTick()
  const box = document.querySelector<HTMLTextAreaElement>(
    `[data-testid="footage-slot-${props.item.id}"] [data-testid="footage-slot-said"] textarea`,
  )
  box?.focus()
}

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
      </div>
      <span class="cfs__state" data-testid="footage-slot-state">{{
        t(`creator.ui.footage.state.${stateKey}`, { percent: 0 })
      }}</span>
    </div>

    <p
      v-if="item.kind === 'broll' && (shotLabel || description)"
      class="cfs__shot"
      data-testid="footage-slot-broll"
    >
      <strong v-if="shotLabel" data-testid="footage-slot-shot">{{ shotLabel }}</strong>
      <span v-if="description" data-testid="footage-slot-description">{{ description }}</span>
    </p>

    <p v-if="closed" class="cfs__closed" data-testid="footage-slot-closed">
      {{ t('creator.ui.footage.closed') }}
    </p>

    <p
      v-if="item.changed && item.state !== 'empty'"
      class="cfs__changed"
      data-testid="footage-slot-changed"
    >
      {{
        lanes.some((l) => l.open)
          ? t('creator.ui.footage.changed')
          : t('creator.ui.footage.changedLocked')
      }}
    </p>

    <div class="cfs__lanes">
      <div
        v-for="l in lanes"
        :key="l.lane"
        class="cfs__lane"
        :class="`cfs__lane--${l.stateKey}`"
        :data-testid="`footage-lane-${l.lane}`"
        :data-state="l.stateKey"
      >
        <div class="cfs__lane-top">
          <span class="cfs__lane-title" :data-testid="`footage-lane-title-${l.lane}`">{{
            t(l.lane === 'voice' ? 'creator.ui.footage.laneVoice' : 'creator.ui.footage.laneVideo')
          }}</span>
          <span class="cfs__state" :data-testid="`footage-lane-state-${l.lane}`">{{
            t(`creator.ui.footage.state.${l.stateKey}`, { percent: l.upload?.percent ?? 0 })
          }}</span>
        </div>

        <p
          v-if="l.file?.refilm_note && l.file.state === 'refilm_asked'"
          class="cfs__note"
          :data-testid="`footage-lane-refilm-note-${l.lane}`"
        >
          <strong>{{ t('creator.ui.footage.agencyNote') }}</strong>
          {{ l.file.refilm_note }}
        </p>

        <div v-if="l.sendsNow && l.upload" class="cfs__progress">
          <v-progress-linear
            :model-value="l.upload.percent"
            :indeterminate="l.upload.phase === 'finishing'"
            height="6"
            rounded
            color="primary"
            :aria-label="label"
            :data-testid="`footage-lane-progress-${l.lane}`"
          />
          <span class="cfs__bytes">{{
            t('creator.ui.footage.sent', {
              done: formatFileSize(l.upload.bytes),
              total: formatFileSize(l.upload.total),
            })
          }}</span>
        </div>

        <p
          v-if="fail(l)"
          class="cfs__err"
          role="alert"
          :data-testid="`footage-lane-error-${l.lane}`"
        >
          {{ t(`creator.ui.footage.errors.${l.upload?.error}`) }}
        </p>
        <p
          v-else-if="l.resumable"
          class="cfs__resume"
          :data-testid="`footage-lane-resume-${l.lane}`"
        >
          {{ t('creator.ui.footage.resume') }}
        </p>
        <p
          v-if="l.file?.clip && l.file.state !== 'empty' && !l.sendsNow"
          class="cfs__file"
          :data-testid="`footage-lane-file-${l.lane}`"
        >
          {{ l.file.clip.name ?? '' }}
          <template v-if="l.file.clip.bytes !== null">
            · {{ formatFileSize(l.file.clip.bytes) }}</template
          >
        </p>

        <div class="cfs__actions">
          <template v-if="l.sendsNow">
            <v-btn
              size="small"
              variant="text"
              :data-testid="`footage-lane-cancel-${l.lane}`"
              @click="emit('cancel', l.media)"
            >
              {{ t('creator.ui.footage.cancel') }}
            </v-btn>
          </template>
          <template v-else-if="l.failed && l.upload?.source">
            <v-btn
              size="small"
              color="primary"
              variant="flat"
              :data-testid="`footage-lane-retry-${l.lane}`"
              @click="emit('retry', l.media)"
            >
              {{ t('creator.ui.footage.retry') }}
            </v-btn>
            <v-btn
              size="small"
              variant="text"
              :data-testid="`footage-lane-another-${l.lane}`"
              @click="emit('choose', false, l.media)"
            >
              {{ t('creator.ui.footage.another') }}
            </v-btn>
          </template>
          <template v-else-if="l.open && l.file?.state !== 'approved'">
            <v-btn
              size="small"
              :color="
                !l.file || l.file.state === 'empty' || l.file.state === 'refilm_asked'
                  ? 'primary'
                  : undefined
              "
              :variant="
                !l.file || l.file.state === 'empty' || l.file.state === 'refilm_asked'
                  ? 'flat'
                  : 'outlined'
              "
              :prepend-icon="l.lane === 'voice' ? 'mdi-microphone-outline' : 'mdi-upload'"
              :data-testid="`footage-lane-choose-${l.lane}`"
              @click="emit('choose', false, l.media)"
            >
              {{
                l.file?.state === 'uploaded'
                  ? t('creator.ui.footage.replace')
                  : l.file?.state === 'refilm_asked'
                    ? t('creator.ui.footage.newTake')
                    : l.resumable
                      ? t('creator.ui.footage.pickSame')
                      : l.lane === 'voice'
                        ? t('creator.ui.footage.uploadVoice')
                        : t('creator.ui.footage.upload')
              }}
            </v-btn>
            <v-btn
              v-if="l.lane === 'video'"
              size="small"
              variant="text"
              prepend-icon="mdi-video-outline"
              data-testid="footage-lane-record-video"
              @click="emit('choose', true, 'video')"
            >
              {{ t('creator.ui.footage.record') }}
            </v-btn>
          </template>
        </div>
      </div>
    </div>

    <button
      v-if="canSay && !saidOpen"
      type="button"
      class="cfs__said-link"
      data-testid="footage-slot-said-open"
      @click="openSaid"
    >
      {{ t('creator.ui.footage.saidLink') }}
    </button>
    <div v-else-if="canSay" class="cfs__said">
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
.cfs__lanes {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
  gap: 8px;
}
@media (max-width: 599px) {
  .cfs__lanes {
    grid-template-columns: 1fr;
  }
}
.cfs__lane {
  display: flex;
  flex-direction: column;
  gap: 6px;
  padding: 10px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 10px;
  min-width: 0;
}
.cfs__lane--empty {
  border-style: dashed;
}
.cfs__lane--approved {
  border-color: rgb(var(--v-theme-success));
}
.cfs__lane--refilm_asked,
.cfs__lane--failed {
  border-color: rgb(var(--v-theme-error));
}
.cfs__lane-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}
.cfs__lane-title {
  font-size: 13px;
  font-weight: 700;
}
.cfs__shot {
  display: flex;
  flex-direction: column;
  gap: 2px;
  margin: 0;
  font-size: 13px;
  line-height: 1.45;
  overflow-wrap: anywhere;
}
.cfs__said-link {
  align-self: flex-start;
  padding: 0;
  border: 0;
  background: none;
  font: inherit;
  font-size: 13px;
  color: rgb(var(--v-theme-primary));
  text-decoration: underline;
  cursor: pointer;
}
.cfs__said-link:focus-visible {
  outline: 2px solid rgb(var(--v-theme-primary));
  outline-offset: 2px;
}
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
