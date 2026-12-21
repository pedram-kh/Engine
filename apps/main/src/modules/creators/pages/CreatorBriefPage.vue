<script setup lang="ts">
/**
 * PL-6.2 — the brief the agency sent, on the creator web and in the Capacitor app (the same page). Reached from the "Your brief is
 * ready" notification, from "Open your brief" on a Confirmed assignment, or by the route `/creator/assignments/:ulid/brief`.
 *
 * It shows what the agency sent and nothing else: the notes for creators, the three dates (in the creator's own time zone), and each
 * script as sent (see CreatorBriefScript). A version she has not opened yet carries an "updated" mark, and the scripts that changed
 * carry one each. She can Acknowledge (one tap, undone by nothing) or Decline (a reason is required and a second step confirms: she
 * is taken off the job and the agency is told). Opening the page is what the agency sees as "viewed".
 *
 * It follows the agency while it is open (staging walk B10): a clip approved or asked again, or a brief changed, shows when the notice arrives,
 * when the app comes back to the front, or on a pull down; never while something is being sent, and words being typed stay.
 *
 * With the hand-off flag off the page does not exist: it sends the creator back to the assignment WITHOUT asking the server, and
 * the server answers 404 on every route anyway. No contract, no payment and no draft appear here.
 */
import {
  ApiError,
  formatDateTime,
  type CreatorBrief,
  type FootageState,
} from '@catalyst/api-client'
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { VBottomSheet } from 'vuetify/components/VBottomSheet'
import { VDialog } from 'vuetify/components/VDialog'

import { useNativeLook } from '@/composables/useNativeLook'
import { useAuthStore } from '@/modules/auth/stores/useAuthStore'
import { briefDay } from '../briefLogic'
import { BRIEF_REASON_MAX, creatorBriefApi } from '../briefs.api'
import CreatorBriefScript from '../components/CreatorBriefScript.vue'
import CreatorFootageSection from '../components/CreatorFootageSection.vue'
import PullToRefresh from '../components/PullToRefresh.vue'
import { useLiveRefresh } from '../composables/useLiveRefresh'
import { declineAllowed } from '../footage/footageLogic'

const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const isNative = useNativeLook()

const ulid = computed(() => String(route.params.ulid ?? ''))
const on = computed(() => auth.user?.attributes.features?.handoff === true)

const brief = ref<CreatorBrief | null>(null)
const loading = ref(true)
const failed = ref<'not_found' | 'generic' | null>(null)
const acting = ref(false)
const actionError = ref<string | null>(null)
// PL-6.3: once the footage is submitted she can no longer decline, so the button is not drawn.
const footageState = ref<FootageState | null>(null)
// If the footage cannot be read at all the button stays (the server refuses a decline after a submit anyway, in plain words).
const footageUnknown = ref(false)
const mayDecline = computed(() => footageUnknown.value || declineAllowed(footageState.value))

const declined = computed(() => brief.value?.declined_at != null)
const acknowledged = computed(() => brief.value?.acknowledged_at != null)

async function load(): Promise<void> {
  loading.value = true
  failed.value = null
  try {
    brief.value = (await creatorBriefApi.show(ulid.value)).data
  } catch (err) {
    brief.value = null
    failed.value = err instanceof ApiError && err.status === 404 ? 'not_found' : 'generic'
  } finally {
    loading.value = false
  }
}

const footageSection = ref<InstanceType<typeof CreatorFootageSection> | null>(null)
const sending = computed(() => acting.value || footageSection.value?.working === true)

/**
 * Reading the brief marks its version as seen, so the second read of the SAME version no longer says "updated": keep the marks she is
 * looking at, and take the rest.
 */
async function readBriefAgain(): Promise<void> {
  const mine = ulid.value
  const got = (await creatorBriefApi.show(mine)).data
  const was = brief.value
  if (mine !== ulid.value || was === null || acting.value) return
  brief.value =
    got.version === was.version ? { ...got, updated: was.updated, scripts: was.scripts } : got
}
const { refresh } = useLiveRefresh(async () => {
  if (!on.value || brief.value === null || sending.value) return
  await Promise.all([
    declineOpen.value ? Promise.resolve() : readBriefAgain(),
    footageSection.value?.refresh() ?? Promise.resolve(),
  ])
})

function backToAssignment(): void {
  void router.replace({ name: 'creator.assignment.detail', params: { ulid: ulid.value } })
}

onMounted(() => {
  // Flag off: no request at all, the page is simply not there.
  if (!on.value) {
    backToAssignment()
    return
  }
  void load()
})
watch(ulid, () => {
  if (on.value) void load()
})

function plain(err: unknown): string {
  if (err instanceof ApiError && err.code === 'handoff.declined')
    return t('creator.ui.brief.errors.declined')
  if (err instanceof ApiError && err.code === 'brief.footage_submitted')
    return t('creator.ui.brief.errors.footageSubmitted')
  return t('creator.ui.brief.errors.generic')
}

async function acknowledge(): Promise<void> {
  if (acting.value || acknowledged.value || declined.value) return
  acting.value = true
  actionError.value = null
  try {
    brief.value = (await creatorBriefApi.acknowledge(ulid.value)).data
  } catch (err) {
    actionError.value = plain(err)
  } finally {
    acting.value = false
  }
}

// Decline: the reason first, then one more step that says what happens.
const declineOpen = ref(false)
const step = ref<'reason' | 'confirm'>('reason')
const reason = ref('')
const reasonTouched = ref(false)
const declineError = ref<string | null>(null)
const reasonLength = computed(() => Array.from(reason.value).length)
const reasonProblem = computed(() => {
  if (reasonTouched.value && reason.value.trim() === '')
    return t('creator.ui.brief.decline.required')
  if (reasonLength.value > BRIEF_REASON_MAX)
    return t('creator.ui.brief.decline.tooLong', { max: BRIEF_REASON_MAX })
  return null
})
function openDecline(): void {
  reason.value = ''
  reasonTouched.value = false
  step.value = 'reason'
  declineError.value = null
  declineOpen.value = true
}
function toConfirm(): void {
  reasonTouched.value = true
  if (reason.value.trim() === '' || reasonLength.value > BRIEF_REASON_MAX) return
  step.value = 'confirm'
}
async function confirmDecline(): Promise<void> {
  if (acting.value) return
  acting.value = true
  declineError.value = null
  try {
    brief.value = (await creatorBriefApi.decline(ulid.value, reason.value.trim())).data
    declineOpen.value = false
  } catch (err) {
    declineError.value =
      err instanceof ApiError && err.code === 'brief.reason_required'
        ? t('creator.ui.brief.decline.required')
        : plain(err)
    step.value = 'reason'
  } finally {
    acting.value = false
  }
}

const sentOn = computed(() =>
  brief.value === null ? '' : formatDateTime(brief.value.sent_at, String(locale.value)),
)
// F8 (ruling E): the zone line is drawn only for a creator who has a stored zone (a zero-or-one list).
const zoneItems = computed<string[]>(() => {
  const zone = brief.value?.dates.time_zone
  return zone ? [zone] : []
})
const dateRows = computed(() => {
  const d = brief.value?.dates
  if (d === undefined) return []
  return [
    { key: 'ack', day: briefDay(d.acknowledge_by, String(locale.value)) },
    { key: 'film', day: briefDay(d.film_by, String(locale.value)) },
    { key: 'upload', day: briefDay(d.upload_by, String(locale.value)) },
  ]
})
</script>

<template>
  <section class="cbp" data-testid="creator-brief-page">
    <v-btn
      variant="text"
      size="small"
      prepend-icon="mdi-arrow-left"
      :to="{ name: 'creator.assignment.detail', params: { ulid } }"
      class="cbp__back"
      data-testid="creator-brief-back"
    >
      {{ t('creator.ui.brief.back') }}
    </v-btn>

    <v-skeleton-loader
      v-if="loading && on"
      type="article, article"
      data-testid="creator-brief-loading"
    />
    <v-alert
      v-else-if="failed === 'not_found'"
      type="info"
      variant="tonal"
      data-testid="creator-brief-not-found"
    >
      {{ t('creator.ui.brief.notFound') }}
    </v-alert>
    <v-alert
      v-else-if="failed === 'generic'"
      type="error"
      variant="tonal"
      data-testid="creator-brief-error"
    >
      {{ t('creator.ui.brief.loadFailed') }}
      <template #append>
        <v-btn variant="text" size="small" @click="load">{{ t('creator.ui.brief.retry') }}</v-btn>
      </template>
    </v-alert>

    <PullToRefresh v-else-if="brief" class="cbp__body" :disabled="sending" :refresh="refresh">
      <header class="cbp__head">
        <div>
          <h1 class="cbp__title" data-testid="creator-brief-title">
            {{ t('creator.ui.brief.title', { campaign: brief.campaign_name ?? '' }) }}
          </h1>
          <p class="cbp__sent">{{ t('creator.ui.brief.sentOn', { when: sentOn }) }}</p>
        </div>
        <span class="cbp__chip" data-testid="creator-brief-chip">{{
          declined
            ? t('creator.ui.brief.chip.declined')
            : acknowledged
              ? t('creator.ui.brief.chip.acknowledged')
              : t('creator.ui.brief.chip.confirmed')
        }}</span>
      </header>

      <v-alert
        v-if="brief.updated && !declined"
        type="warning"
        variant="tonal"
        density="compact"
        data-testid="creator-brief-updated"
      >
        {{ t('creator.ui.brief.updatedBanner') }}
      </v-alert>
      <v-alert
        v-if="declined"
        type="info"
        variant="tonal"
        density="compact"
        data-testid="creator-brief-declined"
      >
        {{ t('creator.ui.brief.declinedNotice') }}
      </v-alert>

      <section class="cbp__card" data-testid="creator-brief-dates">
        <h2 class="cbp__h">{{ t('creator.ui.brief.dates.title') }}</h2>
        <ul class="cbp__dates">
          <li v-for="d in dateRows" :key="d.key" :data-testid="`creator-brief-date-${d.key}`">
            <span class="cbp__date-label">{{ t(`creator.ui.brief.dates.${d.key}`) }}</span>
            <span class="cbp__date-day">{{ d.day }}</span>
          </li>
        </ul>
        <p v-if="zoneItems.length > 0 || brief.dates_changed" class="cbp__zone">
          <span v-for="z in zoneItems" :key="z" data-testid="creator-brief-zone">{{
            t('creator.ui.brief.dates.zone', { zone: z })
          }}</span>
          <span v-if="brief.dates_changed" data-testid="creator-brief-dates-changed">
            · {{ t('creator.ui.brief.dates.changed') }}</span
          >
        </p>
      </section>

      <section v-if="brief.notes" class="cbp__card" data-testid="creator-brief-notes">
        <h2 class="cbp__h">{{ t('creator.ui.brief.notes') }}</h2>
        <p class="cbp__notes">{{ brief.notes }}</p>
      </section>

      <v-alert
        v-if="actionError"
        type="error"
        variant="tonal"
        density="compact"
        role="alert"
        data-testid="creator-brief-action-error"
      >
        {{ actionError }}
      </v-alert>

      <div v-if="!declined" class="cbp__actions" data-testid="creator-brief-actions">
        <v-btn
          v-if="!acknowledged"
          color="primary"
          size="large"
          block
          :loading="acting"
          data-testid="creator-brief-acknowledge"
          @click="acknowledge"
        >
          {{ t('creator.ui.brief.acknowledge') }}
        </v-btn>
        <p v-else class="cbp__acked" role="status" data-testid="creator-brief-acknowledged">
          {{
            t('creator.ui.brief.acknowledgedOn', {
              when: formatDateTime(brief.acknowledged_at ?? '', String(locale)),
            })
          }}
        </p>
        <v-btn
          v-if="mayDecline"
          variant="text"
          color="error"
          size="small"
          :disabled="acting"
          data-testid="creator-brief-decline"
          @click="openDecline"
        >
          {{ t('creator.ui.brief.decline.action') }}
        </v-btn>
      </div>

      <CreatorFootageSection
        v-if="!declined"
        ref="footageSection"
        :assignment="ulid"
        :brief="brief"
        :acknowledged="acknowledged"
        @state="(st) => (footageState = st)"
        @unknown="footageUnknown = true"
      />
      <template v-else>
        <CreatorBriefScript
          v-for="(s, i) in brief.scripts"
          :key="s.number"
          :script="s"
          :show-updated="brief.updated"
          :default-open="i === 0"
        />
      </template>

      <component
        :is="isNative ? VBottomSheet : VDialog"
        v-model="declineOpen"
        max-width="480"
        :persistent="acting"
        data-testid="creator-brief-decline-dialog"
      >
        <v-card>
          <v-card-title class="text-h6 text-wrap pt-4 px-6">
            {{
              step === 'reason'
                ? t('creator.ui.brief.decline.title')
                : t('creator.ui.brief.decline.confirmTitle')
            }}
          </v-card-title>
          <v-card-text class="px-6">
            <template v-if="step === 'reason'">
              <p class="text-body-2 mb-3">{{ t('creator.ui.brief.decline.body') }}</p>
              <v-textarea
                v-model="reason"
                :label="t('creator.ui.brief.decline.reason')"
                variant="outlined"
                density="comfortable"
                rows="3"
                auto-grow
                :error-messages="reasonProblem ? [reasonProblem] : []"
                :counter="reasonLength > BRIEF_REASON_MAX * 0.8 ? BRIEF_REASON_MAX : undefined"
                data-testid="creator-brief-decline-reason"
                @blur="reasonTouched = true"
              />
            </template>
            <template v-else>
              <p class="text-body-2 mb-2" data-testid="creator-brief-decline-confirm-text">
                {{ t('creator.ui.brief.decline.confirmBody') }}
              </p>
            </template>
            <v-alert
              v-if="declineError"
              type="error"
              variant="tonal"
              density="compact"
              class="mt-3"
              role="alert"
              data-testid="creator-brief-decline-error"
            >
              {{ declineError }}
            </v-alert>
          </v-card-text>
          <v-card-actions class="px-6 pb-4">
            <v-spacer />
            <v-btn
              variant="text"
              :disabled="acting"
              data-testid="creator-brief-decline-cancel"
              @click="step === 'confirm' ? (step = 'reason') : (declineOpen = false)"
            >
              {{
                step === 'confirm'
                  ? t('creator.ui.brief.decline.back')
                  : t('creator.ui.brief.decline.cancel')
              }}
            </v-btn>
            <v-btn
              v-if="step === 'reason'"
              color="error"
              variant="flat"
              data-testid="creator-brief-decline-next"
              @click="toConfirm"
            >
              {{ t('creator.ui.brief.decline.next') }}
            </v-btn>
            <v-btn
              v-else
              color="error"
              variant="flat"
              :loading="acting"
              data-testid="creator-brief-decline-confirm"
              @click="confirmDecline"
            >
              {{ t('creator.ui.brief.decline.confirm') }}
            </v-btn>
          </v-card-actions>
        </v-card>
      </component>
    </PullToRefresh>
  </section>
</template>

<style scoped>
.cbp,
.cbp__body {
  display: flex;
  flex-direction: column;
  gap: 14px;
  min-width: 0;
}
.cbp__back {
  align-self: flex-start;
  margin-left: -8px;
}
.cbp__head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
}
.cbp__title {
  margin: 0;
  font-size: 22px;
  font-weight: 700;
  line-height: 1.25;
  overflow-wrap: anywhere;
}
.cbp__sent {
  margin: 4px 0 0;
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.cbp__chip {
  flex: none;
  padding: 3px 10px;
  border-radius: 6px;
  font-size: 12px;
  font-weight: 600;
  color: rgb(var(--v-theme-success));
  background: color-mix(in srgb, rgb(var(--v-theme-success)) 14%, transparent);
}
.cbp__card {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 16px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 14px;
  background: rgb(var(--v-theme-surface));
}
.cbp__h {
  margin: 0;
  font-size: 15px;
  font-weight: 700;
}
.cbp__dates {
  margin: 0;
  padding: 0;
  list-style: none;
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
  gap: 8px;
}
.cbp__dates li {
  display: flex;
  flex-direction: column;
  gap: 2px;
  padding: 10px 12px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 10px;
}
.cbp__date-label {
  font-size: 11px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.cbp__date-day {
  font-size: 14px;
  font-weight: 600;
}
.cbp__zone {
  margin: 0;
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.cbp__notes {
  margin: 0;
  font-size: 14px;
  line-height: 1.5;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.cbp__actions {
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 8px;
}
.cbp__actions > :last-child {
  align-self: center;
}
.cbp__acked {
  margin: 0;
  font-size: 13px;
  text-align: center;
  color: rgb(var(--v-theme-success));
}
</style>
