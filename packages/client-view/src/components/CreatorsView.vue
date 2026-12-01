<script setup lang="ts">
/**
 * "Creators & scripts" (13:4096): the creator's card, under it the script as last sent, and on the right the creators, each with their own scripts beneath (the open one marked).
 * The Creators tab opens it at the card, the Scripts tab at the script. One creator at a time.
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

const props = defineProps<{
  api: ClientViewApi
  market: string
  focus: 'creators' | 'scripts'
  scriptsShared: boolean
  creator: string | null
  script: string | null
}>()
const emit = defineEmits<{
  select: [selection: { creator: string; script: string | null }]
  gone: []
  unauthorized: []
  languages: [languages: string[]]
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
  [state, () => props.focus],
  async ([s, f]) => {
    if (s !== 'ready' || f !== 'scripts') return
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

function pick(c: CvCreator): void {
  emit('select', { creator: c.id, script: c.scripts[0]?.id ?? null })
}
</script>

<template>
  <SectionFrame :state="state" @retry="load">
    <div class="cv-page cv-page--aside" data-test="cv-creators">
      <div class="cv-main">
        <h2 class="cv-title" data-test="cv-heading">{{ t('cv.creators.heading') }}</h2>
        <StatePanel
          v-if="current === null"
          icon="mdi-account-outline"
          :title="t('cv.creators.none')"
        />
        <template v-else>
          <span class="cv-script__label cv-script__label--tight" data-test="cv-creator-label">{{
            t('cv.creators.creator')
          }}</span>
          <CreatorCard
            :key="current.id"
            :api="api"
            :market="market"
            :creator="current"
            @unauthorized="emit('unauthorized')"
            @gone="emit('gone')"
            @changed="load(true)"
          />
          <div v-if="scriptsShared" ref="scriptEl" data-test="cv-script-anchor">
            <ScriptView
              v-if="currentScript"
              :key="`${current.id}-${currentScript.id}`"
              :api="api"
              :market="market"
              :creator="current.id"
              :script="currentScript.id"
              @gone="load"
              @changed="load(true)"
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
        </template>
      </div>
      <aside v-if="creators.length > 0" class="cv-aside">
        <nav class="cv-panel" :aria-label="t('cv.creators.chooser')" data-test="cv-chooser">
          <h3 class="cv-panel__title">{{ t('cv.creators.chooser') }}</h3>
          <ul class="cv-list cv-creatorlist">
            <li v-for="c in creators" :key="c.id" :data-creator="c.id">
              <button
                type="button"
                class="cv-pick"
                :class="{ 'cv-pick--on': c.id === current?.id }"
                :aria-current="c.id === current?.id && !scriptsShared ? 'true' : undefined"
                data-test="cv-pick"
                @click="pick(c)"
              >
                <span class="cv-code">{{ c.slot_code }}</span>
                <span class="cv-list__name">{{ c.name }}</span>
              </button>
              <template v-if="scriptsShared">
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
              </template>
            </li>
          </ul>
        </nav>
      </aside>
    </div>
  </SectionFrame>
</template>
