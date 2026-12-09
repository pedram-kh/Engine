<script setup lang="ts">
/**
 * PL-7.3 Stage 2 — the Script tab (frame 15b, `209:11122`): the hook of this ad and the lines of the script, in the local language,
 * in English, or both. Frame 15b gives each line a time range in the cut; the script does not hold those, so the lines are shown in
 * their order without one (recorded in the design differences).
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { EditingScriptContent } from '@catalyst/api-client'

import { scriptBlocks, scriptLanguages } from '@/modules/editing/jobView'

const props = defineProps<{
  content: EditingScriptContent | null
  ad: { code: string | null; position: number }
}>()

const { t } = useI18n()

const languages = computed(() => (props.content === null ? ['en'] : scriptLanguages(props.content)))
const local = computed(() => languages.value.find((l) => l !== 'en') ?? null)
const mode = ref<'local' | 'en' | 'both'>('local')

const shownLangs = computed<string[]>(() => {
  if (local.value === null || mode.value === 'en') return ['en']
  if (mode.value === 'local') return [local.value]
  return [local.value, 'en']
})

const blocks = computed(() => {
  if (props.content === null) return []
  const all = scriptBlocks(props.content, [])
  const hooks = all.filter((b) => b.kind === 'hook')
  const hook =
    (props.ad.code !== null ? hooks.find((b) => b.code === props.ad.code) : undefined) ??
    hooks.find((b) => b.adNumber === props.ad.position)
  return [...(hook !== undefined ? [hook] : []), ...all.filter((b) => b.kind === 'line')]
})

function text(
  b: { texts: Record<string, string>; overlay: Record<string, string> },
  l: string,
): string | null {
  const v = b.overlay[l] ?? b.texts[l]
  return typeof v === 'string' && v.trim() !== '' ? v : null
}
</script>

<template>
  <div class="script-tab" data-test="review-script">
    <div
      v-if="local !== null"
      class="script-tab__langs"
      role="group"
      :aria-label="t('app.editing.review.script.language')"
    >
      <button
        v-for="m in ['local', 'en', 'both'] as const"
        :key="m"
        type="button"
        class="script-tab__lang"
        :class="{ 'script-tab__lang--on': mode === m }"
        :aria-pressed="mode === m"
        :data-test="`review-script-lang-${m}`"
        @click="mode = m"
      >
        {{
          m === 'local'
            ? local.toUpperCase()
            : m === 'en'
              ? 'EN'
              : t('app.editing.review.script.both')
        }}
      </button>
    </div>
    <p v-if="blocks.length === 0" class="script-tab__empty">
      {{ t('app.editing.review.script.none') }}
    </p>
    <article
      v-for="b in blocks"
      :key="b.key"
      class="script-tab__block"
      :class="{ 'script-tab__block--hook': b.kind === 'hook' }"
      :data-test="`review-script-block-${b.kind}`"
    >
      <span class="script-tab__label">{{
        b.kind === 'hook'
          ? t('app.editing.review.script.hook', { code: b.code })
          : b.cta
            ? t('app.editing.review.script.cta', { n: b.code })
            : t('app.editing.review.script.line', { n: b.code })
      }}</span>
      <p v-for="l in shownLangs" :key="l" class="script-tab__text" :lang="l">
        <span v-if="shownLangs.length > 1" class="script-tab__code">{{ l.toUpperCase() }}</span>
        {{ text(b, l) ?? t('app.editing.review.script.missing') }}
      </p>
    </article>
  </div>
</template>

<style scoped>
.script-tab {
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.script-tab__langs {
  display: inline-flex;
  align-self: flex-start;
  padding: 3px;
  border-radius: 8px;
  border: 1px solid rgb(var(--v-theme-border-color));
}
.script-tab__lang {
  font-size: 12px;
  padding: 3px 10px;
  border: 0;
  border-radius: 6px;
  background: none;
  cursor: pointer;
  color: rgb(var(--v-theme-on-surface-variant));
}
.script-tab__lang--on {
  background: rgb(var(--v-theme-border-color));
  color: rgb(var(--v-theme-on-surface));
  font-weight: 500;
}
.script-tab__empty {
  font-size: 13px;
  color: rgb(var(--v-theme-text-tertiary));
}
.script-tab__block {
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 10px;
  padding: 10px 12px;
  display: flex;
  flex-direction: column;
  gap: 6px;
  background: rgb(var(--v-theme-surface));
}
.script-tab__block--hook {
  border-color: rgba(var(--v-theme-primary), 0.5);
}
.script-tab__label {
  font-size: 11px;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: rgb(var(--v-theme-text-tertiary));
}
.script-tab__text {
  font-size: 13px;
  line-height: 19px;
  margin: 0;
  white-space: pre-wrap;
}
.script-tab__code {
  font-size: 10px;
  font-weight: 600;
  color: rgb(var(--v-theme-text-tertiary));
  margin-right: 6px;
}
</style>
