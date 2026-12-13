<script setup lang="ts">
/**
 * PL-9.1 — "AI limits" (ruling Q2): the platform's amount per month, the default per agency, one agency's own amount, and the most one
 * draft may cost. Each is set with a reason. No amount stands in the code: the plan's figures appear only as the greyed example in an
 * empty field and are never sent. With nothing set the page says that no AI run is possible.
 *
 * No Figma frame exists for this page; it follows the admin app's own pages (feature flags, push deliveries).
 */

import {
  ApiError,
  formatCurrency,
  formatDateTime,
  type AiLimitScope,
  type AiLimitsEnvelope,
  type AiLimitsResource,
} from '@catalyst/api-client'
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { adminAgenciesApi } from '@/modules/agencies/api/agencies.api'

import { toCents, toTyped } from '../amount'
import { adminAiLimitsApi } from '../api/ai-limits.api'

type ShownScope = 'platform' | 'agency_default' | 'run'
interface Target {
  scope: AiLimitScope
  agency: { id: string; name: string } | null
  remove: boolean
}

const P = 'admin.aiLimits'
const MIN_REASON = 10
/** Examples in an empty field (plan, ruling Q2). Never a value. */
const EXAMPLE: Record<AiLimitScope, string> = {
  platform: '250',
  agency_default: '50',
  agency: '50',
  run: '0.50',
}
const SCOPES: ShownScope[] = ['platform', 'agency_default', 'run']
const NOT_READY = ['off', 'no_key', 'no_model', 'model_price_unknown', 'production_route_open']

const { t, locale } = useI18n()

const data = ref<AiLimitsResource | null>(null)
const state = ref<'loading' | 'ready' | 'off' | 'failed'>('loading')

const money = (cents: number): string => formatCurrency(cents, 'USD', locale.value)
const amount = (cents: number | null): string =>
  cents === null ? t(`${P}.limits.not_set`) : money(cents)

const limitOf = computed<Record<ShownScope, number | null>>(() => ({
  platform: data.value?.limits.platform_cents ?? null,
  agency_default: data.value?.limits.agency_default_cents ?? null,
  run: data.value?.limits.run_cents ?? null,
}))
const someOwn = computed(() => data.value?.agencies.some((a) => a.own_cents !== null) ?? false)
/** Without these no run can start anywhere. The default is one of them only while no agency has an amount of its own. */
const missing = computed(() =>
  SCOPES.filter((s) => limitOf.value[s] === null && !(s === 'agency_default' && someOwn.value)),
)
const onlyOwn = computed(() => missing.value.length === 0 && limitOf.value.agency_default === null)
const notReady = computed(() => {
  const why = data.value?.provider.not_ready ?? null
  return why === null ? null : t(`${P}.not_ready.${NOT_READY.includes(why) ? why : 'other'}`)
})
const service = computed(() => {
  const p = data.value?.provider
  if (p === undefined) return ''
  const name = ['anthropic', 'fake'].includes(p.name) ? p.name : 'off'
  return t(`${P}.provider.${name}`, { model: p.model ?? '' })
})

async function load(): Promise<void> {
  state.value = 'loading'
  try {
    data.value = (await adminAiLimitsApi.show()).data
    state.value = 'ready'
  } catch (error) {
    state.value = error instanceof ApiError && error.status === 404 ? 'off' : 'failed'
  }
}
onMounted(() => void load())

// ── the form ────────────────────────────────────────────────────────────────────────────────────────
const open = ref(false)
const target = ref<Target | null>(null)
const typed = ref('')
const reason = ref('')
const picked = ref<{ id: string; name: string } | null>(null)
const pending = ref(false)
const failed = ref(false)
const saved = ref(false)

const cents = computed(() => toCents(typed.value))
const amountErrors = computed(() =>
  typed.value.trim() !== '' && cents.value === null ? [t(`${P}.dialog.amount_error`)] : [],
)
const needsAgency = computed(() => target.value?.scope === 'agency' && target.value.agency === null)
const ready = computed(() => {
  const x = target.value
  if (x === null || reason.value.trim().length < MIN_REASON) return false
  return x.remove || (cents.value !== null && (!needsAgency.value || picked.value !== null))
})
const heading = computed(() => {
  const x = target.value
  if (x === null) return ''
  if (x.remove) return t(`${P}.dialog.remove_title`, { name: x.agency?.name ?? '' })
  return t(`${P}.limits.${x.scope}`)
})

function ask(next: Target, now: number | null = null): void {
  target.value = next
  typed.value = now === null ? '' : toTyped(now)
  reason.value = ''
  picked.value = null
  failed.value = false
  open.value = true
}

async function save(): Promise<void> {
  const x = target.value
  if (x === null || !ready.value || pending.value) return
  pending.value = true
  failed.value = false
  try {
    const agency = x.agency ?? picked.value
    const why = reason.value.trim()
    let answer: AiLimitsEnvelope
    if (x.remove) {
      answer = await adminAiLimitsApi.removeOwn(agency?.id ?? '', why)
    } else {
      answer = await adminAiLimitsApi.set({
        scope: x.scope,
        ...(x.scope === 'agency' && agency !== null ? { agency: agency.id } : {}),
        amount_cents: cents.value ?? 0,
        reason: why,
      })
    }
    data.value = answer.data
    open.value = false
    saved.value = true
  } catch {
    failed.value = true
  } finally {
    pending.value = false
  }
}

// ── picking an agency: by name, on the server ───────────────────────────────────────────────────────
const search = ref('')
const found = ref<Array<{ id: string; name: string }>>([])
const searching = ref(false)
let seq = 0
let wait: ReturnType<typeof setTimeout> | undefined

async function findAgencies(text: string): Promise<void> {
  const mine = ++seq
  searching.value = true
  try {
    const res = await adminAgenciesApi.list({ search: text, per_page: 20 })
    if (mine === seq) found.value = res.data.map((a) => ({ id: a.id, name: a.attributes.name }))
  } catch {
    if (mine === seq) found.value = []
  } finally {
    if (mine === seq) searching.value = false
  }
}
watch([open, needsAgency], ([isOpen, needs]) => {
  if (isOpen && needs) void findAgencies('')
})
watch(search, (text) => {
  if (!needsAgency.value || text === picked.value?.name) return
  clearTimeout(wait)
  wait = setTimeout(() => void findAgencies(text.trim()), 250)
})
</script>

<template>
  <section data-testid="admin-ai-limits">
    <header class="mb-4">
      <h1 class="text-h5 ma-0">{{ t(`${P}.title`) }}</h1>
      <p class="text-body-2 text-medium-emphasis">{{ t(`${P}.subtitle`) }}</p>
    </header>

    <v-alert v-if="state === 'off'" type="info" variant="tonal" data-testid="admin-ai-limits-off">
      {{ t(`${P}.off`) }}
    </v-alert>
    <v-alert
      v-else-if="state === 'failed'"
      type="error"
      variant="tonal"
      data-testid="admin-ai-limits-error"
    >
      {{ t(`${P}.load_failed`) }}
    </v-alert>
    <v-progress-linear
      v-else-if="data === null"
      indeterminate
      data-testid="admin-ai-limits-loading"
    />

    <template v-if="state === 'ready' && data !== null">
      <v-alert
        v-if="missing.length > 0"
        type="warning"
        variant="tonal"
        class="mb-4"
        data-testid="admin-ai-limits-none"
      >
        {{
          t(`${P}.none_possible`, {
            missing: missing.map((s) => t(`${P}.limits.${s}`)).join('; '),
          })
        }}
      </v-alert>
      <v-alert
        v-else-if="onlyOwn"
        type="info"
        variant="tonal"
        class="mb-4"
        data-testid="admin-ai-limits-only-own"
      >
        {{ t(`${P}.default_missing`) }}
      </v-alert>
      <v-alert
        v-if="notReady !== null"
        type="warning"
        variant="tonal"
        class="mb-4"
        data-testid="admin-ai-limits-not-ready"
      >
        {{ notReady }}
      </v-alert>

      <v-card variant="outlined" class="mb-6">
        <v-card-text class="d-flex flex-wrap ga-10">
          <div data-testid="admin-ai-limits-used">
            <div class="text-caption text-medium-emphasis">{{ t(`${P}.used.title`) }}</div>
            <div class="text-h6">
              {{
                data.limits.platform_cents === null
                  ? money(data.used_cents)
                  : t(`${P}.used.of`, {
                      used: money(data.used_cents),
                      limit: money(data.limits.platform_cents),
                    })
              }}
            </div>
            <div class="text-caption text-medium-emphasis">
              {{ t(`${P}.used.month`, { month: data.month }) }}
            </div>
          </div>
          <div data-testid="admin-ai-limits-service">
            <div class="text-caption text-medium-emphasis">{{ t(`${P}.provider.label`) }}</div>
            <div class="text-body-1">{{ service }}</div>
          </div>
        </v-card-text>
      </v-card>

      <h2 class="text-h6 mb-2">{{ t(`${P}.limits.title`) }}</h2>
      <v-card variant="outlined" class="mb-6">
        <v-list lines="two">
          <v-list-item
            v-for="scope in SCOPES"
            :key="scope"
            :data-testid="`admin-ai-limit-${scope}`"
          >
            <v-list-item-title>{{ t(`${P}.limits.${scope}`) }}</v-list-item-title>
            <v-list-item-subtitle>{{ t(`${P}.limits.${scope}_help`) }}</v-list-item-subtitle>
            <template #append>
              <span
                class="text-body-1 mr-4"
                :class="{ 'text-medium-emphasis': limitOf[scope] === null }"
                :data-testid="`admin-ai-limit-amount-${scope}`"
              >
                {{ amount(limitOf[scope]) }}
              </span>
              <v-btn
                variant="outlined"
                size="small"
                :data-testid="`admin-ai-limit-change-${scope}`"
                @click="ask({ scope, agency: null, remove: false }, limitOf[scope])"
              >
                {{ limitOf[scope] === null ? t(`${P}.limits.set`) : t(`${P}.limits.change`) }}
              </v-btn>
            </template>
          </v-list-item>
        </v-list>
      </v-card>

      <div class="d-flex align-center justify-space-between flex-wrap ga-2 mb-2">
        <div>
          <h2 class="text-h6">{{ t(`${P}.agencies.title`) }}</h2>
          <p class="text-body-2 text-medium-emphasis ma-0">{{ t(`${P}.agencies.help`) }}</p>
        </div>
        <v-btn
          variant="outlined"
          size="small"
          data-testid="admin-ai-limit-add-agency"
          @click="ask({ scope: 'agency', agency: null, remove: false })"
        >
          {{ t(`${P}.agencies.add`) }}
        </v-btn>
      </div>
      <v-card variant="outlined" class="mb-6">
        <v-card-text v-if="data.agencies.length === 0" data-testid="admin-ai-limits-no-agency">
          {{ t(`${P}.agencies.empty`) }}
        </v-card-text>
        <v-table v-else density="comfortable">
          <thead>
            <tr>
              <th>{{ t(`${P}.agencies.agency`) }}</th>
              <th class="text-end">{{ t(`${P}.agencies.own`) }}</th>
              <th class="text-end">{{ t(`${P}.agencies.used`) }}</th>
              <th />
            </tr>
          </thead>
          <tbody>
            <tr v-for="a in data.agencies" :key="a.id" data-testid="admin-ai-limit-agency">
              <td>{{ a.name }}</td>
              <td class="text-end" data-testid="admin-ai-limit-agency-own">
                {{ a.own_cents === null ? t(`${P}.agencies.follows_default`) : money(a.own_cents) }}
              </td>
              <td class="text-end" data-testid="admin-ai-limit-agency-used">
                {{ money(a.used_cents) }}
              </td>
              <td class="text-end">
                <v-btn
                  variant="text"
                  size="small"
                  data-testid="admin-ai-limit-agency-change"
                  @click="
                    ask(
                      { scope: 'agency', agency: { id: a.id, name: a.name }, remove: false },
                      a.own_cents,
                    )
                  "
                >
                  {{ a.own_cents === null ? t(`${P}.limits.set`) : t(`${P}.limits.change`) }}
                </v-btn>
                <v-btn
                  v-if="a.own_cents !== null"
                  variant="text"
                  size="small"
                  data-testid="admin-ai-limit-agency-remove"
                  @click="
                    ask({ scope: 'agency', agency: { id: a.id, name: a.name }, remove: true })
                  "
                >
                  {{ t(`${P}.agencies.remove`) }}
                </v-btn>
              </td>
            </tr>
          </tbody>
        </v-table>
      </v-card>

      <h2 class="text-h6">{{ t(`${P}.changes.title`) }}</h2>
      <p class="text-body-2 text-medium-emphasis mb-2">{{ t(`${P}.changes.help`) }}</p>
      <v-card variant="outlined">
        <v-card-text v-if="data.changes.length === 0" data-testid="admin-ai-limits-no-change">
          {{ t(`${P}.changes.empty`) }}
        </v-card-text>
        <v-table v-else density="comfortable">
          <thead>
            <tr>
              <th>{{ t(`${P}.changes.when`) }}</th>
              <th>{{ t(`${P}.changes.who`) }}</th>
              <th>{{ t(`${P}.changes.what`) }}</th>
              <th class="text-end">{{ t(`${P}.changes.before`) }}</th>
              <th class="text-end">{{ t(`${P}.changes.after`) }}</th>
              <th>{{ t(`${P}.changes.reason`) }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="c in data.changes" :key="c.id" data-testid="admin-ai-limit-change">
              <td class="text-no-wrap">{{ formatDateTime(c.changed_at, locale) }}</td>
              <td>{{ c.changed_by ?? '—' }}</td>
              <td>
                {{ t(`${P}.limits.${c.scope}`) }}
                <div v-if="c.agency !== null" class="text-caption text-medium-emphasis">
                  {{ c.agency }}
                </div>
              </td>
              <td class="text-end">{{ amount(c.old_cents) }}</td>
              <td class="text-end">
                {{ c.new_cents === null ? t(`${P}.changes.removed`) : money(c.new_cents) }}
              </td>
              <td class="ai-limits-reason">{{ c.reason }}</td>
            </tr>
          </tbody>
        </v-table>
      </v-card>
    </template>

    <v-dialog v-model="open" max-width="520">
      <v-card v-if="target" data-testid="admin-ai-limit-dialog">
        <v-card-title class="text-wrap">{{ heading }}</v-card-title>
        <v-card-text>
          <p v-if="target.remove" class="text-body-2 mb-4">{{ t(`${P}.dialog.remove_text`) }}</p>
          <p v-else-if="target.agency !== null" class="text-body-2 mb-4">
            {{ target.agency.name }}
          </p>
          <v-autocomplete
            v-if="needsAgency"
            v-model="picked"
            v-model:search="search"
            :items="found"
            :loading="searching"
            item-title="name"
            return-object
            no-filter
            autocomplete="off"
            variant="outlined"
            :label="t(`${P}.dialog.agency`)"
            :placeholder="t(`${P}.dialog.agency_placeholder`)"
            :no-data-text="t(`${P}.dialog.no_agencies`)"
            data-testid="admin-ai-limit-agency-pick"
          />
          <v-text-field
            v-if="!target.remove"
            v-model="typed"
            inputmode="decimal"
            autocomplete="off"
            variant="outlined"
            prefix="$"
            persistent-placeholder
            persistent-hint
            :placeholder="EXAMPLE[target.scope]"
            :label="t(`${P}.dialog.amount`)"
            :hint="t(`${P}.dialog.amount_hint`)"
            :error-messages="amountErrors"
            class="mb-4"
            data-testid="admin-ai-limit-amount"
          />
          <v-textarea
            v-model="reason"
            rows="3"
            variant="outlined"
            maxlength="2000"
            persistent-hint
            :label="t(`${P}.dialog.reason`)"
            :hint="t(`${P}.dialog.reason_hint`, { count: MIN_REASON })"
            data-testid="admin-ai-limit-reason"
          />
          <v-alert
            v-if="failed"
            type="error"
            variant="tonal"
            class="mt-4"
            data-testid="admin-ai-limit-save-failed"
          >
            {{ t(`${P}.save_failed`) }}
          </v-alert>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" :disabled="pending" @click="open = false">
            {{ t(`${P}.dialog.cancel`) }}
          </v-btn>
          <v-btn
            color="primary"
            variant="flat"
            :disabled="!ready || pending"
            :loading="pending"
            data-testid="admin-ai-limit-save"
            @click="save"
          >
            {{ target.remove ? t(`${P}.dialog.remove`) : t(`${P}.dialog.save`) }}
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-snackbar v-model="saved" color="success" data-testid="admin-ai-limits-saved">
      {{ t(`${P}.saved`) }}
    </v-snackbar>
  </section>
</template>

<style scoped>
.ai-limits-reason {
  max-width: 360px;
  overflow-wrap: anywhere;
  white-space: pre-wrap;
}
</style>
