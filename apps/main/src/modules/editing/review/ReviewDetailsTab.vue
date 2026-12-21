<script setup lang="ts">
/**
 * PL-7.3 Stage 2 — the Details tab (frame 15c, `209:11353`): the version shown (number, who uploaded it and when, the file), its
 * format, length and size against the wave's spec (information only, as PL-7.2), the creative (creator, market, hook), every version
 * of the ad, and the decisions made on it. Frame 15c's quality checks are the agent's (PL-9) and its reviewers list is the client's
 * (PL-8): both are left out.
 */
import { quoted } from '@catalyst/api-client'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  formatDateTime,
  formatFileSize,
  type EditingAdVersion,
  type EditingReviewAd,
  type EditingReviewVersion,
  type EditingSpec,
  type EditingSpecMatch,
} from '@catalyst/api-client'

import { formatLength } from '@/modules/editing/adView'

const props = defineProps<{
  ad: EditingReviewAd
  version: EditingReviewVersion | null
  /** The same version as the ads page reads it (size, file name, spec check); null when not loaded. */
  file: EditingAdVersion | null
  spec: EditingSpec | null
  creator: string | null
  market: string | null
  hook: string | null
}>()
/** `play` (PL-8 walk R.6.6): the version loads into the page's big player and starts. */
const emit = defineEmits<{ show: [versionId: string]; play: [versionId: string] }>()

const { t, locale } = useI18n()

const specLength = computed(() => {
  const s = props.spec
  if (s === null) return null
  if (s.min_seconds !== null && s.max_seconds !== null)
    return t('app.editing.spec.lengthRange', { min: s.min_seconds, max: s.max_seconds })
  if (s.max_seconds !== null) return t('app.editing.spec.lengthMax', { max: s.max_seconds })
  if (s.min_seconds !== null) return t('app.editing.spec.lengthMin', { min: s.min_seconds })
  return null
})

function when(at: string | null): string {
  return at === null ? '' : formatDateTime(at, locale.value)
}

function match(m: EditingSpecMatch): string {
  return t(`app.editing.ads.match.${m}`)
}

function picture(v: EditingReviewVersion): string | null {
  return v.width !== null && v.height !== null ? `${v.width}×${v.height}` : null
}

function who(p: { name: string } | null): string {
  return p?.name ?? t('app.editing.thread.former')
}
</script>

<template>
  <div class="details-tab" data-test="review-details">
    <section v-if="version !== null" class="details-tab__section">
      <h4 class="details-tab__h">{{ t('app.editing.review.details.ad') }}</h4>
      <dl class="details-tab__dl">
        <dt>{{ t('app.editing.review.details.version') }}</dt>
        <dd data-test="review-details-version">
          {{ t('app.editing.ads.versionName', { v: version.number }) }}
          <span v-if="version.current" class="details-tab__tag">{{
            t('app.editing.review.versions.current')
          }}</span>
        </dd>
        <dt>{{ t('app.editing.review.details.uploaded') }}</dt>
        <dd>{{ who(version.uploaded_by) }} · {{ when(version.uploaded_at) }}</dd>
        <template v-if="file !== null && file.file_name !== null">
          <dt>{{ t('app.editing.review.details.file') }}</dt>
          <dd class="details-tab__file">{{ file.file_name }}</dd>
        </template>
        <dt>{{ t('app.editing.review.details.format') }}</dt>
        <dd data-test="review-details-format">
          {{
            [picture(version), version.container?.toUpperCase()].filter(Boolean).join(' · ') || '—'
          }}
          <span v-if="spec !== null" class="details-tab__spec">
            {{ t('app.editing.ads.specFormat', { spec: spec.aspect_ratios.join(' / ') }) }}
            <span
              v-if="file !== null"
              :class="`details-tab__match details-tab__match--${file.spec_check.format}`"
              >{{ match(file.spec_check.format) }}</span
            >
          </span>
        </dd>
        <dt>{{ t('app.editing.review.details.length') }}</dt>
        <dd data-test="review-details-length">
          {{ formatLength(version.duration_ms) ?? '—' }}
          <span v-if="specLength !== null" class="details-tab__spec">
            {{ t('app.editing.ads.specLength', { spec: specLength }) }}
            <span
              v-if="file !== null"
              :class="`details-tab__match details-tab__match--${file.spec_check.length}`"
              >{{ match(file.spec_check.length) }}</span
            >
          </span>
        </dd>
        <template v-if="file !== null && file.bytes !== null">
          <dt>{{ t('app.editing.review.details.size') }}</dt>
          <dd data-test="review-details-size">{{ formatFileSize(file.bytes) }}</dd>
        </template>
      </dl>
    </section>

    <section class="details-tab__section">
      <h4 class="details-tab__h">{{ t('app.editing.review.details.creative') }}</h4>
      <dl class="details-tab__dl">
        <dt>{{ t('app.editing.review.details.creator') }}</dt>
        <dd>{{ creator ?? t('app.editing.thread.former') }}</dd>
        <template v-if="market !== null">
          <dt>{{ t('app.editing.review.details.market') }}</dt>
          <dd>{{ market }}</dd>
        </template>
        <dt>{{ t('app.editing.review.details.hook') }}</dt>
        <dd>
          {{ t('app.editing.ads.hookCode', { code: ad.code ?? ad.position }) }}
          <span v-if="hook !== null" class="details-tab__quote">{{ quoted(hook) }}</span>
        </dd>
      </dl>
    </section>

    <section class="details-tab__section">
      <h4 class="details-tab__h">{{ t('app.editing.review.details.versions') }}</h4>
      <ul class="details-tab__list">
        <li v-for="v in ad.versions" :key="v.id" :data-test="`review-details-v-${v.number}`">
          <v-btn
            icon="mdi-play"
            size="x-small"
            variant="tonal"
            :aria-label="t('app.editing.client.library.play', { ad: `V${v.number}` })"
            :data-test="`review-details-play-${v.number}`"
            @click="emit('play', v.id)"
          />
          <button type="button" class="details-tab__link" @click="emit('show', v.id)">
            {{ t('app.editing.ads.versionName', { v: v.number }) }}
          </button>
          <span v-if="v.current" class="details-tab__tag">{{
            t('app.editing.review.versions.current')
          }}</span>
          <span class="details-tab__muted">
            {{ when(v.uploaded_at) }} ·
            {{ t('app.editing.review.details.comments', { n: v.comment_count }) }}
          </span>
        </li>
      </ul>
    </section>

    <section v-if="ad.decisions.length > 0" class="details-tab__section">
      <h4 class="details-tab__h">{{ t('app.editing.review.details.decisions') }}</h4>
      <ul class="details-tab__list">
        <li v-for="d in ad.decisions" :key="d.id" :data-test="`review-details-decision-${d.id}`">
          <span>{{
            t(
              d.from_client === true
                ? 'app.editing.client.fromClient'
                : `app.editing.review.details.decision.${d.decision}`,
              { v: d.version_number ?? '?', name: who(d.decided_by) },
            )
          }}</span>
          <span class="details-tab__muted">{{ when(d.created_at) }}</span>
          <span v-if="d.note" class="details-tab__quote">{{ quoted(d.note) }}</span>
        </li>
      </ul>
    </section>
  </div>
</template>

<style scoped>
.details-tab {
  display: flex;
  flex-direction: column;
  gap: 18px;
}
.details-tab__section {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.details-tab__h {
  font-size: 11px;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: rgb(var(--v-theme-text-tertiary));
  margin: 0;
}
.details-tab__dl {
  display: grid;
  grid-template-columns: 100px 1fr;
  gap: 6px 12px;
  font-size: 13px;
  margin: 0;
}
.details-tab__dl dt {
  color: rgb(var(--v-theme-text-tertiary));
}
.details-tab__dl dd {
  margin: 0;
  overflow-wrap: anywhere;
}
.details-tab__file {
  font-family: 'Roboto Mono', ui-monospace, monospace;
  font-size: 12px;
}
.details-tab__spec {
  display: block;
  font-size: 12px;
  color: rgb(var(--v-theme-text-tertiary));
}
.details-tab__match--matches {
  color: rgb(var(--v-theme-success));
}
.details-tab__match--outside {
  color: rgb(var(--v-theme-warning));
}
.details-tab__tag {
  font-size: 10.5px;
  font-weight: 600;
  color: rgb(var(--v-theme-success));
  background: rgba(var(--v-theme-success), 0.14);
  border-radius: 999px;
  padding: 1px 6px;
  margin-left: 4px;
}
.details-tab__list {
  list-style: none;
  padding: 0;
  margin: 0;
  display: flex;
  flex-direction: column;
  gap: 6px;
  font-size: 13px;
}
.details-tab__list li {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  align-items: baseline;
}
.details-tab__link {
  background: none;
  border: 0;
  padding: 0;
  color: rgb(var(--v-theme-primary));
  cursor: pointer;
  font-size: 13px;
}
.details-tab__muted {
  font-size: 12px;
  color: rgb(var(--v-theme-text-tertiary));
}
.details-tab__quote {
  display: block;
  width: 100%;
  font-style: italic;
  white-space: pre-wrap;
}
</style>
