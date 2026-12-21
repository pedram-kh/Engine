<script setup lang="ts">
/**
 * PL-6.3 — the agency reviews a creator's footage (frame 13): the script as it was sent on one side, the clips slot by slot on the
 * other, with the creator's "what I actually said" beside the scripted words. Admin, manager and staff.
 *
 * A clip plays from its ORIGINAL file through a short-lived link the server hands out on request (never shown, never stored, never
 * logged: it lives only in this dialog's memory while the player holds it). A browser that cannot decode the file says so and offers
 * the download. Approve is one tap; "Ask to re-film" needs a note. Everything shown is plain text.
 *
 * Not built, by ruling: browse files, take history, back-translation, accept-amendment, send or preview as client.
 */
import type { AgencyFootage, FootageFile, WaveCreatorSlot } from '@catalyst/api-client'
import { formatDateTime } from '@catalyst/api-client'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { creatorLabel } from '@/core/creators/creatorLabel'
import FootageEarlierClip from './FootageEarlierClip.vue'
import FootageExtrasReview from './FootageExtrasReview.vue'
import { strategyApi, type WaveScope } from '../api/strategy.api'
import {
  filesOf,
  isAudioClip,
  matchesFilter,
  REFILM_NOTE_MAX,
  reviewRefusal,
  slotSpec,
  type SlotFilter,
} from '../footageLogic'

const props = defineProps<{
  modelValue: boolean
  scope: WaveScope
  row?: WaveCreatorSlot | null
  /** Opened from somewhere that holds no slot row (the board card drawer): the slot's id and the creator's name. */
  target?: { id: string; name: string } | null
}>()
const emit = defineEmits<{ 'update:modelValue': [value: boolean]; changed: [] }>()
const { t, locale } = useI18n()

const footage = ref<AgencyFootage | null>(null)
const loading = ref(false)
const loadFailed = ref(false)
const filter = ref<SlotFilter>('all')
const actionError = ref<Record<string, string>>({})
const busy = ref<string | null>(null)

interface Playing {
  url: string | null
  loading: boolean
  cannotPlay: boolean
}
const playing = ref<Record<string, Playing>>({})
/** The length of a voice take, known only once the browser has read the file's start (the server stores no length). */
const voiceLength = ref<Record<string, string>>({})

const slotId = computed<string | null>(() => props.target?.id ?? props.row?.id ?? null)
const name = computed(() => {
  if (props.target) return props.target.name
  return props.row == null ? '' : creatorLabel(props.row.creator, t, props.row.slot_code)
})
const slots = computed(() => footage.value?.slots ?? [])
const shown = computed(() => slots.value.filter((s) => matchesFilter(s, filter.value)))
// A1: "n of m approved" counts BLOCKS and comes from the server's one counting function; the line under the title counts the files.
const clipCount = computed(() => footage.value?.progress.files ?? 0)
const blockCount = computed(() => ({
  approved: footage.value?.progress.approved ?? 0,
  total: footage.value?.progress.total ?? 0,
}))
const counts = computed(() => ({
  all: slots.value.length,
  unreviewed: slots.value.filter((s) => matchesFilter(s, 'unreviewed')).length,
  refilm: slots.value.filter((s) => matchesFilter(s, 'refilm')).length,
  amended: slots.value.filter((s) => matchesFilter(s, 'amended')).length,
}))
// PL-6X.1: the creator's extra files, one group per script that has any. A zero-or-one list (no `v-if`), so a review with none gains no node.
const extraGroups = computed(() => {
  const groups = (footage.value?.extras?.scripts ?? []).filter((g) =>
    g.extras.some((e) => e.status === 'ready'),
  )
  return groups.length === 0
    ? []
    : [
        groups.map((g) => ({
          ...g,
          extras: g.extras.filter((e) => e.status === 'ready'),
        })),
      ]
})
const FILTERS: SlotFilter[] = ['all', 'amended', 'refilm', 'unreviewed']

async function load(): Promise<void> {
  if (slotId.value === null) return
  loading.value = true
  loadFailed.value = false
  try {
    footage.value = await strategyApi.footage(props.scope, slotId.value)
  } catch {
    loadFailed.value = true
  } finally {
    loading.value = false
  }
}

watch(
  () => [props.modelValue, slotId.value] as const,
  ([open]) => {
    if (open) {
      footage.value = null
      playing.value = {}
      voiceLength.value = {}
      actionError.value = {}
      filter.value = 'all'
      void load()
    } else {
      // Let go of every link the moment the dialog closes.
      playing.value = {}
    }
  },
  { immediate: true },
)

// A clip that leaves the list (another filter) stops, and does not start again by itself when it comes back.
watch(shown, (list) => {
  const keep = new Set(list.map((x) => x.id))
  const next = Object.fromEntries(Object.entries(playing.value).filter(([id]) => keep.has(id)))
  if (Object.keys(next).length !== Object.keys(playing.value).length) playing.value = next
})

function voiceLoaded(slot: FootageFile, e: Event): void {
  const a = e.target as HTMLAudioElement | null
  if (a === null || !Number.isFinite(a.duration)) return
  const total = Math.round(a.duration)
  voiceLength.value = {
    ...voiceLength.value,
    [slot.id]: `${Math.floor(total / 60)}:${String(total % 60).padStart(2, '0')}`,
  }
}

function setPlaying(slot: string, patch: Partial<Playing>): void {
  playing.value = {
    ...playing.value,
    [slot]: { url: null, loading: false, cannotPlay: false, ...playing.value[slot], ...patch },
  }
}

async function play(slot: FootageFile): Promise<void> {
  if (slotId.value === null || slot.clip === null) return
  setPlaying(slot.id, { loading: true, cannotPlay: false })
  try {
    const link = await strategyApi.footagePlayLink(props.scope, slotId.value, slot.clip.id)
    setPlaying(slot.id, { url: link.url, loading: false })
  } catch {
    setPlaying(slot.id, { loading: false, cannotPlay: true })
  }
}

function cannotPlay(slot: FootageFile): void {
  setPlaying(slot.id, { url: null, cannotPlay: true, loading: false })
}

/** Some browsers read the sound of a clip they cannot decode (an HEVC file in a browser without that decoder) and show a black box. */
function noPicture(slot: FootageFile, e: Event): void {
  const v = e.target as HTMLVideoElement | null
  if (v !== null && v.videoWidth === 0) cannotPlay(slot)
}

async function download(slot: FootageFile): Promise<void> {
  if (slotId.value === null || slot.clip === null) return
  busy.value = `dl:${slot.id}`
  try {
    const link = await strategyApi.footageDownloadLink(props.scope, slotId.value, slot.clip.id)
    // A link made on the spot, followed once, and let go.
    const a = document.createElement('a')
    a.href = link.url
    a.rel = 'noopener'
    a.download = ''
    document.body.appendChild(a)
    a.click()
    a.remove()
  } catch {
    actionError.value = {
      ...actionError.value,
      [slot.id]: t('app.strategy.footage.errors.generic'),
    }
  } finally {
    busy.value = null
  }
}

function fail(slot: FootageFile, err: unknown): void {
  actionError.value = {
    ...actionError.value,
    [slot.id]: t(`app.strategy.footage.errors.${reviewRefusal(err)}`),
  }
}

async function approve(slot: FootageFile): Promise<void> {
  if (slotId.value === null || slot.clip === null || busy.value !== null) return
  busy.value = `ok:${slot.id}`
  actionError.value = { ...actionError.value, [slot.id]: '' }
  try {
    await strategyApi.approveFootageClip(props.scope, slotId.value, slot.clip.id)
    await load()
    emit('changed')
  } catch (err) {
    fail(slot, err)
  } finally {
    busy.value = null
  }
}

// Ask to re-film: a note is required.
const refilmFor = ref<FootageFile | null>(null)
const refilmOpen = ref(false)
const note = ref('')
const noteTouched = ref(false)
const refilmError = ref<string | null>(null)
const noteLength = computed(() => Array.from(note.value).length)
const noteProblem = computed(() => {
  if (noteTouched.value && note.value.trim() === '')
    return t('app.strategy.footage.errors.noteRequired')
  if (noteLength.value > REFILM_NOTE_MAX) return t('app.strategy.footage.errors.noteTooLong')
  return null
})
function openRefilm(slot: FootageFile): void {
  refilmFor.value = slot
  note.value = ''
  noteTouched.value = false
  refilmError.value = null
  refilmOpen.value = true
}
async function sendRefilm(): Promise<void> {
  noteTouched.value = true
  const slot = refilmFor.value
  if (slotId.value === null || slot === null || slot.clip === null) return
  if (note.value.trim() === '' || noteLength.value > REFILM_NOTE_MAX) return
  busy.value = `rf:${slot.id}`
  refilmError.value = null
  try {
    await strategyApi.refilmFootageClip(props.scope, slotId.value, slot.clip.id, note.value.trim())
    refilmOpen.value = false
    await load()
    emit('changed')
  } catch (err) {
    refilmError.value = t(`app.strategy.footage.errors.${reviewRefusal(err)}`)
  } finally {
    busy.value = null
  }
}

function langName(code: string): string {
  return code.toUpperCase()
}
</script>

<template>
  <v-dialog
    :model-value="modelValue"
    width="1280"
    scrollable
    data-test="footage-review-dialog"
    @update:model-value="(v: boolean) => emit('update:modelValue', v)"
  >
    <v-card class="fr">
      <v-card-title class="fr__head">
        <div>
          <h2 class="fr__title" data-test="footage-review-title">
            {{ t('app.strategy.footage.title', { name }) }}
          </h2>
          <p v-if="footage && footage.submitted_at" class="fr__sub" data-test="footage-review-sub">
            {{
              t('app.strategy.footage.submittedLine', {
                when: formatDateTime(footage.submitted_at, String(locale)),
                count: clipCount,
              })
            }}
          </p>
        </div>
        <v-btn
          icon="mdi-close"
          variant="text"
          :aria-label="t('app.strategy.footage.close')"
          data-test="footage-review-close"
          @click="emit('update:modelValue', false)"
        />
      </v-card-title>

      <v-card-text class="fr__body">
        <v-skeleton-loader
          v-if="loading && footage === null"
          type="article, article"
          data-test="footage-review-loading"
        />
        <v-alert
          v-else-if="loadFailed"
          type="error"
          variant="tonal"
          density="compact"
          data-test="footage-review-error"
        >
          {{ t('app.strategy.footage.loadFailed') }}
          <template #append>
            <v-btn variant="text" size="small" @click="load">{{
              t('app.strategy.footage.retry')
            }}</v-btn>
          </template>
        </v-alert>

        <template v-else-if="footage">
          <v-alert
            v-if="footage.state === 'approved'"
            type="success"
            variant="tonal"
            density="compact"
            data-test="footage-review-approved"
          >
            {{ t('app.strategy.footage.allApproved') }}
          </v-alert>
          <p class="fr__sub" data-test="footage-review-count">
            {{ t('app.strategy.footage.approvedCount', blockCount) }}
          </p>
          <div
            class="fr__filters"
            role="group"
            :aria-label="t('app.strategy.footage.filters.label')"
          >
            <button
              v-for="f in FILTERS"
              :key="f"
              type="button"
              class="fr__filter"
              :class="{ 'fr__filter--on': filter === f }"
              :aria-pressed="filter === f"
              :data-test="`footage-filter-${f}`"
              @click="filter = f"
            >
              {{ t(`app.strategy.footage.filters.${f}`, { count: counts[f] }) }}
            </button>
          </div>

          <p v-if="shown.length === 0" class="fr__none" data-test="footage-review-none">
            {{ t('app.strategy.footage.none') }}
          </p>

          <section
            v-for="s in shown"
            :key="s.id"
            class="fr__slot"
            :data-test="`footage-slot-${s.id}`"
            :data-state="s.state"
          >
            <div class="fr__script">
              <div class="fr__tags">
                <span class="fr__tag">{{
                  t(`app.strategy.footage.kind.${s.kind}`, { code: s.code ?? '' })
                }}</span>
                <span class="fr__tag fr__tag--state" :data-test="`footage-slot-state-${s.id}`">{{
                  t(`app.strategy.footage.state.${s.state}`)
                }}</span>
                <span v-if="s.changed" class="fr__tag fr__tag--warn">{{
                  t('app.strategy.footage.changed')
                }}</span>
              </div>
              <div class="fr__label">{{ t('app.strategy.footage.scripted') }}</div>
              <template v-if="slotSpec(s).lines.length > 0">
                <p v-for="(l, i) in slotSpec(s).lines" :key="i" class="fr__text">
                  <span class="fr__lang"
                    >{{ langName(l.language)
                    }}<template v-if="l.field !== 'text'">
                      · {{ t(`app.strategy.footage.field.${l.field}`) }}</template
                    ></span
                  >
                  {{ l.text }}
                </p>
              </template>
              <p v-if="slotSpec(s).visual" class="fr__text fr__text--muted">
                {{ slotSpec(s).visual }}
              </p>
              <p
                v-if="slotSpec(s).lines.length === 0 && !slotSpec(s).visual"
                class="fr__text fr__text--muted"
              >
                {{ t('app.strategy.footage.noScript') }}
              </p>
            </div>

            <div class="fr__clip">
              <template v-if="filesOf(s).length > 0">
                <div
                  v-for="f in filesOf(s)"
                  :key="f.file.id"
                  class="fr__file"
                  :data-test="`footage-file-${f.file.id}`"
                  :data-lane="f.lane"
                  :data-state="f.file.state"
                >
                  <div class="fr__tags">
                    <span class="fr__tag" :data-test="`footage-file-lane-${f.file.id}`">{{
                      t(`app.strategy.footage.lane.${f.lane}`)
                    }}</span>
                    <span
                      class="fr__tag fr__tag--state"
                      :data-test="`footage-file-state-${f.file.id}`"
                      >{{ t(`app.strategy.footage.state.${f.file.state}`) }}</span
                    >
                    <span
                      v-if="f.file.refilmed"
                      class="fr__tag fr__tag--refilmed"
                      :data-test="`footage-file-refilmed-${f.file.id}`"
                      >{{ t('app.strategy.footage.refilmed.tag') }}</span
                    >
                  </div>
                  <!-- PL-6X.2 0.3: a voice take is an audio row (name, length, play), not a video-sized black frame. -->
                  <div
                    v-if="isAudioClip(f.file)"
                    class="fr__voice"
                    :data-test="`footage-voice-row-${f.file.id}`"
                  >
                    <v-icon icon="mdi-microphone-outline" size="22" />
                    <span class="fr__voice-name">{{ t('app.strategy.footage.lane.voice') }}</span>
                    <span
                      v-if="voiceLength[f.file.id]"
                      class="fr__voice-len"
                      :data-test="`footage-voice-length-${f.file.id}`"
                      >{{ voiceLength[f.file.id] }}</span
                    >
                    <audio
                      v-if="playing[f.file.id]?.url"
                      class="fr__audio"
                      :src="playing[f.file.id]?.url ?? undefined"
                      controls
                      autoplay
                      preload="metadata"
                      :data-test="`footage-audio-${f.file.id}`"
                      @error="cannotPlay(f.file)"
                      @loadedmetadata="voiceLoaded(f.file, $event)"
                    />
                    <v-btn
                      v-else
                      size="small"
                      variant="tonal"
                      prepend-icon="mdi-play"
                      :disabled="playing[f.file.id]?.loading"
                      :data-test="`footage-play-${f.file.id}`"
                      @click="play(f.file)"
                    >
                      {{ t('app.strategy.footage.play') }}
                    </v-btn>
                  </div>
                  <div v-else class="fr__player">
                    <video
                      v-if="playing[f.file.id]?.url"
                      class="fr__video"
                      :src="playing[f.file.id]?.url ?? undefined"
                      controls
                      autoplay
                      preload="metadata"
                      playsinline
                      :data-test="`footage-video-${f.file.id}`"
                      @error="cannotPlay(f.file)"
                      @loadeddata="noPicture(f.file, $event)"
                    />
                    <button
                      v-else
                      type="button"
                      class="fr__play"
                      :disabled="playing[f.file.id]?.loading"
                      :data-test="`footage-play-${f.file.id}`"
                      @click="play(f.file)"
                    >
                      <v-icon icon="mdi-play-circle-outline" size="40" />
                      <span>{{ t('app.strategy.footage.play') }}</span>
                    </button>
                  </div>
                  <p
                    v-if="playing[f.file.id]?.cannotPlay"
                    class="fr__cannot"
                    role="status"
                    :data-test="`footage-cannot-play-${f.file.id}`"
                  >
                    {{ t('app.strategy.footage.cannotPlay') }}
                  </p>
                  <p v-if="f.file.refilm_note && f.file.state === 'refilm_asked'" class="fr__note">
                    <strong>{{ t('app.strategy.footage.yourNote') }}</strong>
                    {{ f.file.refilm_note }}
                  </p>
                  <FootageEarlierClip
                    v-if="f.file.refilmed && slotId !== null"
                    :key="f.file.refilmed.clip?.id ?? f.file.id"
                    :refilmed="f.file.refilmed"
                    :scope="scope"
                    :slot-id="slotId"
                    :file-id="f.file.id"
                  />
                  <p
                    v-if="actionError[f.file.id]"
                    class="fr__err"
                    role="alert"
                    :data-test="`footage-error-${f.file.id}`"
                  >
                    {{ actionError[f.file.id] }}
                  </p>
                  <div class="fr__actions">
                    <v-btn
                      size="small"
                      color="primary"
                      variant="flat"
                      :disabled="
                        f.file.state === 'approved' ||
                        f.file.state === 'refilm_asked' ||
                        busy !== null
                      "
                      :loading="busy === `ok:${f.file.id}`"
                      :data-test="`footage-approve-${f.file.id}`"
                      @click="approve(f.file)"
                    >
                      {{ t('app.strategy.footage.approve') }}
                    </v-btn>
                    <v-btn
                      size="small"
                      variant="outlined"
                      :disabled="f.file.state === 'refilm_asked' || busy !== null"
                      :data-test="`footage-refilm-${f.file.id}`"
                      @click="openRefilm(f.file)"
                    >
                      {{ t('app.strategy.footage.refilm') }}
                    </v-btn>
                    <v-btn
                      size="small"
                      variant="text"
                      prepend-icon="mdi-download"
                      :loading="busy === `dl:${f.file.id}`"
                      :data-test="`footage-download-${f.file.id}`"
                      @click="download(f.file)"
                    >
                      {{ t('app.strategy.footage.download') }}
                    </v-btn>
                  </div>
                </div>
                <div
                  v-if="(s.said_text ?? '') !== ''"
                  class="fr__said"
                  :data-test="`footage-said-${s.id}`"
                >
                  <div class="fr__label">{{ t('app.strategy.footage.said') }}</div>
                  <p class="fr__text">{{ s.said_text }}</p>
                </div>
              </template>
              <p v-else class="fr__text fr__text--muted" :data-test="`footage-noclip-${s.id}`">
                {{ t('app.strategy.footage.noClip') }}
              </p>
            </div>
          </section>

          <FootageExtrasReview
            v-for="(groups, i) in extraGroups"
            :key="i"
            :scope="scope"
            :slot-id="slotId ?? ''"
            :groups="groups"
            :submitted="footage.submitted_at !== null && footage.submitted_at !== undefined"
          />
        </template>
      </v-card-text>

      <v-dialog v-model="refilmOpen" max-width="480" data-test="footage-refilm-dialog">
        <v-card>
          <v-card-title class="text-h6 text-wrap pt-4 px-6">{{
            t('app.strategy.footage.refilmDialog.title')
          }}</v-card-title>
          <v-card-text class="px-6">
            <p class="text-body-2 mb-3">{{ t('app.strategy.footage.refilmDialog.body') }}</p>
            <p
              v-if="refilmFor?.state === 'approved'"
              class="text-body-2 mb-3"
              data-test="footage-refilm-approved-note"
            >
              {{ t('app.strategy.footage.refilmDialog.approvedNote') }}
            </p>
            <v-textarea
              v-model="note"
              :label="t('app.strategy.footage.refilmDialog.note')"
              variant="outlined"
              rows="3"
              auto-grow
              :error-messages="noteProblem ? [noteProblem] : []"
              :counter="noteLength > REFILM_NOTE_MAX * 0.8 ? REFILM_NOTE_MAX : undefined"
              data-test="footage-refilm-note"
              @blur="noteTouched = true"
            />
            <v-alert
              v-if="refilmError"
              type="error"
              variant="tonal"
              density="compact"
              role="alert"
              data-test="footage-refilm-error"
            >
              {{ refilmError }}
            </v-alert>
          </v-card-text>
          <v-card-actions class="px-6 pb-4">
            <v-spacer />
            <v-btn
              variant="text"
              :disabled="busy !== null"
              data-test="footage-refilm-cancel"
              @click="refilmOpen = false"
            >
              {{ t('app.strategy.footage.refilmDialog.cancel') }}
            </v-btn>
            <v-btn
              color="primary"
              variant="flat"
              :loading="busy?.startsWith('rf:')"
              data-test="footage-refilm-send"
              @click="sendRefilm"
            >
              {{ t('app.strategy.footage.refilmDialog.send') }}
            </v-btn>
          </v-card-actions>
        </v-card>
      </v-dialog>
    </v-card>
  </v-dialog>
</template>

<style scoped>
/* One size whatever the filter: full height, the same width. The body scrolls inside it. */
/* Vuetify's scrollable dialog sizes the card by `flex: 1 1 100%`, which beats `height` and lets it shrink to its content; the basis is set too. */
.v-dialog--scrollable > .v-overlay__content > .fr.v-card,
.fr {
  height: 90vh;
  max-height: 90vh;
  flex: 0 0 90vh;
}
.fr__file {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding-bottom: 12px;
}
.fr__audio {
  flex: 1 1 200px;
  min-width: 0;
  height: 36px;
}
.fr__voice {
  display: flex;
  align-items: center;
  gap: 10px;
  min-height: 48px;
  padding: 6px 12px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 10px;
  background: rgb(var(--v-theme-surface));
}
.fr__voice-name {
  font-size: 14px;
  font-weight: 600;
}
.fr__voice-len {
  font-size: 13px;
  font-variant-numeric: tabular-nums;
  color: rgb(var(--v-theme-on-surface-variant));
}
.fr__voice .v-btn {
  margin-inline-start: auto;
}
.fr__head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
  padding: 18px 24px 8px;
  white-space: normal;
}
.fr__title {
  margin: 0;
  font-size: 20px;
  font-weight: 700;
}
.fr__sub {
  margin: 4px 0 0;
  font-size: 13px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.fr__body {
  display: flex;
  flex-direction: column;
  gap: 20px;
  padding: 8px 24px 24px;
}
/* Nothing in the column may be squeezed when the dialog is shorter than its content. Vuetify's alert sets `flex: 1 1` (a basis of 0), which drew the
   approved banner as an empty bar, so the whole shorthand is reset, not only the shrink. */
.fr__body > * {
  flex: 0 0 auto;
}
.fr__filters {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
.fr__filter {
  padding: 6px 12px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 999px;
  background: transparent;
  color: inherit;
  font-size: 13px;
  cursor: pointer;
}
.fr__filter--on {
  border-color: rgb(var(--v-theme-primary));
  background: color-mix(in srgb, rgb(var(--v-theme-primary)) 14%, transparent);
  font-weight: 600;
}
.fr__slot {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  gap: 20px;
  padding: 18px;
  border: 2px solid rgb(var(--v-theme-border-color));
  border-radius: 14px;
  background: rgb(var(--v-theme-surface));
  box-shadow: 0 1px 4px color-mix(in srgb, rgb(var(--v-theme-on-surface)) 12%, transparent);
}
.fr__slot[data-state='approved'] {
  border-color: rgb(var(--v-theme-success));
}
.fr__slot[data-state='refilm_asked'] {
  border-color: rgb(var(--v-theme-warning));
}
.fr__script,
.fr__clip {
  display: flex;
  flex-direction: column;
  gap: 8px;
  min-width: 0;
}
.fr__tags {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}
.fr__tag {
  padding: 2px 8px;
  border-radius: 6px;
  font-size: 12px;
  font-weight: 600;
  background: color-mix(in srgb, currentColor 10%, transparent);
}
.fr__tag--warn {
  color: rgb(var(--v-theme-warning));
}
.fr__tag--refilmed {
  color: rgb(var(--v-theme-info-text, var(--v-theme-info)));
}
.fr__label {
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: rgb(var(--v-theme-on-surface-variant));
}
.fr__text {
  margin: 0;
  font-size: 14px;
  line-height: 1.5;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.fr__text--muted {
  color: rgb(var(--v-theme-on-surface-variant));
}
.fr__lang {
  display: block;
  font-size: 11px;
  font-weight: 700;
  color: rgb(var(--v-theme-on-surface-variant));
}
.fr__player {
  aspect-ratio: 16 / 9;
  max-height: 360px;
  border-radius: 10px;
  overflow: hidden;
  background: black;
  display: flex;
  align-items: center;
  justify-content: center;
}
.fr__video {
  width: 100%;
  height: 100%;
  object-fit: contain;
}
.fr__play {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 4px;
  width: 100%;
  height: 100%;
  border: 0;
  background: transparent;
  color: white;
  cursor: pointer;
}
.fr__cannot,
.fr__err {
  margin: 0;
  font-size: 13px;
}
.fr__err {
  color: rgb(var(--v-theme-error));
}
.fr__note {
  margin: 0;
  font-size: 13px;
}
.fr__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
.fr__none {
  margin: 0;
  color: rgb(var(--v-theme-on-surface-variant));
}
@media (max-width: 899px) {
  .fr__slot {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
