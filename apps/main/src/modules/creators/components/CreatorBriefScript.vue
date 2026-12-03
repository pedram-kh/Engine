<script setup lang="ts">
/**
 * PL-6.2 — one script of the brief, exactly as the agency sent it: the brief (who you are in the video, the story, the key
 * messages, the length, the setting), every hook, every line with its B-roll shots, and the reference pictures. Everything here is
 * the agency's own text, drawn as text (never as markup). Each text shows in every language the script was sent in; a language
 * with no text for a block is simply not shown.
 *
 * Built like frame 12c's "The brief" and "What you'll film" cards (frame 148:184), with the hooks and lines of frame 12d (133:4) read
 * in full: this page is the first thing a creator opens, before the section-by-section upload view that comes later.
 */
import type { CreatorBriefScript } from '@catalyst/api-client'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import CreatorBriefImage from './CreatorBriefImage.vue'

const props = defineProps<{ script: CreatorBriefScript; showUpdated: boolean }>()
const { t, te } = useI18n()

const brief = computed(() => props.script.brief)
const usps = computed(() => brief.value?.usps ?? [])
/** The "brief" card is drawn only when the script carries something for it (a script without the story fields has no empty box). */
const hasBrief = computed(() => {
  const b = brief.value
  return (
    b !== null &&
    (Boolean(b.persona) || Boolean(b.angle?.value) || Boolean(b.setting) || usps.value.length > 0)
  )
})
const brollTotal = computed(() => props.script.lines.reduce((n, l) => n + l.broll.length, 0))

function shot(code: string | null): string | null {
  if (code === null) return null
  const key = `app.strategy.scripts.shot.${code}`
  return te(key) ? t(key) : null
}

/** The `[language, text]` pairs of one block's texts, in the order the script lists its languages. */
function texts(by: Record<string, string> | undefined): [string, string][] {
  if (by === undefined) return []
  const order = props.script.languages
  return Object.keys(by)
    .filter((code) => (by[code] ?? '') !== '')
    .sort((a, b) => order.indexOf(a) - order.indexOf(b))
    .map((code) => [code, by[code] as string])
}
</script>

<template>
  <article class="cbs" :data-test="`brief-script-${script.number}`">
    <header class="cbs__head">
      <h2 class="cbs__title">{{ t('creator.ui.brief.script', { number: script.number }) }}</h2>
      <span
        v-if="showUpdated && script.changed"
        class="cbs__updated"
        :data-test="`brief-script-updated-${script.number}`"
        >{{ t('creator.ui.brief.updatedMark') }}</span
      >
    </header>

    <section v-if="hasBrief && brief" class="cbs__card" data-test="brief-script-brief">
      <h3 class="cbs__h">{{ t('creator.ui.brief.theBrief') }}</h3>
      <dl class="cbs__facts">
        <div v-if="brief.persona" class="cbs__fact">
          <dt>{{ t('creator.ui.brief.whoYouAre') }}</dt>
          <dd>{{ brief.persona.title }}</dd>
        </div>
        <div v-if="brief.angle.value" class="cbs__fact">
          <dt>{{ t('creator.ui.brief.story') }}</dt>
          <dd>{{ brief.angle.value }}</dd>
        </div>
        <div v-if="brief.setting" class="cbs__fact" data-test="brief-script-setting">
          <dt>{{ t('creator.ui.brief.setting') }}</dt>
          <dd>{{ brief.setting }}</dd>
        </div>
      </dl>
      <div v-if="usps.length > 0" class="cbs__chips" data-test="brief-script-usps">
        <span class="cbs__chips-label">{{ t('creator.ui.brief.keyMessages') }}</span>
        <span v-for="u in usps" :key="u.id" class="cbs__chip">{{ u.title }}</span>
      </div>
    </section>

    <section class="cbs__card">
      <h3 class="cbs__h">{{ t('creator.ui.brief.whatYouFilm') }}</h3>
      <div class="cbs__counts" data-test="brief-script-counts">
        <span class="cbs__count"
          ><strong>{{ script.hooks.length }}</strong> {{ t('creator.ui.brief.hooks') }}</span
        >
        <span class="cbs__count"
          ><strong>{{ script.lines.length }}</strong> {{ t('creator.ui.brief.lines') }}</span
        >
        <span class="cbs__count"
          ><strong>{{ brollTotal }}</strong> {{ t('creator.ui.brief.broll') }}</span
        >
        <span v-if="brief" class="cbs__count"
          ><strong>~{{ brief.duration_seconds }}</strong> {{ t('creator.ui.brief.seconds') }}</span
        >
      </div>
    </section>

    <section class="cbs__card" data-test="brief-script-hooks">
      <h3 class="cbs__h">{{ t('creator.ui.brief.hooksTitle') }}</h3>
      <p class="cbs__sub">{{ t('creator.ui.brief.hooksSub', { count: script.hooks.length }) }}</p>
      <div
        v-for="h in script.hooks"
        :key="h.id"
        class="cbs__block"
        :data-test="`brief-hook-${h.letter}`"
      >
        <div class="cbs__block-head">
          <span class="cbs__tag">{{ t('creator.ui.brief.hook', { letter: h.letter }) }}</span>
          <span v-if="shot(h.shot_type)" class="cbs__shot">{{ shot(h.shot_type) }}</span>
        </div>
        <p v-if="h.visual_description" class="cbs__visual">{{ h.visual_description }}</p>
        <div v-if="texts(h.texts.audio).length > 0" class="cbs__texts">
          <span class="cbs__field">{{ t('creator.ui.brief.audio') }}</span>
          <p v-for="[code, text] in texts(h.texts.audio)" :key="code" class="cbs__text">
            <span class="cbs__lang">{{ code }}</span
            >{{ text }}
          </p>
        </div>
        <div v-if="texts(h.texts.overlay).length > 0" class="cbs__texts">
          <span class="cbs__field">{{ t('creator.ui.brief.overlay') }}</span>
          <p v-for="[code, text] in texts(h.texts.overlay)" :key="code" class="cbs__text">
            <span class="cbs__lang">{{ code }}</span
            >{{ text }}
          </p>
        </div>
        <div v-if="h.images.length > 0" class="cbs__pics">
          <CreatorBriefImage
            v-for="img in h.images"
            :key="img.id"
            :image="img"
            :label="
              t('creator.ui.brief.reference', {
                name: t('creator.ui.brief.hook', { letter: h.letter }),
              })
            "
          />
        </div>
      </div>
    </section>

    <section v-if="script.lines.length > 0" class="cbs__card" data-test="brief-script-lines">
      <h3 class="cbs__h">{{ t('creator.ui.brief.linesTitle') }}</h3>
      <p class="cbs__sub">{{ t('creator.ui.brief.linesSub') }}</p>
      <div
        v-for="l in script.lines"
        :key="l.id"
        class="cbs__block"
        :data-test="`brief-line-${l.number}`"
      >
        <div class="cbs__block-head">
          <span class="cbs__tag">{{ t('creator.ui.brief.line', { number: l.number }) }}</span>
          <span v-if="l.cta" class="cbs__cta">{{ t('creator.ui.brief.cta') }}</span>
          <span v-if="shot(l.shot_type)" class="cbs__shot">{{ shot(l.shot_type) }}</span>
        </div>
        <p v-if="l.visual_description" class="cbs__visual">{{ l.visual_description }}</p>
        <div v-if="texts(l.texts).length > 0" class="cbs__texts">
          <p v-for="[code, text] in texts(l.texts)" :key="code" class="cbs__text">
            <span class="cbs__lang">{{ code }}</span
            >{{ text }}
          </p>
        </div>
        <ul v-if="l.broll.length > 0" class="cbs__broll" :data-test="`brief-broll-${l.number}`">
          <li v-for="b in l.broll" :key="b.code">
            <span class="cbs__code">{{ b.code }}</span>
            <span v-if="shot(b.shot_type)" class="cbs__shot">{{ shot(b.shot_type) }}</span>
            <span v-if="b.description">{{ b.description }}</span>
          </li>
        </ul>
        <div v-if="l.images.length > 0" class="cbs__pics">
          <CreatorBriefImage
            v-for="img in l.images"
            :key="img.id"
            :image="img"
            :label="
              t('creator.ui.brief.reference', {
                name: t('creator.ui.brief.line', { number: l.number }),
              })
            "
          />
        </div>
      </div>
    </section>
  </article>
</template>

<style scoped>
.cbs {
  display: flex;
  flex-direction: column;
  gap: 12px;
  min-width: 0;
}
.cbs__head {
  display: flex;
  align-items: center;
  gap: 8px;
}
.cbs__title {
  margin: 0;
  font-size: 18px;
  font-weight: 700;
}
.cbs__updated {
  padding: 2px 8px;
  border-radius: 6px;
  font-size: 11px;
  font-weight: 600;
  color: rgb(var(--v-theme-warning));
  border: 1px solid rgb(var(--v-theme-warning));
}
.cbs__card {
  display: flex;
  flex-direction: column;
  gap: 10px;
  padding: 16px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 14px;
  background: rgb(var(--v-theme-surface));
  min-width: 0;
}
.cbs__h {
  margin: 0;
  font-size: 15px;
  font-weight: 700;
}
.cbs__sub {
  margin: -6px 0 0;
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.cbs__facts {
  margin: 0;
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.cbs__fact dt {
  font-size: 11px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.cbs__fact dd {
  margin: 2px 0 0;
  font-size: 14px;
  line-height: 1.45;
  overflow-wrap: anywhere;
}
.cbs__chips {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
}
.cbs__chips-label {
  width: 100%;
  font-size: 11px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.cbs__chip {
  padding: 3px 10px;
  border-radius: 999px;
  font-size: 12px;
  background: rgb(var(--v-theme-surface-bright));
}
.cbs__counts {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(84px, 1fr));
  gap: 8px;
}
.cbs__count {
  padding: 10px 8px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 10px;
  font-size: 12px;
  text-align: center;
  color: rgb(var(--v-theme-on-surface-variant));
}
.cbs__count strong {
  display: block;
  font-size: 18px;
  color: rgb(var(--v-theme-on-surface));
}
.cbs__block {
  display: flex;
  flex-direction: column;
  gap: 6px;
  padding: 12px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 12px;
  min-width: 0;
}
.cbs__block-head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
}
.cbs__tag {
  font-size: 14px;
  font-weight: 700;
}
.cbs__shot,
.cbs__cta {
  padding: 1px 8px;
  border-radius: 6px;
  font-size: 11px;
  background: rgb(var(--v-theme-surface-bright));
}
.cbs__cta {
  color: rgb(var(--v-theme-primary));
}
.cbs__visual {
  margin: 0;
  font-size: 13px;
  line-height: 1.45;
  color: rgb(var(--v-theme-on-surface-variant));
  overflow-wrap: anywhere;
}
.cbs__texts {
  display: flex;
  flex-direction: column;
  gap: 4px;
}
.cbs__field {
  font-size: 10px;
  font-weight: 600;
  letter-spacing: 0.6px;
  text-transform: uppercase;
  color: rgb(var(--v-theme-on-surface-variant));
}
.cbs__text {
  margin: 0;
  font-size: 14px;
  line-height: 1.45;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.cbs__lang {
  display: inline-block;
  margin-right: 8px;
  padding: 0 5px;
  border-radius: 4px;
  font-size: 10px;
  font-weight: 700;
  text-transform: uppercase;
  background: rgb(var(--v-theme-surface-bright));
  color: rgb(var(--v-theme-on-surface-variant));
}
.cbs__broll {
  margin: 0;
  padding: 0;
  list-style: none;
  display: flex;
  flex-direction: column;
  gap: 4px;
  font-size: 13px;
}
.cbs__broll li {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 6px;
  overflow-wrap: anywhere;
}
.cbs__code {
  font-size: 11px;
  font-weight: 700;
  color: rgb(var(--v-theme-on-surface-variant));
}
.cbs__pics {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
