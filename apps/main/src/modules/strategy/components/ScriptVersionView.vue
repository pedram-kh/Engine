<script setup lang="ts">
/**
 * PL-3.3 — a frozen version of a script, read-only: the brief and setting as sent, every hook and line in EVERY language of the
 * market, the B-roll codes as sent and the reference images. There is no input, button or menu that changes anything. When the live
 * script is given, each block that differs now carries a "Changed since" mark (removed blocks say so), and the top says how many
 * blocks changed, were removed or were added since. Texts are text interpolations only (never raw markup).
 */
import type { ScriptVersionSnapshot, WaveScript } from '@catalyst/api-client'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import { diffSinceVersion } from '../scriptReviewLogic'
import ScriptFrozenImage from './ScriptFrozenImage.vue'

const props = defineProps<{ snapshot: ScriptVersionSnapshot; live: WaveScript | null }>()
const { t } = useI18n()

const diff = computed(() =>
  props.live === null ? null : diffSinceVersion(props.snapshot, props.live),
)
const langs = computed(() => props.snapshot.languages)
const brief = computed(() => props.snapshot.brief)
const shot = (s: string | null): string => (s === null ? '' : t(`app.strategy.scripts.shot.${s}`))
const hasText = (texts: Record<string, string>): boolean => Object.keys(texts).length > 0
</script>

<template>
  <div class="vview" data-test="version-view" data-frozen="true">
    <p
      v-if="diff !== null"
      class="vview__since"
      :class="{ 'vview__since--same': diff.total === 0 }"
      data-test="version-since"
    >
      <v-icon icon="mdi-source-branch" size="14" aria-hidden="true" />
      {{
        diff.total === 0
          ? t('app.strategy.scripts.review.view.noChanges')
          : t('app.strategy.scripts.review.view.changes', { n: diff.total })
      }}
      <template v-if="diff.addedHooks + diff.addedLines > 0">
        ·
        {{
          t('app.strategy.scripts.review.view.added', { n: diff.addedHooks + diff.addedLines })
        }}</template
      >
    </p>

    <section class="vview__block" data-test="version-brief">
      <h4 class="vview__h">
        {{ t('app.strategy.scripts.brief.title') }}
        <span v-if="diff?.brief" class="vview__mark" data-test="version-changed-brief">{{
          t('app.strategy.scripts.review.view.changedSince')
        }}</span>
      </h4>
      <dl class="vview__dl">
        <dt>{{ t('app.strategy.scripts.brief.persona') }}</dt>
        <dd>
          {{
            brief.persona === null
              ? t('app.strategy.scripts.brief.noPersona')
              : `${brief.persona.code} · ${brief.persona.title}`
          }}
        </dd>
        <template v-if="brief.usps.length > 0">
          <dt>{{ t('app.strategy.scripts.brief.usps') }}</dt>
          <dd>
            <span v-for="u in brief.usps" :key="u.id" class="vview__usp"
              >{{ u.title }} ·
              {{
                u.level === 'priority'
                  ? t('app.strategy.scripts.brief.priority')
                  : t('app.strategy.scripts.brief.support')
              }}</span
            >
          </dd>
        </template>
        <dt>{{ t('app.strategy.concepts.decision.concept') }}</dt>
        <dd class="vview__text" data-test="version-concept">
          {{ snapshot.concept?.title ?? '—' }}
        </dd>
        <dt>{{ t('app.strategy.scripts.brief.angle') }}</dt>
        <dd class="vview__text">{{ brief.angle.value ?? '—' }}</dd>
        <dt>{{ t('app.strategy.scripts.brief.duration') }}</dt>
        <dd>{{ t('app.strategy.scripts.brief.seconds', { n: brief.duration_seconds }) }}</dd>
        <dt>{{ t('app.strategy.scripts.brief.setting') }}</dt>
        <dd class="vview__text" data-test="version-setting">{{ brief.setting ?? '—' }}</dd>
      </dl>
    </section>

    <section class="vview__block" data-test="version-hooks">
      <h4 class="vview__h">{{ t('app.strategy.scripts.hooks.title') }}</h4>
      <article
        v-for="h in snapshot.hooks"
        :key="h.id"
        class="vview__card"
        :class="{ 'vview__card--changed': diff?.hooks[h.id] !== undefined }"
        :data-test="`version-hook-${h.id}`"
      >
        <h5 class="vview__ch">
          {{ t('app.strategy.scripts.hooks.hook', { letter: h.letter }) }}
          <span v-if="shot(h.shot_type) !== ''" class="vview__chip">{{ shot(h.shot_type) }}</span>
          <span
            v-if="diff?.hooks[h.id] !== undefined"
            class="vview__mark"
            :data-test="`version-changed-${h.id}`"
            >{{
              diff.hooks[h.id] === 'removed'
                ? t('app.strategy.scripts.review.view.removedSince')
                : t('app.strategy.scripts.review.view.changedSince')
            }}</span
          >
        </h5>
        <div v-for="f in ['audio', 'overlay'] as const" :key="f">
          <template v-if="hasText(h.texts[f])">
            <span class="vview__label">{{ t(`app.strategy.scripts.hooks.${f}`) }}</span>
            <p
              v-for="l in langs.filter((c) => h.texts[f][c] !== undefined)"
              :key="l"
              class="vview__line"
            >
              <span class="vview__lang">{{ l.toUpperCase() }}</span>
              <span class="vview__text">{{ h.texts[f][l] }}</span>
            </p>
          </template>
        </div>
        <template v-if="h.visual_description">
          <span class="vview__label">{{ t('app.strategy.scripts.hooks.visual') }}</span>
          <p class="vview__text">{{ h.visual_description }}</p>
        </template>
        <div v-if="h.images.length > 0" class="vview__imgs">
          <ScriptFrozenImage v-for="i in h.images" :key="i.id" :image="i" />
        </div>
      </article>
    </section>

    <section class="vview__block" data-test="version-lines">
      <h4 class="vview__h">{{ t('app.strategy.scripts.lines.title') }}</h4>
      <p v-if="snapshot.lines.length === 0" class="vview__empty">
        {{ t('app.strategy.scripts.lines.noLines') }}
      </p>
      <article
        v-for="l in snapshot.lines"
        :key="l.id"
        class="vview__card"
        :class="{ 'vview__card--changed': diff?.lines[l.id] !== undefined }"
        :data-test="`version-line-${l.id}`"
      >
        <h5 class="vview__ch">
          {{ t('app.strategy.scripts.lines.line', { n: l.number }) }}
          <span v-if="l.cta" class="vview__chip">{{ t('app.strategy.scripts.lines.cta') }}</span>
          <span v-if="shot(l.shot_type) !== ''" class="vview__chip">{{ shot(l.shot_type) }}</span>
          <span
            v-if="diff?.lines[l.id] !== undefined"
            class="vview__mark"
            :data-test="`version-changed-${l.id}`"
            >{{
              diff.lines[l.id] === 'removed'
                ? t('app.strategy.scripts.review.view.removedSince')
                : t('app.strategy.scripts.review.view.changedSince')
            }}</span
          >
        </h5>
        <p v-for="c in langs.filter((x) => l.texts[x] !== undefined)" :key="c" class="vview__line">
          <span class="vview__lang">{{ c.toUpperCase() }}</span>
          <span class="vview__text">{{ l.texts[c] }}</span>
        </p>
        <template v-if="l.visual_description">
          <span class="vview__label">{{ t('app.strategy.scripts.lines.visual') }}</span>
          <p class="vview__text">{{ l.visual_description }}</p>
        </template>
        <template v-if="l.broll.length > 0">
          <span class="vview__label">{{ t('app.strategy.scripts.lines.broll') }}</span>
          <p v-for="b in l.broll" :key="b.code" class="vview__line" data-test="version-broll">
            <span class="vview__code">{{ b.code }}</span>
            <span class="vview__text"
              >{{ shot(b.shot_type) }}{{ shot(b.shot_type) !== '' && b.description ? ' · ' : ''
              }}{{ b.description ?? '' }}</span
            >
          </p>
        </template>
        <div v-if="l.images.length > 0" class="vview__imgs">
          <ScriptFrozenImage v-for="i in l.images" :key="i.id" :image="i" />
        </div>
      </article>
    </section>
  </div>
</template>

<style scoped>
.vview {
  display: flex;
  flex-direction: column;
  gap: 16px;
  min-width: 0;
}
.vview__since {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  margin: 0;
  padding: 8px 10px;
  border-radius: 8px;
  background: rgba(var(--v-theme-warning), 0.12);
  font-size: 13px;
  color: rgb(var(--v-theme-on-surface));
}
.vview__since--same {
  background: rgb(var(--v-theme-surface-bright));
}
.vview__block {
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.vview__h {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: 15px;
  font-weight: 600;
}
.vview__dl {
  display: grid;
  grid-template-columns: max-content minmax(0, 1fr);
  gap: 6px 14px;
  margin: 0;
  font-size: 13px;
}
/* Phone: the label sits above its value, so a long value (the USPs, the setting) gets the whole line. */
@media (max-width: 559px) {
  .vview__dl {
    grid-template-columns: minmax(0, 1fr);
    gap: 2px;
  }
  .vview__dl dd {
    margin-bottom: 8px;
  }
}
.vview__dl dt {
  color: rgb(var(--v-theme-on-surface-variant));
}
.vview__dl dd {
  margin: 0;
  min-width: 0;
}
.vview__usp {
  display: inline-block;
  margin-inline-end: 10px;
}
.vview__card {
  display: flex;
  flex-direction: column;
  gap: 6px;
  padding: 12px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 10px;
  background: rgb(var(--v-theme-surface));
}
.vview__card--changed {
  border-color: rgba(var(--v-theme-warning), 0.6);
}
.vview__ch {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: 14px;
  font-weight: 600;
}
.vview__chip {
  padding: 1px 6px;
  border-radius: 4px;
  background: rgb(var(--v-theme-surface-bright));
  font-size: 11px;
  font-weight: 500;
  color: rgb(var(--v-theme-on-surface-variant));
}
.vview__mark {
  padding: 1px 8px;
  border-radius: 9999px;
  background: rgba(var(--v-theme-warning), 0.16);
  font-size: 11px;
  font-weight: 600;
  color: rgb(var(--v-theme-warning));
}
.vview__label {
  font-size: 11px;
  font-weight: 600;
  text-transform: uppercase;
  color: rgb(var(--v-theme-on-surface-variant));
}
.vview__line {
  display: flex;
  gap: 8px;
  margin: 0;
  font-size: 13px;
}
.vview__lang,
.vview__code {
  flex: none;
  min-width: 26px;
  font-size: 10px;
  font-weight: 700;
  color: rgb(var(--v-theme-on-surface-variant));
}
.vview__text {
  min-width: 0;
  margin: 0;
  font-size: 13px;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.vview__imgs {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
.vview__empty {
  margin: 0;
  font-size: 13px;
  color: rgb(var(--v-theme-on-surface-variant));
}
</style>
