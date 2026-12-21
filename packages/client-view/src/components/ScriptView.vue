<script setup lang="ts">
/**
 * One script as its latest SENT version (the server only ever sends that): brief, the overall setting, hooks, lines with shot type and
 * visual description, B-roll with codes, reference pictures under their hook or line, and every language side by side. The recorded
 * decision is plain status. Nothing is editable and nothing says a newer draft exists.
 */
import { computed, onMounted, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import type { ClientViewApi, CvImageSpec } from '../api'
import { formatDate, languageName } from '../format'
import { useSectionData } from '../useSectionData'
import type { CvImageRef, CvScript } from '../types'
import type { CommentAnchor } from '../write'
import { createCommentStore, provideCommentStore, type CommentPart } from '../commentStore'
import AnswerBar from './AnswerBar.vue'
import CommentBadge from './CommentBadge.vue'
import CommentsBox from './CommentsBox.vue'
import ImageTiles from './ImageTiles.vue'
import SectionFrame from './SectionFrame.vue'

const props = defineProps<{ api: ClientViewApi; market: string; creator: string; script: string }>()
const emit = defineEmits<{
  gone: []
  unauthorized: []
  loaded: [languages: string[]]
  changed: []
  /** "Concept: …" was pressed: open that concept. */
  concept: [id: string]
}>()
const { t, te, locale } = useI18n()

const { state, data, load } = useSectionData<CvScript>(
  () => props.api.script(props.market, props.creator, props.script),
  { onGone: () => emit('gone'), onUnauthorized: () => emit('unauthorized') },
)
async function run(): Promise<void> {
  await load()
  if (data.value !== null && state.value === 'ready') emit('loaded', data.value.languages)
}
onMounted(run)
watch(() => [props.market, props.creator, props.script].join('/'), run)

const languages = computed(() => data.value?.languages ?? ['en'])
const cols = computed(() => ({ '--cv-cols': String(Math.max(languages.value.length, 1)) }))
const multi = computed(() => languages.value.length > 1)

function shot(type: string | null): string {
  return type !== null && te(`cv.shot.${type}`) ? t(`cv.shot.${type}`) : (type ?? '')
}
function specOf(image: CvImageRef, thumbnail: boolean): CvImageSpec {
  return {
    kind: 'script',
    market: props.market,
    creator: props.creator,
    script: props.script,
    image: image.id,
    thumbnail,
  }
}
const lead = computed(() =>
  (data.value?.brief.usps ?? [])
    .filter((u) => u.level === 'priority' || u.level === 'support')
    .map((u) => u.title)
    .join(' + '),
)
const standing = computed(() => {
  const st = data.value?.decision?.status
  return st === 'approved' ? 'approved' : st === 'changes_requested' ? 'negative' : 'awaiting'
})
const by = computed(() =>
  standing.value === 'awaiting' ? null : (data.value?.history[0]?.by ?? null),
)
/** Where a comment on one of this script's pictures hangs. */
function pictureAnchor(image: CvImageRef): CommentAnchor {
  return {
    kind: 'picture',
    market: props.market,
    creator: props.creator,
    script: props.script,
    pictureKind: 'script',
    pictureRef: image.id,
  }
}

/** The parts of this script a comment can hang on, in the order they read: the script, its hooks, its lines, and the pictures under them. */
const parts = computed<CommentPart[]>(() => {
  const d = data.value
  if (d === null) return []
  const base = { market: props.market, creator: props.creator, script: props.script }
  const out: CommentPart[] = []
  for (const h of d.hooks) {
    if (h.ref)
      out.push({
        key: `hook:${h.ref}`,
        label: t('cv.comments.part.hook', { letter: h.letter }),
        anchor: { kind: 'script_line', ...base, blockKind: 'hook', blockRef: h.ref },
      })
    for (const i of h.images)
      out.push({
        key: `pic:${i.id}`,
        label: t('cv.comments.part.hookPicture', { letter: h.letter }),
        anchor: pictureAnchor(i),
      })
  }
  for (const l of d.lines) {
    if (l.ref)
      out.push({
        key: `line:${l.ref}`,
        label: t('cv.comments.part.line', { number: l.number }),
        anchor: { kind: 'script_line', ...base, blockKind: 'line', blockRef: l.ref },
      })
    for (const i of l.images)
      out.push({
        key: `pic:${i.id}`,
        label: t('cv.comments.part.linePicture', { number: l.number }),
        anchor: pictureAnchor(i),
      })
  }
  return out
})

const store = createCommentStore(
  () => props.api,
  () => ({ kind: 'script', market: props.market, creator: props.creator, script: props.script }),
  () => parts.value,
  {
    onChanged: () => void answered(),
    onGone: () => emit('gone'),
    onUnauthorized: () => emit('unauthorized'),
  },
)
provideCommentStore(store)
function reloadThreads(): void {
  store.threads.value = []
  store.loaded.value = false
  if (props.api.actions !== undefined) void store.load()
}
onMounted(reloadThreads)
watch(() => [props.market, props.creator, props.script].join('/'), reloadThreads)

/** An answer reloads this script quietly and tells the creators list (its pills and counts) to do the same. */
async function answered(): Promise<void> {
  await load(true)
  emit('changed')
}
const briefLine = computed(() => {
  const b = data.value?.brief
  if (!b) return ''
  return [
    b.persona ? t('cv.script.persona', { persona: b.persona.title }) : null,
    lead.value ? t('cv.script.lead', { usps: lead.value }) : null,
    b.duration_seconds !== null ? t('cv.script.duration', { seconds: b.duration_seconds }) : null,
  ]
    .filter((p): p is string => p !== null)
    .join(' · ')
})
/** The hint "Click an image to view full size" is said once per page, and only when there is a picture to click. */
const hasPictures = computed(
  () =>
    (data.value?.hooks ?? []).some((h) => h.images.length > 0) ||
    (data.value?.lines ?? []).some((l) => l.images.length > 0),
)
function hasText(m: Record<string, string>): boolean {
  return languages.value.some((l) => (m[l] ?? '').trim() !== '')
}
</script>

<template>
  <SectionFrame :state="state" @retry="run">
    <section
      v-if="data"
      class="cv-main"
      data-test="cv-script"
      :data-script="data.id"
      :data-cv-part="store.attr('whole')"
    >
      <header class="cv-script__head">
        <div class="cv-script__intro">
          <span class="cv-script__label">{{ t('cv.script.label') }}</span>
          <h3 class="cv-script__title" data-test="cv-script-title">
            {{ t('cv.script.title', { name: data.creator_name, number: data.number }) }}
            <CommentBadge part="whole" :label="t('cv.comments.part.script')" />
          </h3>
          <p v-if="briefLine" class="cv-muted" data-test="cv-script-brief">{{ briefLine }}</p>
          <p class="cv-faint" data-test="cv-script-sent">
            {{
              t('cv.script.sent', { version: data.version, date: formatDate(data.sent_at, locale) })
            }}
          </p>
        </div>
        <AnswerBar
          :api="api"
          kind="script"
          layout="head"
          :target="{ kind: 'script', market, creator, script }"
          :standing="standing"
          :at="data.decision?.decided_at ?? null"
          :by="by"
          :copy="data.version"
          @changed="answered"
          @gone="emit('gone')"
          @unauthorized="emit('unauthorized')"
        />
      </header>
      <p v-if="hasPictures" class="cv-faint" data-test="cv-images-hint">
        {{ t('cv.images.hint') }}
      </p>
      <!-- Only when the client has this concept: the server leaves it out otherwise. -->
      <button
        v-if="data.concept"
        type="button"
        class="cv-script-concept"
        data-test="cv-script-concept"
        @click="emit('concept', data.concept.id)"
      >
        <span class="mdi mdi-lightbulb-outline" aria-hidden="true"></span
        >{{ t('cv.script.concept', { title: data.concept.title }) }}
      </button>
      <section v-if="data.brief.angle" class="cv-block" data-test="cv-script-angle">
        <span class="cv-label">{{ t('cv.script.angle') }}</span>
        <p class="cv-setting">{{ data.brief.angle }}</p>
      </section>
      <section v-if="data.brief.setting" class="cv-block" data-test="cv-script-setting">
        <span class="cv-label"
          ><span class="mdi mdi-image-filter-hdr-outline" aria-hidden="true"></span
          >{{ t('cv.script.setting') }}</span
        >
        <p class="cv-setting">{{ data.brief.setting }}</p>
      </section>

      <article
        v-for="hook in data.hooks"
        :key="hook.letter"
        class="cv-block"
        data-test="cv-hook"
        :data-hook="hook.letter"
        :data-cv-part="hook.ref ? store.attr(`hook:${hook.ref}`) : undefined"
      >
        <h4 class="cv-block__title">
          {{ t('cv.script.hook', { letter: hook.letter }) }}
          <CommentBadge
            v-if="hook.ref"
            :part="`hook:${hook.ref}`"
            :label="t('cv.script.hook', { letter: hook.letter })"
          />
        </h4>
        <div v-if="hasText(hook.audio)" class="cv-field">
          <span class="cv-label"
            ><span class="mdi mdi-microphone-outline" aria-hidden="true"></span
            >{{ t('cv.script.audio') }}</span
          >
          <div class="cv-cols" :style="cols" data-test="cv-hook-audio">
            <div v-for="l in languages" :key="l" class="cv-col">
              <span v-if="multi" class="cv-col__lang">{{ languageName(l, locale) }}</span
              >{{ hook.audio[l] ?? '' }}
            </div>
          </div>
        </div>
        <div v-if="hasText(hook.overlay)" class="cv-field">
          <span class="cv-label"
            ><span class="mdi mdi-format-text" aria-hidden="true"></span
            >{{ t('cv.script.overlay') }}</span
          >
          <div class="cv-cols" :style="cols" data-test="cv-hook-overlay">
            <div v-for="l in languages" :key="l" class="cv-col">
              <span v-if="multi" class="cv-col__lang">{{ languageName(l, locale) }}</span
              >{{ hook.overlay[l] ?? '' }}
            </div>
          </div>
        </div>
        <div v-if="hook.visual_description || hook.shot_type" class="cv-field">
          <span class="cv-label"
            ><span class="mdi mdi-video-outline" aria-hidden="true"></span
            >{{
              hook.shot_type
                ? t('cv.script.visualShot', { shot: shot(hook.shot_type) })
                : t('cv.script.visual')
            }}</span
          >
          <p class="cv-row__value" data-test="cv-hook-visual">{{ hook.visual_description }}</p>
        </div>
        <div v-if="hook.images.length > 0" class="cv-field" data-test="cv-hook-images">
          <span class="cv-label"
            ><span class="mdi mdi-image-outline" aria-hidden="true"></span
            >{{ t('cv.script.reference') }}</span
          >
          <ImageTiles
            :api="api"
            :images="hook.images"
            :spec-of="specOf"
            :anchor-of="pictureAnchor"
            wide
            @unauthorized="emit('unauthorized')"
            @changed="emit('changed')"
          />
        </div>
      </article>

      <article
        v-for="line in data.lines"
        :key="line.number"
        class="cv-block"
        data-test="cv-line"
        :data-line="line.number"
        :data-cv-part="line.ref ? store.attr(`line:${line.ref}`) : undefined"
      >
        <h4 class="cv-block__title">
          {{ t('cv.script.line', { number: line.number }) }}
          <CommentBadge
            v-if="line.ref"
            :part="`line:${line.ref}`"
            :label="t('cv.script.line', { number: line.number })"
          />
          <span v-if="line.cta" class="cv-chip cv-chip--plain" data-test="cv-line-cta">{{
            t('cv.script.cta')
          }}</span>
        </h4>
        <div v-if="hasText(line.texts)" class="cv-field">
          <span class="cv-label"
            ><span class="mdi mdi-microphone-outline" aria-hidden="true"></span
            >{{ t('cv.script.scriptText') }}</span
          >
          <div class="cv-cols" :style="cols" data-test="cv-line-texts">
            <div v-for="l in languages" :key="l" class="cv-col">
              <span v-if="multi" class="cv-col__lang">{{ languageName(l, locale) }}</span
              >{{ line.texts[l] ?? '' }}
            </div>
          </div>
        </div>
        <div v-if="line.visual_description || line.shot_type" class="cv-field">
          <span class="cv-label"
            ><span class="mdi mdi-video-outline" aria-hidden="true"></span
            >{{
              line.shot_type
                ? t('cv.script.visualShot', { shot: shot(line.shot_type) })
                : t('cv.script.visual')
            }}</span
          >
          <p class="cv-row__value">{{ line.visual_description }}</p>
        </div>
        <div v-if="line.broll.length > 0" class="cv-field" data-test="cv-line-broll">
          <span class="cv-label"
            ><span class="mdi mdi-filmstrip" aria-hidden="true"></span
            >{{ t('cv.script.broll') }}</span
          >
          <ul class="cv-broll">
            <li v-for="b in line.broll" :key="b.code">
              <span class="cv-broll__code">{{ b.code }}</span>
              <span>{{ b.shot_type ? shot(b.shot_type) + ' — ' : '' }}{{ b.description }}</span>
            </li>
          </ul>
        </div>
        <div v-if="line.images.length > 0" class="cv-field" data-test="cv-line-images">
          <span class="cv-label"
            ><span class="mdi mdi-image-outline" aria-hidden="true"></span
            >{{ t('cv.script.reference') }}</span
          >
          <ImageTiles
            :api="api"
            :images="line.images"
            :spec-of="specOf"
            :anchor-of="pictureAnchor"
            wide
            @unauthorized="emit('unauthorized')"
            @changed="emit('changed')"
          />
        </div>
      </article>
      <CommentsBox
        :api="api"
        :anchor="{ kind: 'script', market, creator, script }"
        :counts="data.comments"
        :store="store"
        :parts="parts"
        eager
        copy-word="version"
      />
    </section>
  </SectionFrame>
</template>
