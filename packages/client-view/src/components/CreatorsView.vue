<script setup lang="ts">
/**
 * "Creators & scripts" (13:4096): the creator's card, under it the script as last sent, and on the right a chooser and the other scripts.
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
const others = computed(() =>
  creators.value.flatMap((c) =>
    props.scriptsShared
      ? c.scripts
          .filter((s) => !(c.id === current.value?.id && s.id === currentScript.value?.id))
          .map((s) => ({ creator: c, script: s }))
      : [],
  ),
)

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
        <section class="cv-panel" data-test="cv-chooser">
          <h3 class="cv-panel__title">{{ t('cv.creators.chooser') }}</h3>
          <ul class="cv-list">
            <li v-for="c in creators" :key="c.id">
              <button
                type="button"
                class="cv-pick"
                :class="{ 'cv-pick--on': c.id === current?.id }"
                :aria-current="c.id === current?.id ? 'true' : undefined"
                data-test="cv-pick"
                @click="pick(c)"
              >
                <span class="cv-code">{{ c.slot_code }}</span>
                <span class="cv-list__name">{{ c.name }}</span>
              </button>
            </li>
          </ul>
        </section>
        <section v-if="others.length > 0" class="cv-panel" data-test="cv-other-scripts">
          <h3 class="cv-panel__title">{{ t('cv.creators.otherScripts') }}</h3>
          <ul class="cv-list">
            <li v-for="o in others" :key="`${o.creator.id}-${o.script.id}`">
              <button
                type="button"
                class="cv-pick"
                data-test="cv-other-script"
                @click="emit('select', { creator: o.creator.id, script: o.script.id })"
              >
                <span class="cv-list__name"
                  >{{ o.creator.name }} —
                  {{ t('cv.creators.script', { number: o.script.number }) }}</span
                >
              </button>
            </li>
          </ul>
        </section>
      </aside>
    </div>
  </SectionFrame>
</template>
