<script setup lang="ts">
/**
 * One concept as the frame draws it (13:5062): number and funnel line, title, persona and USP chips, the rows that have text,
 * references (pictures that enlarge, links that open in a new tab) and a plain status footer. The footer keeps its room for PL-5.
 * Everything the agency wrote is text; no HTML is ever rendered.
 */
import { quoted } from '@catalyst/api-client'
import { computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'

import type { ClientViewApi, CvImageSpec } from '../api'
import { colorVar, safeHref } from '../format'
import type { CvConcept, CvImageRef } from '../types'
import { createCommentStore, provideCommentStore, type CommentPart } from '../commentStore'
import type { CommentAnchor } from '../write'
import AnswerBar from './AnswerBar.vue'
import CommentBadge from './CommentBadge.vue'
import CommentsBox from './CommentsBox.vue'
import ImageTiles from './ImageTiles.vue'

const props = defineProps<{ api: ClientViewApi; market: string; concept: CvConcept }>()

/** Where a comment on one of this concept's pictures hangs. */
function pictureAnchor(image: CvImageRef): CommentAnchor {
  return {
    kind: 'picture',
    market: props.market,
    concept: props.concept.id,
    pictureKind: 'concept',
    pictureRef: image.id,
  }
}
const emit = defineEmits<{ unauthorized: []; gone: []; changed: [] }>()
const { t } = useI18n()

/** The concept itself and each of its pictures are the parts a comment can hang on. */
const parts = computed<CommentPart[]>(() =>
  props.concept.images.map((i, n) => ({
    key: `pic:${i.id}`,
    label: t('cv.comments.part.picture', { number: n + 1 }),
    anchor: pictureAnchor(i),
  })),
)
const store = createCommentStore(
  () => props.api,
  () => ({ kind: 'concept', market: props.market, concept: props.concept.id }),
  () => parts.value,
  {
    onChanged: () => emit('changed'),
    onGone: () => emit('gone'),
    onUnauthorized: () => emit('unauthorized'),
  },
)
provideCommentStore(store)
onMounted(() => {
  if (props.api.actions !== undefined) void store.load()
})

const funnel = computed(() =>
  [props.concept.funnel_stage?.toUpperCase(), props.concept.funnel_note]
    .filter((p): p is string => typeof p === 'string' && p !== '')
    .join(' · '),
)
const rows = computed(() =>
  (
    [
      ['angle', props.concept.angle, false],
      ['primaryMessage', props.concept.primary_message, false],
      ['hook', props.concept.hook, true],
      ['format', props.concept.format_visual, false],
      ['cta', props.concept.cta, true],
    ] as const
  ).filter(([, v]) => typeof v === 'string' && v.trim() !== ''),
)
const standing = computed(() =>
  props.concept.status === 'approved'
    ? 'approved'
    : props.concept.status === 'changes_requested'
      ? 'negative'
      : 'awaiting',
)
const by = computed(() =>
  standing.value === 'awaiting' ? null : (props.concept.history[0]?.by ?? null),
)
function specOf(image: CvImageRef, thumbnail: boolean): CvImageSpec {
  return {
    kind: 'concept',
    market: props.market,
    concept: props.concept.id,
    image: image.id,
    thumbnail,
  }
}
</script>

<template>
  <article
    class="cv-concept"
    :class="`cv-concept--${concept.status}`"
    :style="{ '--cv-chip': colorVar(concept.persona.color_key) }"
    data-test="cv-concept"
    :data-concept="concept.id"
    :data-cv-part="store.attr('whole')"
    tabindex="-1"
  >
    <header class="cv-concept__head">
      <div class="cv-concept__meta">
        <span class="cv-badge" data-test="cv-concept-number">{{
          t('cv.concepts.concept', { number: concept.number })
        }}</span>
        <span v-if="funnel" data-test="cv-concept-funnel">{{ funnel }}</span>
        <CommentBadge part="whole" :label="t('cv.comments.part.concept')" />
      </div>
      <h3 class="cv-concept__title" data-test="cv-concept-title">{{ quoted(concept.title) }}</h3>
      <div class="cv-chips">
        <span class="cv-pill" data-test="cv-concept-persona">{{
          t('cv.concepts.forPersona', { persona: concept.persona.title })
        }}</span>
        <span
          v-for="(usp, i) in concept.usps"
          :key="`${usp.title}-${i}`"
          class="cv-chip"
          :style="{ '--cv-chip': colorVar(usp.color_key) }"
          data-test="cv-concept-usp"
        >
          <span class="cv-chip__dot"></span>{{ usp.title }}
        </span>
      </div>
    </header>
    <div class="cv-concept__body">
      <div v-for="[key, value, boxed] in rows" :key="key" class="cv-row" :data-row="key">
        <span class="cv-row__label">{{ t(`cv.concepts.${key}`) }}</span>
        <span
          class="cv-row__value"
          :class="boxed ? ['cv-quote', key === 'hook' ? 'cv-quote--italic' : ''] : ''"
          >{{ value }}</span
        >
      </div>
      <div v-if="concept.key_points.length > 0" class="cv-row" data-row="keyPoints">
        <span class="cv-row__label">{{ t('cv.concepts.keyPoints') }}</span>
        <ul class="cv-bullets cv-row__value">
          <li v-for="(point, i) in concept.key_points" :key="i">{{ point }}</li>
        </ul>
      </div>
    </div>
    <section
      v-if="concept.images.length > 0 || concept.links.length > 0"
      class="cv-refs"
      data-test="cv-concept-refs"
    >
      <h4 class="cv-refs__title">
        <span class="mdi mdi-image-outline" aria-hidden="true"></span
        >{{ t('cv.concepts.references') }}
      </h4>
      <ImageTiles
        v-if="concept.images.length > 0"
        :api="api"
        :images="concept.images"
        :spec-of="specOf"
        :anchor-of="pictureAnchor"
        @unauthorized="emit('unauthorized')"
        @changed="emit('changed')"
      />
      <ul v-if="concept.links.length > 0" class="cv-links">
        <li v-for="(link, i) in concept.links" :key="`${link.url}-${i}`">
          <a
            v-if="safeHref(link.url)"
            class="cv-link"
            :href="safeHref(link.url) ?? undefined"
            target="_blank"
            rel="noopener noreferrer"
            :aria-label="`${link.title ?? link.domain} (${t('cv.images.linkOpens')})`"
            data-test="cv-concept-link"
          >
            <span class="mdi mdi-link-variant" aria-hidden="true"></span>
            <span class="cv-link__text">
              <span class="cv-link__title">{{ link.title ?? link.domain }}</span>
              <span v-if="link.title" class="cv-link__domain">{{ link.domain }}</span>
            </span>
            <span class="mdi mdi-open-in-new" aria-hidden="true"></span>
          </a>
          <span v-else class="cv-link" data-test="cv-concept-link-text">{{ link.url }}</span>
        </li>
      </ul>
    </section>
    <AnswerBar
      :api="api"
      kind="concept"
      :target="{ kind: 'concept', market, concept: concept.id }"
      :standing="standing"
      :at="concept.decided_at"
      :by="by"
      :copy="concept.copy"
      :changed-since-approval="concept.changed_since_approval && standing === 'approved'"
      @changed="emit('changed')"
      @gone="emit('gone')"
      @unauthorized="emit('unauthorized')"
    />
    <CommentsBox
      :api="api"
      :anchor="{ kind: 'concept', market, concept: concept.id }"
      :counts="concept.comments"
      :store="store"
      :parts="parts"
      copy-word="copy"
      eager
    />
  </article>
</template>
