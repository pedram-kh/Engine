<script setup lang="ts">
/**
 * One put-forward creator, with only the fields the agency rules allow: photo, name, slot code, verified mark, region and country, age,
 * primary language, categories, matched persona and up to three example links. The recorded decision is plain status. No buttons: PL-5.
 */
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import type { ClientViewApi } from '../api'
import { countryName, initials, languageName, safeHref } from '../format'
import type { CvCreator } from '../types'
import { createCommentStore, provideCommentStore } from '../commentStore'
import AnswerBar from './AnswerBar.vue'
import CommentBadge from './CommentBadge.vue'
import CommentsBox from './CommentsBox.vue'
import CvImage from './CvImage.vue'
import ImageViewer from './ImageViewer.vue'

const props = defineProps<{ api: ClientViewApi; market: string; creator: CvCreator }>()
const emit = defineEmits<{ unauthorized: []; gone: []; changed: [] }>()
const { t, locale } = useI18n()

const store = createCommentStore(
  () => props.api,
  () => ({ kind: 'creator', market: props.market, creator: props.creator.id }),
  () => [],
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

/** The frame writes a category with a capital first letter ("Lifestyle", "Office life"); the data is a plain lower-case word. */
function initialCap(word: string): string {
  return word.charAt(0).toLocaleUpperCase(locale.value) + word.slice(1)
}

const place = computed(() =>
  [
    props.creator.region,
    props.creator.country_code ? countryName(props.creator.country_code, locale.value) : null,
  ]
    .filter((p): p is string => typeof p === 'string' && p !== '')
    .join(', '),
)
const language = computed(() =>
  props.creator.primary_language ? languageName(props.creator.primary_language, locale.value) : '',
)
const standing = computed(() => {
  const st = props.creator.decision?.status
  return st === 'approved' ? 'approved' : st === 'suggest_another' ? 'negative' : 'awaiting'
})
const by = computed(() =>
  standing.value === 'awaiting' ? null : (props.creator.history[0]?.by ?? null),
)
/** The photo opens in the same viewer as the reference pictures (keyboard, Escape, the focus goes back to the photo). */
const zoom = ref(false)
const links = computed(() => props.creator.example_links.slice(0, 3))
</script>

<template>
  <article
    class="cv-creator"
    data-test="cv-creator"
    :data-creator="creator.id"
    :data-cv-part="store.attr('whole')"
  >
    <div class="cv-creator__photo" data-test="cv-creator-photo">
      <button
        v-if="creator.has_photo"
        type="button"
        class="cv-creator__photo-btn"
        :aria-label="t('cv.creators.photoOpen', { name: creator.name })"
        data-test="cv-creator-photo-open"
        @click="zoom = true"
      >
        <CvImage
          :api="api"
          :spec="{ kind: 'photo', market, creator: creator.id }"
          :alt="creator.name"
          @unauthorized="emit('unauthorized')"
        />
      </button>
      <span v-else aria-hidden="true">{{ initials(creator.name) }}</span>
    </div>
    <ImageViewer
      v-if="zoom"
      :api="api"
      :items="[{ spec: { kind: 'photo', market, creator: creator.id }, name: creator.name }]"
      :start="0"
      @close="zoom = false"
      @unauthorized="emit('unauthorized')"
    />
    <div class="cv-creator__main">
      <div class="cv-creator__name">
        <span class="cv-code" data-test="cv-creator-code">{{ creator.slot_code }}</span>
        <span data-test="cv-creator-name">{{ creator.name }}</span>
        <span
          v-if="creator.verified"
          class="mdi mdi-check-decagram"
          role="img"
          :aria-label="t('cv.creators.verified')"
          :title="t('cv.creators.verified')"
          data-test="cv-creator-verified"
        ></span>
        <CommentBadge part="whole" :label="t('cv.comments.part.creator')" />
      </div>
      <div class="cv-facts">
        <span v-if="place" data-test="cv-creator-place"
          ><span class="mdi mdi-map-marker-outline" aria-hidden="true"></span>{{ place }}</span
        >
        <span v-if="creator.age !== null" data-test="cv-creator-age"
          ><span class="mdi mdi-cake-variant-outline" aria-hidden="true"></span
          >{{ t('cv.creators.age', { age: creator.age }) }}</span
        >
        <span v-if="language" data-test="cv-creator-language"
          ><span class="mdi mdi-translate" aria-hidden="true"></span>{{ language }}</span
        >
      </div>
      <ul v-if="creator.categories.length > 0" class="cv-chips" data-test="cv-creator-categories">
        <li v-for="c in creator.categories" :key="c" class="cv-chip cv-chip--plain">
          {{ initialCap(c) }}
        </li>
      </ul>
      <div v-if="creator.persona" class="cv-field" data-test="cv-creator-persona">
        <span class="cv-field__label">{{ t('cv.creators.matchedPersona') }}</span>
        <span class="cv-chips"
          ><span class="cv-pill" :style="{ '--cv-chip': 'var(--cv-c-violet)' }"
            >{{ creator.persona.code }} {{ creator.persona.title }}</span
          ></span
        >
      </div>
      <div class="cv-field" data-test="cv-creator-examples">
        <span class="cv-field__label">{{ t('cv.creators.examples') }}</span>
        <ul v-if="links.length > 0" class="cv-examples">
          <li v-for="(l, i) in links" :key="`${l.url}-${i}`">
            <a
              v-if="safeHref(l.url)"
              class="cv-link"
              :href="safeHref(l.url) ?? undefined"
              target="_blank"
              rel="noopener noreferrer"
              :aria-label="`${l.domain} (${t('cv.images.linkOpens')})`"
              data-test="cv-creator-example"
            >
              <span class="mdi mdi-play-circle-outline" aria-hidden="true"></span>
              <span class="cv-link__title">{{ l.domain }}</span>
              <span class="mdi mdi-open-in-new" aria-hidden="true"></span>
            </a>
            <span v-else class="cv-link">{{ l.url }}</span>
          </li>
        </ul>
        <span v-else class="cv-faint">{{ t('cv.creators.noExamples') }}</span>
      </div>
      <CommentsBox
        :api="api"
        :anchor="{ kind: 'creator', market, creator: creator.id }"
        :counts="creator.comments"
        :store="store"
        eager
      />
    </div>
    <AnswerBar
      :api="api"
      kind="creator"
      layout="stack"
      :target="{ kind: 'creator', market, creator: creator.id }"
      :standing="standing"
      :at="creator.decision?.decided_at ?? null"
      :by="by"
      @changed="emit('changed')"
      @gone="emit('gone')"
      @unauthorized="emit('unauthorized')"
    />
  </article>
</template>
