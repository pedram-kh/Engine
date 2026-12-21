<script setup lang="ts">
/**
 * PL-3.2a — step 6, Scripts (frame 13:3108): one tab per market (`?market=`), then three columns: the rail of creators and their
 * scripts (240 px), the editor of the selected script (`?script=`) and the Notes panel (300 px). Under 1100 px the rail becomes a
 * row above the editor and the notes open in a side sheet. The rail is read on open and after every change; the editor loads its
 * own script. The editor's blocks autosave; this page keeps the leave guard: moving to another script, market, step or page asks
 * the editor to save first, and only when something still cannot be saved does a dialog let the person stay, retry or leave.
 */
import type {
  ScriptLanguagesResource,
  ScriptRailCreator,
  ScriptsOverview,
  StrategySummaryResource,
} from '@catalyst/api-client'
import { CEmptyState } from '@catalyst/ui'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import { creatorLabel } from '@/core/creators/creatorLabel'
import { strategyApi } from '../api/strategy.api'
import { showsOnScript } from '../handoffLogic'
import { useAiScriptsOn } from '../composables/useAiDrafts'
import { useStrategyContext } from '../composables/useStrategyContext'
import { languageListLabel } from '../scriptsLogic'
import { provideSpeakerMemory } from '../speakerMemory'
import { strategyErrorMessage } from '../strategyErrors'
import { provideMarkets } from '../useMarkets'
import AiNewScript from './AiNewScript.vue'
import ArchivedScriptsDialog from './ArchivedScriptsDialog.vue'
import MarketTabs from './MarketTabs.vue'
import NotesPanel from './NotesPanel.vue'
import NotesSheet from './NotesSheet.vue'
import ScriptConceptDialog from './ScriptConceptDialog.vue'
import ScriptEditor from './ScriptEditor.vue'
import ScriptHandoffPanel from './ScriptHandoffPanel.vue'
import ScriptLanguagesDialog from './ScriptLanguagesDialog.vue'
import ScriptsLeaveDialog from './ScriptsLeaveDialog.vue'
import ScriptsRail from './ScriptsRail.vue'

const props = defineProps<{ summary: StrategySummaryResource }>()
const emit = defineEmits<{ changed: [] }>()

const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const { brandId, waveId, scope, canDecide } = useStrategyContext()
const dir = provideMarkets(() => props.summary)

const overview = ref<ScriptsOverview | null>(null)
const loading = ref(true)
const failed = ref(false)
const pageError = ref<string | null>(null)
const busySlot = ref<string | null>(null)
let ticket = 0

const market = computed(() => {
  const q = route.query.market
  const wanted = typeof q === 'string' ? q : null
  return wanted !== null && dir.ids.value.includes(wanted) ? wanted : (dir.ids.value[0] ?? '')
})
const marketName = computed(() => dir.name(market.value))
// The rail on screen is the rail of THIS market; while another market's is still on the way the page shows a skeleton.
const rail = computed(() => {
  const r = overview.value?.rail ?? null
  return r !== null && r.market === market.value ? r : null
})
const max = computed(() => overview.value?.limits.scripts_per_creator ?? 3)
const hooksMax = computed(() => overview.value?.limits.hooks_per_script ?? 6)
const allScripts = computed(() => rail.value?.creators.flatMap((c) => c.scripts) ?? [])
// PL-9.2: an AI draft of a new script for one creator (`?draft=<the creator's place>`) stands where the editor stands. A list of zero or
// one, so that the page gains no node while the flags are off.
const aiOn = useAiScriptsOn()
provideSpeakerMemory()
const draftSlots = computed(() => {
  const q = route.query.draft
  if (!aiOn.value || typeof q !== 'string') return []
  return rail.value?.creators.filter((c) => c.id === q) ?? []
})
const selectedId = computed<string | null>(() => {
  if (draftSlots.value.length > 0) return null
  const q = route.query.script
  if (typeof q === 'string' && allScripts.value.some((s) => s.id === q)) return q
  return allScripts.value[0]?.id ?? null
})
const archivedCount = computed(
  () => overview.value?.markets.find((m) => m.id === market.value)?.archived_scripts ?? 0,
)
const noteCount = computed(() => rail.value?.notes ?? 0)
const selectedScript = computed(
  () => allScripts.value.find((s) => s.id === selectedId.value) ?? null,
)
// Staging walk C4, C8, C10: the brief of the open script's creator. Zero or one: before there is something to say, the page has no extra node.
const briefItems = computed(() =>
  (rail.value?.creators ?? []).filter(
    (c) => c.scripts.some((s) => s.id === selectedId.value) && showsOnScript(c.handoff),
  ),
)
const scriptNoteCount = computed(() => selectedScript.value?.notes ?? 0)

function tabCount(id: string): number {
  return overview.value?.markets.find((m) => m.id === id)?.scripts ?? 0
}

async function load(): Promise<void> {
  const s = scope.value
  if (s === null || market.value === '') {
    loading.value = false
    return
  }
  const mine = ++ticket
  try {
    const res = await strategyApi.scripts(s, market.value)
    if (mine !== ticket) return
    overview.value = res.data
    failed.value = false
  } catch {
    if (mine === ticket) failed.value = true
  } finally {
    if (mine === ticket) loading.value = false
  }
}
async function reload(): Promise<void> {
  await load()
  emit('changed')
}

// The market's script languages (English always, up to three local ones): the bar under the tabs and its dialog.
const languages = ref<ScriptLanguagesResource | null>(null)
const languagesOpen = ref(false)
let langTicket = 0
async function loadLanguages(): Promise<void> {
  const s = scope.value
  if (s === null || market.value === '') return
  const mine = ++langTicket
  try {
    const res = await strategyApi.scriptLanguages(s, market.value)
    if (mine === langTicket) languages.value = res.data
  } catch {
    if (mine === langTicket) languages.value = null
  }
}
const languageLabel = computed(() =>
  languageListLabel(['en', ...(languages.value?.languages.map((l) => l.code) ?? [])], locale.value),
)
function saveBeforeLanguages(): Promise<boolean> {
  return editorRef.value?.flushAll() ?? Promise.resolve(true)
}
async function onLanguagesSaved(res: ScriptLanguagesResource): Promise<void> {
  languages.value = res
  await editorRef.value?.refresh()
}

onMounted(() => {
  void load()
  void loadLanguages()
})
watch(market, () => {
  languages.value = null
  void loadLanguages()
  pageError.value = null
  noteDraft.value = ''
  expanded.value = false
  notesSheet.value = false
  scriptExpanded.value = false
  scriptSheet.value = false
  loading.value = true
  void load()
})

function link(name: string): {
  name: string
  params: Record<string, string>
  query: Record<string, string>
} {
  return { name, params: { ulid: brandId, waveUlid: waveId }, query: { market: market.value } }
}
const matrixTo = computed(() => link('strategy.matrix'))
const creatorsTo = computed(() => link('strategy.creators'))
const conceptsTo = computed(() => link('strategy.concepts'))

function selectMarket(code: string): void {
  if (code === market.value) return
  void router.replace({ query: { market: code } })
}
function selectScript(id: string): void {
  if (id === selectedId.value) return
  void router.replace({ query: { market: market.value, script: id } })
}

function openDraft(slot: string): void {
  if (route.query.draft === slot) return
  void router.replace({ query: { market: market.value, draft: slot } })
}
function closeDraft(): void {
  void router.replace({ query: { market: market.value } })
}
async function onDraftAccepted(script: string | null): Promise<void> {
  await reload()
  await router.replace({
    query: script === null ? { market: market.value } : { market: market.value, script },
  })
}

// "Add script" asks for the concept first (staging walk, part 2: no concept, no script), also when the market has only one.
const addFor = ref<ScriptRailCreator | null>(null)
const addOpen = ref(false)
const addError = ref<string | null>(null)
const addName = computed(() =>
  addFor.value === null
    ? ''
    : creatorLabel(addFor.value.creator, t, t('app.strategy.creators.card.unnamed')),
)
function askConcept(slot: string): void {
  const c = rail.value?.creators.find((x) => x.id === slot)
  if (c === undefined || busySlot.value !== null) return
  addFor.value = c
  addError.value = null
  pageError.value = null
  addOpen.value = true
}
async function addScript(concept: string): Promise<void> {
  const s = scope.value
  const slot = addFor.value?.id
  if (s === null || slot === undefined || busySlot.value !== null) return
  busySlot.value = slot
  addError.value = null
  try {
    const created = (await strategyApi.createScript(s, slot, concept)).data
    addOpen.value = false
    await reload()
    await router.replace({ query: { market: market.value, script: created.id } })
  } catch (err) {
    addError.value = strategyErrorMessage(err, t)
    await reload()
  } finally {
    busySlot.value = null
  }
}

// The editor's script is gone (archived here, or removed by someone else): the rail is the truth, the guard must not ask.
let bypass = false
async function afterRemoved(): Promise<void> {
  bypass = true
  try {
    await reload()
    await router.replace({ query: { market: market.value } })
  } finally {
    bypass = false
  }
}

// Archived dialog ------------------------------------------------------------------------------------------------
const archivedOpen = ref(false)

// The leave guard ------------------------------------------------------------------------------------------------
const editorRef = ref<{
  unsaved: boolean
  flushAll: () => Promise<boolean>
  refresh: () => Promise<void>
} | null>(null)
const leaveOpen = ref(false)
const leaveBusy = ref(false)
let leaveResolve: ((ok: boolean) => void) | null = null
function askLeave(): Promise<boolean> {
  return new Promise((resolve) => {
    leaveResolve = resolve
    leaveOpen.value = true
  })
}
function settle(ok: boolean): void {
  leaveOpen.value = false
  const done = leaveResolve
  leaveResolve = null
  done?.(ok)
}
async function leaveRetry(): Promise<void> {
  leaveBusy.value = true
  const ok = (await editorRef.value?.flushAll()) ?? true
  leaveBusy.value = false
  if (ok) settle(true)
}
const removeGuard = router.beforeEach(async (_to, from) => {
  if (from.name !== 'strategy.scripts' || bypass) return true
  const editor = editorRef.value
  if (editor === null || !editor.unsaved) return true
  if (await editor.flushAll()) return true
  return askLeave()
})
onBeforeUnmount(() => {
  removeGuard()
  settle(true)
})

// Notes ----------------------------------------------------------------------------------------------------------
const noteDraft = ref('')
const expanded = ref(false)
const notesSheet = ref(false)
// The open script's own notes (PL-3.3): a second thread, apart from the step's. Its draft belongs to the script that is open.
const scriptDraft = ref('')
const scriptExpanded = ref(false)
const scriptSheet = ref(false)
const scriptSheetOpen = computed({
  get: () => (wide.value ? scriptExpanded.value : scriptSheet.value),
  set: (v: boolean) => {
    if (wide.value) scriptExpanded.value = v
    else scriptSheet.value = v
  },
})
const scriptPanelRef = ref<{ focusExpand: () => void } | null>(null)
const scriptNotesBtn = ref<{ $el: HTMLElement } | null>(null)
watch(selectedId, () => {
  scriptDraft.value = ''
  scriptExpanded.value = false
  scriptSheet.value = false
})
const panelRef = ref<{ focusExpand: () => void } | null>(null)
const notesBtn = ref<{ $el: HTMLElement } | null>(null)
// jsdom has no matchMedia: the wide layout is the default there.
const mq = typeof window.matchMedia === 'function' ? window.matchMedia('(min-width: 1100px)') : null
const wide = ref(mq?.matches ?? true)
const onMq = (e: MediaQueryListEvent): void => {
  wide.value = e.matches
  if (e.matches) notesSheet.value = false
  if (e.matches) scriptSheet.value = false
}
mq?.addEventListener('change', onMq)
onBeforeUnmount(() => mq?.removeEventListener('change', onMq))
watch(expanded, async (open, was) => {
  if (was && !open) {
    await nextTick()
    panelRef.value?.focusExpand()
  }
})
watch(scriptExpanded, async (open, was) => {
  if (was && !open) {
    await nextTick()
    scriptPanelRef.value?.focusExpand()
  }
})
watch(scriptSheet, async (open, was) => {
  if (was && !open) {
    await nextTick()
    scriptNotesBtn.value?.$el.focus()
  }
})
watch(notesSheet, async (open, was) => {
  if (was && !open) {
    await nextTick()
    notesBtn.value?.$el.focus()
  }
})
</script>

<template>
  <section class="sstep" data-test="scripts-step">
    <MarketTabs :markets="dir.list.value" :active="market" @select="selectMarket">
      <template #extra="{ market: m }">
        <span class="market-tab__count" :data-test="`market-count-${m.code}`">{{
          tabCount(m.id)
        }}</span>
      </template>
    </MarketTabs>

    <div v-if="languages !== null" class="sstep__langs" data-test="script-language-bar">
      <span class="sstep__langs-label">{{ t('app.strategy.scripts.lang.barLabel') }}</span>
      <span class="sstep__langs-list" data-test="script-language-list">{{ languageLabel }}</span>
      <v-btn
        variant="text"
        size="small"
        data-test="script-languages-open"
        @click="languagesOpen = true"
        >{{ t('app.strategy.scripts.lang.manage') }}</v-btn
      >
    </div>

    <v-skeleton-loader v-if="loading" type="article" data-test="scripts-skeleton" />
    <v-alert
      v-else-if="failed || rail === null"
      type="error"
      variant="tonal"
      data-test="scripts-load-error"
    >
      {{ t('app.strategy.errors.loadFailed') }}
      <template #append>
        <v-btn size="small" variant="outlined" data-test="scripts-reload" @click="reload">{{
          t('app.strategy.scripts.save.retry')
        }}</v-btn>
      </template>
    </v-alert>

    <template v-else>
      <v-alert
        v-if="pageError !== null"
        type="error"
        variant="tonal"
        density="compact"
        closable
        data-test="scripts-error"
        @click:close="pageError = null"
        >{{ pageError }}</v-alert
      >

      <!-- No gate (the ruling of 21 November stands): the step is open, and says what a script needs. -->
      <v-alert
        v-if="rail.concepts === 0"
        type="info"
        variant="tonal"
        density="compact"
        data-test="scripts-no-concepts"
      >
        <strong class="scripts-no-concepts__title">{{
          t('app.strategy.scripts.concept.none.title')
        }}</strong>
        {{ t('app.strategy.scripts.concept.none.body', { market: marketName }) }}
        <template #append>
          <v-btn size="small" variant="outlined" :to="conceptsTo" data-test="scripts-to-concepts">{{
            t('app.strategy.scripts.concept.none.action')
          }}</v-btn>
        </template>
      </v-alert>

      <CEmptyState
        v-if="rail.creators.length === 0"
        class="agency-card"
        data-test="scripts-no-creators"
        title-tag="h3"
        :title="t('app.strategy.scripts.empty.noCreators.title', { market: marketName })"
        :body="t('app.strategy.scripts.empty.noCreators.body')"
      >
        <template #icon>
          <v-icon icon="mdi-account-multiple-plus-outline" size="48" aria-hidden="true" />
        </template>
        <template #action>
          <v-btn color="primary" variant="flat" :to="creatorsTo" data-test="scripts-to-creators">{{
            t('app.strategy.scripts.empty.noCreators.action')
          }}</v-btn>
        </template>
      </CEmptyState>

      <div v-else class="sstep__grid" :class="{ 'sstep__grid--notes': wide }">
        <ScriptsRail
          :rail="rail"
          :market-name="marketName"
          :selected-id="selectedId"
          :archived-count="archivedCount"
          :busy-slot="busySlot"
          :max="max"
          :ai="aiOn"
          :draft-slot="draftSlots[0]?.id ?? null"
          @select="selectScript"
          @draft="openDraft"
          @add="askConcept"
          @archived="archivedOpen = true"
        />

        <div class="sstep__main">
          <div v-if="!wide" class="sstep__notes-btn">
            <v-btn
              ref="notesBtn"
              variant="outlined"
              size="small"
              prepend-icon="mdi-note-text-outline"
              data-test="scripts-notes-open"
              @click="notesSheet = true"
              >{{ t('app.strategy.notes.open', { count: noteCount }) }}</v-btn
            >
            <v-btn
              v-if="selectedId !== null"
              ref="scriptNotesBtn"
              variant="outlined"
              size="small"
              prepend-icon="mdi-note-text-outline"
              data-test="script-notes-open"
              @click="scriptSheet = true"
              >{{ t('app.strategy.scripts.review.notes.open', { count: scriptNoteCount }) }}</v-btn
            >
          </div>
          <AiNewScript
            v-for="c in scope === null ? [] : draftSlots"
            :key="`draft:${c.id}`"
            :scope="scope!"
            :slot-of="c"
            :market-id="market"
            @accepted="onDraftAccepted"
            @back="closeDraft"
          />
          <ScriptHandoffPanel
            v-for="c in scope === null ? [] : briefItems"
            :key="`brief:${c.id}`"
            :creator="c"
            :script-id="selectedId!"
            :scope="scope!"
            :can-manage="canDecide"
            @changed="reload"
          />
          <ScriptEditor
            v-if="selectedId !== null && scope !== null"
            :key="selectedId"
            ref="editorRef"
            :scope="scope"
            :script-id="selectedId"
            :hooks-max="hooksMax"
            :matrix-to="matrixTo"
            :creators-to="creatorsTo"
            :concepts-to="conceptsTo"
            :market-name="marketName"
            @archived="afterRemoved"
            @gone="afterRemoved"
            @reviewed="reload"
          />
          <CEmptyState
            v-else-if="draftSlots.length === 0"
            class="agency-card"
            data-test="scripts-none"
            title-tag="h3"
            :title="t('app.strategy.scripts.empty.noScripts.title')"
            :body="t('app.strategy.scripts.empty.noScripts.body')"
          >
            <template #icon>
              <v-icon icon="mdi-script-text-outline" size="48" aria-hidden="true" />
            </template>
          </CEmptyState>
        </div>

        <div v-if="wide" class="sstep__notes">
          <NotesPanel
            v-if="selectedId !== null"
            ref="scriptPanelRef"
            :key="`script:${selectedId}`"
            v-model:draft="scriptDraft"
            stacked
            step="scripts"
            :market="market"
            :script="selectedId"
            :title="t('app.strategy.scripts.review.notes.title')"
            :expanded="scriptExpanded"
            @expand="scriptExpanded = true"
            @changed="reload"
          />
          <NotesPanel
            ref="panelRef"
            :key="`scripts:${market}`"
            v-model:draft="noteDraft"
            :stacked="selectedId !== null"
            step="scripts"
            :market="market"
            :expanded="expanded"
            @expand="expanded = true"
            @changed="reload"
          />
        </div>
      </div>
    </template>

    <NotesSheet
      v-if="wide && expanded"
      v-model="expanded"
      v-model:draft="noteDraft"
      from-panel
      step="scripts"
      :market="market"
      :market-name="marketName"
      @changed="reload"
    />
    <NotesSheet
      v-if="selectedId !== null && (wide ? scriptExpanded : true)"
      v-model="scriptSheetOpen"
      v-model:draft="scriptDraft"
      :from-panel="wide"
      step="scripts"
      :market="market"
      :market-name="marketName"
      :script="selectedId"
      :title="t('app.strategy.scripts.review.notes.title')"
      @changed="reload"
    />
    <NotesSheet
      v-if="!wide"
      v-model="notesSheet"
      v-model:draft="noteDraft"
      step="scripts"
      :market="market"
      :market-name="marketName"
      @changed="reload"
    />

    <ScriptConceptDialog
      v-if="scope !== null && addFor !== null"
      v-model="addOpen"
      :scope="scope"
      :market="market"
      :market-name="marketName"
      :persona="addFor.persona?.id ?? null"
      :current="null"
      :title="t('app.strategy.scripts.concept.pick.newTitle', { name: addName })"
      :confirm-label="t('app.strategy.scripts.concept.pick.add')"
      :busy="busySlot !== null"
      :error="addError"
      :concepts-to="conceptsTo"
      @pick="addScript"
    />
    <ArchivedScriptsDialog
      v-if="scope !== null && market !== ''"
      v-model="archivedOpen"
      :scope="scope"
      :market="market"
      :market-name="marketName"
      :can-purge="canDecide"
      :max="max"
      @changed="reload"
    />
    <ScriptLanguagesDialog
      v-if="scope !== null && market !== ''"
      v-model="languagesOpen"
      :scope="scope"
      :market="market"
      :market-name="marketName"
      :current="languages"
      :before-save="saveBeforeLanguages"
      @saved="onLanguagesSaved"
    />
    <ScriptsLeaveDialog
      :model-value="leaveOpen"
      :busy="leaveBusy"
      @stay="settle(false)"
      @retry="leaveRetry"
      @leave="settle(true)"
    />
  </section>
</template>

<style scoped>
.scripts-no-concepts__title {
  display: block;
}
.sstep {
  display: flex;
  flex-direction: column;
  gap: 16px;
  min-width: 0;
}
.sstep__langs {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  font-size: 13px;
}
.sstep__langs-label {
  color: rgb(var(--v-theme-on-surface-variant));
}
.sstep__langs-list {
  font-weight: 600;
  color: rgb(var(--v-theme-on-surface));
}
.sstep__grid {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 24px;
  align-items: start;
}
@media (min-width: 1100px) {
  .sstep__grid {
    grid-template-columns: 240px minmax(0, 1fr);
  }
  .sstep__grid--notes {
    grid-template-columns: 240px minmax(0, 1fr) 300px;
  }
}
.sstep__main,
.sstep__notes {
  min-width: 0;
}
.sstep__main {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.sstep__notes {
  align-self: stretch;
  display: flex;
  flex-direction: column;
  gap: 16px;
}
.sstep__notes-btn {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 8px;
}
</style>
