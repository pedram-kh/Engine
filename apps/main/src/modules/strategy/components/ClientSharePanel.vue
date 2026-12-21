<script setup lang="ts">
/**
 * PL-4.2 — "Share with client": a side sheet on the wave workspace. Per market a switch per section (USPs once for the wave),
 * a tick per creator and per concept, the seen record, and "Notify client". Admin and manager change things; any other agency
 * role reads the same sheet with every control off. The body is mounted only while the sheet is open, so each open starts from
 * a fresh read and a quick close and reopen leaves nothing behind (a late answer of an earlier open is dropped).
 *
 * No design frame exists for this sheet; it is built from the agency's own sheet, switch, checkbox and dialog styles.
 */
import { ApiError, formatDateTime } from '@catalyst/api-client'
import type { ScriptRailScript } from '@catalyst/api-client'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { clientAccessApi } from '@/modules/brands/api/clientAccess.api'
import {
  MARKET_SECTIONS,
  clientShareApi,
  type MarketSection,
  type ShareMarket,
  type ShareSeen,
  type ShareState,
} from '../api/clientShare.api'
import { strategyApi, type WaveScope } from '../api/strategy.api'
import { scriptHint, seenSummary } from '../clientShareLogic'

const props = defineProps<{
  modelValue: boolean
  scope: WaveScope
  waveName: string
  /** Admin or manager. */
  canManage: boolean
}>()
const emit = defineEmits<{ 'update:modelValue': [value: boolean] }>()
const { t, locale } = useI18n()

interface Extras {
  creators: Record<string, { name: string; scripts: ScriptRailScript[] }>
  concepts: Record<string, string>
}

const state = ref<ShareState | null>(null)
const extras = ref<Record<string, Extras>>({})
const people = ref<{ total: number; recipients: number }>({ total: 0, recipients: 0 })
const loading = ref(false)
const failed = ref(false)
const busy = ref<string | null>(null)
const problem = ref<string | null>(null)
let generation = 0
// Declared before `load` runs: the open watcher below calls it during setup.
const notifyState = ref<'idle' | 'sending' | 'sent'>('idle')
const notifyMessage = ref<string | null>(null)
const sentCount = ref(0)

async function load(): Promise<void> {
  const mine = ++generation
  loading.value = true
  failed.value = false
  problem.value = null
  state.value = null
  extras.value = {}
  notifyState.value = 'idle'
  notifyMessage.value = null
  try {
    const res = await clientShareApi.state(props.scope)
    if (mine !== generation) return
    state.value = res.data
    loading.value = false
    const [access, ...perMarket] = await Promise.allSettled([
      clientAccessApi.list(props.scope.agencyId, props.scope.brandId),
      ...res.data.markets.map((m) => loadExtras(m.id)),
    ])
    if (mine !== generation) return
    if (access.status === 'fulfilled') {
      const live = access.value.data.filter((p) => p.attributes.status !== 'removed')
      people.value = { total: live.length, recipients: live.length }
    }
    const next: Record<string, Extras> = {}
    res.data.markets.forEach((m, i) => {
      const r = perMarket[i]
      if (r?.status === 'fulfilled') next[m.id] = r.value as Extras
    })
    extras.value = next
  } catch {
    if (mine !== generation) return
    failed.value = true
    loading.value = false
  }
}

/** Creator names, script versions and concept titles come from the agency's own endpoints; the sharing state holds ids only. */
async function loadExtras(market: string): Promise<Extras> {
  const [scripts, concepts] = await Promise.all([
    strategyApi.scripts(props.scope, market).catch(() => null),
    strategyApi.listConcepts(props.scope, market).catch(() => null),
  ])
  const out: Extras = { creators: {}, concepts: {} }
  for (const c of scripts?.data.rail?.creators ?? []) {
    out.creators[c.id] = {
      name: c.creator.is_erased ? '' : (c.creator.display_name ?? ''),
      scripts: c.scripts,
    }
  }
  for (const c of concepts?.data ?? []) out.concepts[c.id] = c.attributes.title
  return out
}

watch(
  () => props.modelValue,
  (open) => {
    if (open) void load()
    else generation++
  },
  { immediate: true },
)

/**
 * Escape closes the sheet, unless a question stands on top of it (then only that one closes). The sheet is a dialog too, so ONE open dialog
 * is the sheet itself. The dialog library closes on Escape as well, but not in the instant it opens: it waits for a timer (tech-debt 193).
 */
function onKey(e: KeyboardEvent): void {
  if (e.key !== 'Escape' || e.defaultPrevented) return
  if (document.querySelectorAll('.v-dialog.v-overlay--active').length > 1) return
  emit('update:modelValue', false)
}
watch(
  () => props.modelValue,
  (open) => {
    if (open) document.addEventListener('keydown', onKey)
    else document.removeEventListener('keydown', onKey)
  },
  { immediate: true },
)
onBeforeUnmount(() => {
  generation++
  document.removeEventListener('keydown', onKey)
})

function messageFor(err: unknown): string {
  if (err instanceof ApiError && err.code === 'portal.scripts_need_creators')
    return t('app.clientShare.errors.scriptsNeedCreators')
  return t('app.clientShare.errors.saveFailed')
}

async function change(key: string, call: () => Promise<{ data: ShareState }>): Promise<void> {
  if (!props.canManage || busy.value !== null) return
  busy.value = key
  problem.value = null
  try {
    state.value = (await call()).data
  } catch (err) {
    problem.value = messageFor(err)
  } finally {
    busy.value = null
  }
}

const confirmCreatorsOff = ref<ShareMarket | null>(null)

function toggleSection(m: ShareMarket | null, section: 'usps' | MarketSection, on: boolean): void {
  if (m !== null && section === 'creators' && !on && m.sections.scripts) {
    confirmCreatorsOff.value = m
    return
  }
  void change(`${m?.id ?? 'wave'}:${section}`, () =>
    clientShareApi.setSection(props.scope, section, m?.id ?? null, on),
  )
}
function confirmOff(): void {
  const m = confirmCreatorsOff.value
  confirmCreatorsOff.value = null
  if (m !== null)
    toggleSection({ ...m, sections: { ...m.sections, scripts: false } }, 'creators', false)
}

const sectionsList = computed(() => MARKET_SECTIONS)

function nameOfCreator(m: ShareMarket, id: string): string {
  return extras.value[m.id]?.creators[id]?.name ?? ''
}
function scriptsOfCreator(m: ShareMarket, id: string): ScriptRailScript[] {
  return extras.value[m.id]?.creators[id]?.scripts ?? []
}
function titleOfConcept(m: ShareMarket, id: string): string {
  return extras.value[m.id]?.concepts[id] ?? ''
}
function hintText(s: ScriptRailScript): string {
  const h = scriptHint(s)
  if (h.kind === 'notSent') return t('app.clientShare.hint.notSent', { number: h.number })
  if (h.kind === 'edited')
    return t('app.clientShare.hint.edited', { number: h.number, version: h.version })
  return t('app.clientShare.hint.sent', { number: h.number, version: h.version })
}
function shown(list: { put_forward: boolean }[]): number {
  return list.filter((x) => x.put_forward).length
}
function when(iso: string): string {
  return formatDateTime(iso, locale.value)
}
function seenLine(rows: ShareSeen[]): string {
  const s = seenSummary(rows)
  if (s.last === null) return t('app.clientShare.seen.none')
  return t('app.clientShare.seen.summary', {
    opened: s.opened,
    people: Math.max(people.value.total, s.opened),
    last: when(s.last),
  })
}

// "Notify client"
const confirmNotify = ref(false)

const anythingShared = computed(
  () =>
    state.value !== null &&
    (state.value.usps ||
      state.value.markets.some((m) => MARKET_SECTIONS.some((s) => m.sections[s]))),
)

async function sendNotify(): Promise<void> {
  confirmNotify.value = false
  notifyState.value = 'sending'
  notifyMessage.value = null
  try {
    const res = await clientShareApi.notify(props.scope)
    sentCount.value = res.data.recipients
    notifyState.value = 'sent'
  } catch (err) {
    notifyState.value = 'idle'
    const code = err instanceof ApiError ? err.code : ''
    notifyMessage.value =
      code === 'portal.notify_too_often'
        ? t('app.clientShare.notify.tooOften')
        : code === 'portal.no_recipients'
          ? t('app.clientShare.notify.nobody')
          : code === 'portal.nothing_shared'
            ? t('app.clientShare.notify.nothingShared')
            : t('app.clientShare.notify.failed')
  }
}
</script>

<template>
  <!-- An overlay with a dimmed background (never a layout drawer): the page behind keeps its layout. Escape and the scrim close it,
       the focus goes back to the button that opened it, and the head stays in view while the body scrolls. -->
  <v-dialog
    :model-value="modelValue"
    scrim
    transition="dialog-right-transition"
    content-class="client-share-dialog"
    data-test="client-share-sheet"
    @update:model-value="(v: boolean) => emit('update:modelValue', v)"
  >
    <div v-if="modelValue" class="client-share__body">
      <header class="client-share__head">
        <h3 class="client-share__title" data-test="client-share-title">
          {{ t('app.clientShare.title') }}
        </h3>
        <v-btn
          icon="mdi-close"
          variant="text"
          size="small"
          :aria-label="t('app.clientShare.close')"
          data-test="client-share-close"
          @click="emit('update:modelValue', false)"
        />
      </header>

      <v-skeleton-loader v-if="loading" type="article" data-test="client-share-loading" />
      <v-alert v-else-if="failed" type="error" variant="tonal" data-test="client-share-error">
        {{ t('app.clientShare.errors.loadFailed') }}
      </v-alert>
      <template v-else-if="state">
        <p v-if="!canManage" class="client-share__note" data-test="client-share-readonly">
          {{ t('app.clientShare.readOnly') }}
        </p>
        <p class="client-share__note" data-test="client-share-wave-name">
          {{ t('app.clientShare.waveName', { name: waveName }) }}
        </p>
        <p class="client-share__note">{{ t('app.clientShare.creatorLine') }}</p>
        <p class="client-share__note">{{ t('app.clientShare.scriptsReminder') }}</p>
        <p class="client-share__note">{{ t('app.clientShare.offNote') }}</p>
        <v-alert
          v-if="problem"
          type="error"
          variant="tonal"
          density="compact"
          class="mb-3"
          data-test="client-share-problem"
        >
          {{ problem }}
        </v-alert>

        <section class="client-share__group" data-test="client-share-wave">
          <h4 class="client-share__group-title">{{ t('app.clientShare.forWave') }}</h4>
          <div class="client-share__row">
            <v-switch
              :model-value="state.usps"
              :label="t('app.clientShare.sections.usps')"
              :disabled="!canManage || busy !== null"
              :loading="busy === 'wave:usps'"
              density="compact"
              hide-details
              color="primary"
              data-test="share-switch-usps"
              @update:model-value="(v) => toggleSection(null, 'usps', v === true)"
            />
            <p class="client-share__seen" data-test="share-seen-usps">
              {{ seenLine(state.usps_seen) }}
            </p>
            <details v-if="state.usps_seen.length" class="client-share__who">
              <summary>{{ t('app.clientShare.seen.who') }}</summary>
              <ul>
                <li v-for="r in state.usps_seen" :key="`${r.person}-${r.first_seen_at}`">
                  {{
                    t('app.clientShare.seen.person', {
                      name: r.name ?? '',
                      first: when(r.first_seen_at),
                      last: when(r.last_seen_at),
                    })
                  }}
                </li>
              </ul>
            </details>
          </div>
        </section>

        <section
          v-for="m in state.markets"
          :key="m.id"
          class="client-share__group"
          :data-test="`client-share-market-${m.code}`"
        >
          <h4 class="client-share__group-title">{{ m.name }}</h4>
          <div v-for="s in sectionsList" :key="s" class="client-share__row">
            <v-switch
              :model-value="m.sections[s]"
              :label="t(`app.clientShare.sections.${s}`)"
              :disabled="!canManage || busy !== null || (s === 'scripts' && !m.sections.creators)"
              :loading="busy === `${m.id}:${s}`"
              density="compact"
              hide-details
              color="primary"
              :data-test="`share-switch-${m.code}-${s}`"
              @update:model-value="(v) => toggleSection(m, s, v === true)"
            />
            <p
              v-if="s === 'scripts' && !m.sections.creators"
              class="client-share__seen"
              :data-test="`share-scripts-need-${m.code}`"
            >
              {{ t('app.clientShare.scriptsNeedCreators') }}
            </p>
            <p class="client-share__seen" :data-test="`share-seen-${m.code}-${s}`">
              {{ seenLine(m.seen[s]) }}
            </p>
            <details v-if="m.seen[s].length" class="client-share__who">
              <summary>{{ t('app.clientShare.seen.who') }}</summary>
              <ul>
                <li v-for="r in m.seen[s]" :key="`${r.person}-${r.first_seen_at}`">
                  {{
                    t('app.clientShare.seen.person', {
                      name: r.name ?? '',
                      first: when(r.first_seen_at),
                      last: when(r.last_seen_at),
                    })
                  }}
                </li>
              </ul>
            </details>

            <div
              v-if="s === 'concepts' && m.concepts.length"
              class="client-share__ticks"
              :data-test="`share-concepts-${m.code}`"
            >
              <p class="client-share__count" :data-test="`share-concepts-count-${m.code}`">
                {{
                  t('app.clientShare.conceptsCount', {
                    shown: shown(m.concepts),
                    total: m.concepts.length,
                  })
                }}
              </p>
              <v-checkbox
                v-for="c in m.concepts"
                :key="c.id"
                :model-value="c.put_forward"
                :label="`${c.number}. ${titleOfConcept(m, c.id)}`"
                :disabled="!canManage || busy !== null"
                density="compact"
                hide-details
                :data-test="`share-concept-${c.id}`"
                @update:model-value="
                  (v) =>
                    change(`c:${c.id}`, () => clientShareApi.putConcept(scope, c.id, v === true))
                "
              />
            </div>

            <div
              v-if="s === 'creators' && m.creators.length"
              class="client-share__ticks"
              :data-test="`share-creators-${m.code}`"
            >
              <p class="client-share__count" :data-test="`share-creators-count-${m.code}`">
                {{
                  t('app.clientShare.creatorsCount', {
                    shown: shown(m.creators),
                    total: m.creators.length,
                  })
                }}
              </p>
              <div v-for="c in m.creators" :key="c.id" class="client-share__creator">
                <v-checkbox
                  :model-value="c.put_forward"
                  :label="`${c.slot_code} ${nameOfCreator(m, c.id)}`.trim()"
                  :disabled="!canManage || busy !== null"
                  density="compact"
                  hide-details
                  :data-test="`share-creator-${c.id}`"
                  @update:model-value="
                    (v) =>
                      change(`s:${c.id}`, () => clientShareApi.putCreator(scope, c.id, v === true))
                  "
                />
                <ul class="client-share__hints">
                  <li
                    v-for="sc in scriptsOfCreator(m, c.id)"
                    :key="sc.id"
                    :data-test="`share-script-hint-${sc.id}`"
                  >
                    {{ hintText(sc) }}
                  </li>
                </ul>
              </div>
            </div>
          </div>
        </section>

        <section v-if="canManage" class="client-share__group" data-test="client-share-notify">
          <h4 class="client-share__group-title">{{ t('app.clientShare.notify.title') }}</h4>
          <p class="client-share__note">
            {{ t('app.clientShare.notify.people', { count: people.recipients }) }}
          </p>
          <p class="client-share__note">{{ t('app.clientShare.notify.limit') }}</p>
          <v-btn
            variant="flat"
            color="primary"
            :disabled="!anythingShared || people.recipients === 0 || notifyState !== 'idle'"
            :loading="notifyState === 'sending'"
            prepend-icon="mdi-email-fast-outline"
            data-test="share-notify-btn"
            @click="confirmNotify = true"
          >
            {{
              notifyState === 'sent'
                ? t('app.clientShare.notify.sent')
                : t('app.clientShare.notify.button')
            }}
          </v-btn>
          <p
            v-if="notifyState === 'sent'"
            class="client-share__note"
            role="status"
            data-test="share-notify-sent"
          >
            {{ t('app.clientShare.notify.sentTo', { count: sentCount }) }}
          </p>
          <p
            v-if="notifyMessage"
            class="client-share__note client-share__note--error"
            role="alert"
            data-test="share-notify-error"
          >
            {{ notifyMessage }}
          </p>
          <p v-if="!anythingShared" class="client-share__note">
            {{ t('app.clientShare.notify.nothingShared') }}
          </p>
        </section>
      </template>
    </div>

    <v-dialog
      :model-value="confirmNotify"
      max-width="440"
      data-test="share-notify-dialog"
      @update:model-value="confirmNotify = false"
    >
      <v-card>
        <v-card-title class="text-h6 pa-4">{{
          t('app.clientShare.notify.confirmTitle')
        }}</v-card-title>
        <v-card-text data-test="share-notify-confirm-text">
          {{ t('app.clientShare.notify.confirmBody', { count: people.recipients }) }}
        </v-card-text>
        <v-card-actions class="px-4 pb-4">
          <v-spacer />
          <v-btn variant="text" @click="confirmNotify = false">
            {{ t('app.clientShare.cancel') }}
          </v-btn>
          <v-btn
            variant="flat"
            color="primary"
            data-test="share-notify-confirm"
            @click="sendNotify"
          >
            {{ t('app.clientShare.notify.send') }}
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog
      :model-value="confirmCreatorsOff !== null"
      max-width="440"
      data-test="share-creators-off-dialog"
      @update:model-value="confirmCreatorsOff = null"
    >
      <v-card v-if="confirmCreatorsOff">
        <v-card-title class="text-h6 pa-4">{{
          t('app.clientShare.creatorsOff.title')
        }}</v-card-title>
        <v-card-text>
          {{ t('app.clientShare.creatorsOff.body', { market: confirmCreatorsOff.name }) }}
        </v-card-text>
        <v-card-actions class="px-4 pb-4">
          <v-spacer />
          <v-btn variant="text" @click="confirmCreatorsOff = null">
            {{ t('app.clientShare.cancel') }}
          </v-btn>
          <v-btn
            variant="flat"
            color="primary"
            data-test="share-creators-off-confirm"
            @click="confirmOff"
          >
            {{ t('app.clientShare.creatorsOff.confirm') }}
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </v-dialog>
</template>

<style scoped>
.client-share__body {
  height: 100%;
  overflow-y: auto;
  padding: 0 24px 32px;
  background: rgb(var(--v-theme-surface));
}
.client-share__head {
  position: sticky;
  top: 0;
  z-index: 1;
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 20px 0 12px;
  background: rgb(var(--v-theme-surface));
}
.client-share__title {
  font-size: 18px;
  font-weight: 600;
  margin: 0;
}
.client-share__note {
  font-size: 13px;
  line-height: 1.45;
  color: rgb(var(--v-theme-on-surface-variant));
  margin: 0 0 8px;
}
.client-share__note--error {
  color: rgb(var(--v-theme-error));
}
.client-share__group {
  border-top: 1px solid rgb(var(--v-theme-outline-variant, var(--v-theme-on-surface-variant)));
  padding: 14px 0 6px;
}
.client-share__group-title {
  font-size: 14px;
  font-weight: 600;
  margin: 0 0 6px;
}
.client-share__row {
  margin-bottom: 6px;
}
.client-share__seen {
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
  margin: 0 0 2px 46px;
}
.client-share__who {
  font-size: 12px;
  margin: 0 0 4px 46px;
}
.client-share__who ul {
  margin: 4px 0 0;
  padding-left: 18px;
}
.client-share__ticks {
  margin: 4px 0 8px 46px;
}
.client-share__count {
  font-size: 12px;
  font-weight: 600;
  margin: 0 0 2px;
}
.client-share__hints {
  list-style: none;
  margin: 0 0 4px 38px;
  padding: 0;
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
</style>

<style>
/* The sheet: a full-height panel on the right (a full-width sheet on a phone). Not scoped: Vuetify teleports the dialog. */
.v-dialog > .v-overlay__content.client-share-dialog {
  position: fixed;
  top: 0;
  right: 0;
  bottom: 0;
  left: auto;
  width: 520px;
  max-width: 100vw;
  max-height: 100vh;
  margin: 0;
  align-self: stretch;
  border-radius: 0;
  box-shadow: -8px 0 32px rgb(var(--v-theme-shadow, var(--v-theme-on-background)) / 0.35);
}
@media (max-width: 599px) {
  .v-dialog > .v-overlay__content.client-share-dialog {
    width: 100vw;
  }
}
</style>
