<script setup lang="ts">
/**
 * Two tabs, two pages (fix C1). Creators: the creators' cards only, each with its answer bar and comments. Scripts (13:4096): the script as last
 * sent, and on the right the creators with their own scripts beneath (the open one marked).
 */
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import type { ClientViewApi } from '../api'
import { useSectionData } from '../useSectionData'
import type { CvCreator } from '../types'
import CreatorCard from './CreatorCard.vue'
import ScriptView from './ScriptView.vue'
import SectionFrame from './SectionFrame.vue'
import StatePanel from './StatePanel.vue'

const props = withDefaults(
  defineProps<{
    api: ClientViewApi
    market: string
    focus: 'creators' | 'scripts'
    /** False while the section loads out of sight: it must not scroll the page under the section that is on screen. */
    active?: boolean
    scriptsShared: boolean
    creator: string | null
    script: string | null
  }>(),
  { active: true },
)
const emit = defineEmits<{
  select: [selection: { creator: string; script: string | null }]
  gone: []
  unauthorized: []
  answered: []
  languages: [languages: string[]]
  concept: [id: string]
}>()
const { t } = useI18n()

const { state, data, load } = useSectionData<CvCreator[]>(() => props.api.creators(props.market), {
  onGone: () => emit('gone'),
  onUnauthorized: () => emit('unauthorized'),
})
onMounted(load)
watch(() => props.market, load)

const creators = computed(() => data.value ?? [])
const current = computed<CvCreator | null>(
  () => creators.value.find((c) => c.id === props.creator) ?? creators.value[0] ?? null,
)
const currentScript = computed(() => {
  const c = current.value
  if (c === null || !props.scriptsShared) return null
  return c.scripts.find((s) => s.id === props.script) ?? c.scripts[0] ?? null
})
const scriptEl = ref<HTMLElement | null>(null)
watch(
  [state, () => props.focus, () => props.active],
  async ([s, f, on]) => {
    if (s !== 'ready' || f !== 'scripts' || !on) return
    await nextTick()
    scriptEl.value?.scrollIntoView?.({ block: 'start' })
  },
  { immediate: true },
)
watch(current, () => emit('languages', []))

/** The script open on the page: the creator being shown and the script shown for them. */
function isOpen(c: CvCreator, scriptId: string): boolean {
  return c.id === current.value?.id && currentScript.value?.id === scriptId
}

/** An answer (or its Undo) changes this section and the step bar above it: read both again (staging walk B4). */
function onAnswered(): void {
  void load(true)
  emit('answered')
}
</script>

<template>
  <SectionFrame :state="state" @retry="load">
    <!-- Creators tab: the creators' cards only, each with its own answer bar and comments. -->
    <div v-if="focus === 'creators'" class="cv-page" data-test="cv-creators">
      <div class="cv-main">
        <h2 class="cv-title" data-test="cv-heading">{{ t('cv.section.creators') }}</h2>
        <StatePanel
          v-if="creators.length === 0"
          icon="mdi-account-outline"
          :title="t('cv.creators.none')"
        />
        <ul v-else class="cv-creatorcards" data-test="cv-creator-cards">
          <li v-for="c in creators" :key="c.id">
            <CreatorCard
              :api="api"
              :market="market"
              :creator="c"
              @unauthorized="emit('unauthorized')"
              @gone="emit('gone')"
              @changed="onAnswered"
            />
          </li>
        </ul>
      </div>
    </div>

    <!-- Scripts tab: the scripts grouped under their creator (the side list), and the open script. -->
    <div v-else class="cv-page cv-page--aside" data-test="cv-creators">
      <div class="cv-main">
        <h2 class="cv-title" data-test="cv-heading">{{ t('cv.section.scripts') }}</h2>
        <StatePanel
          v-if="current === null"
          icon="mdi-account-outline"
          :title="t('cv.creators.none')"
        />
        <div v-else ref="scriptEl" data-test="cv-script-anchor">
          <ScriptView
            v-if="currentScript"
            :key="`${current.id}-${currentScript.id}`"
            :api="api"
            :market="market"
            :creator="current.id"
            :script="currentScript.id"
            @gone="load"
            @changed="onAnswered"
            @concept="(id) => emit('concept', id)"
            @loaded="(l) => emit('languages', l)"
            @unauthorized="emit('unauthorized')"
          />
          <StatePanel
            v-else
            icon="mdi-file-document-outline"
            :title="t('cv.creators.noScript')"
            data-test="cv-no-script"
          />
        </div>
      </div>
      <aside v-if="creators.length > 0" class="cv-aside">
        <nav class="cv-panel" :aria-label="t('cv.creators.chooser')" data-test="cv-chooser">
          <h3 class="cv-panel__title">{{ t('cv.section.scripts') }}</h3>
          <ul class="cv-list cv-creatorlist">
            <li v-for="c in creators" :key="c.id" :data-creator="c.id">
              <span class="cv-pick cv-pick--group" data-test="cv-pick">
                <span class="cv-code">{{ c.slot_code }}</span>
                <span class="cv-list__name">{{ c.name }}</span>
              </span>
              <ul v-if="c.scripts.length > 0" class="cv-creatorlist__scripts">
                <li v-for="sc in c.scripts" :key="sc.id">
                  <button
                    type="button"
                    class="cv-script-pick"
                    :class="{ 'cv-script-pick--on': isOpen(c, sc.id) }"
                    :aria-current="isOpen(c, sc.id) ? 'true' : undefined"
                    data-test="cv-script-pick"
                    @click="emit('select', { creator: c.id, script: sc.id })"
                  >
                    {{ t('cv.creators.script', { number: sc.number }) }}
                  </button>
                </li>
              </ul>
              <p v-else class="cv-creatorlist__none" data-test="cv-no-script-yet">
                {{ t('cv.creators.noScriptYet') }}
              </p>
            </li>
          </ul>
        </nav>
      </aside>
    </div>
  </SectionFrame>
</template>
