<script setup lang="ts">
/**
 * Team (PL-6X.2): the people of this brand who can use the portal (name, e-mail address, invited or active) and "Invite a colleague" (name and
 * e-mail). No roles, no permissions, no resend: everyone here sees and answers the same things. A refusal is said in plain words and never says
 * where else an address is known. With the onboarding features off the server answers 404 and this is the neutral "not available" page.
 */
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import { OnboardingHttpError, teamApi, type PortalTeam } from '@/api/portalApi'
import PortalShell from '@/components/PortalShell.vue'
import { session, setOnboarding } from '@/stores/session'
import { resetWaves } from '@/stores/waves'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const key = String(route.params['key'])
const person = computed(() => session.person)

const team = ref<PortalTeam | null>(null)
const state = ref<'loading' | 'ready' | 'error'>('loading')
const name = ref('')
const email = ref('')
const sending = ref(false)
const refusal = ref<string | null>(null)
const sent = ref(false)

async function leave(to: 'unavailable' | 'sign-in'): Promise<void> {
  if (to === 'sign-in') {
    session.person = null
    resetWaves()
    await router.replace({ name: 'sign-in', params: { key }, query: { ended: '1' } })
    return
  }
  setOnboarding(false)
  await router.replace({ name: 'unavailable', params: { pathMatch: [''] } })
}

async function load(): Promise<void> {
  state.value = 'loading'
  try {
    team.value = await teamApi.load()
    setOnboarding(true)
    state.value = 'ready'
  } catch (e) {
    if (e instanceof OnboardingHttpError && e.status === 404) return leave('unavailable')
    if (e instanceof OnboardingHttpError && e.status === 401) return leave('sign-in')
    state.value = 'error'
  }
}

/** The server's code, in plain words. Every other case is the same short sentence. */
function words(code: string | null): string {
  switch (code) {
    case 'team_invalid':
      return t('team.err.invalid')
    case 'team_full':
      return t('team.err.full')
    case 'team_too_many_invitations':
      return t('team.err.limit')
    case 'team_cannot_add':
      return t('team.err.cannot')
    default:
      return t('team.err.generic')
  }
}

async function invite(): Promise<void> {
  if (sending.value) return
  refusal.value = null
  sent.value = false
  if (name.value.trim() === '' || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value.trim())) {
    refusal.value = words('team_invalid')
    return
  }
  sending.value = true
  try {
    const people = await teamApi.invite(name.value.trim(), email.value.trim())
    if (team.value !== null) team.value = { ...team.value, people }
    name.value = ''
    email.value = ''
    sent.value = true
  } catch (e) {
    if (e instanceof OnboardingHttpError && e.status === 401) return leave('sign-in')
    if (e instanceof OnboardingHttpError && e.status === 404) return leave('unavailable')
    refusal.value = words(e instanceof OnboardingHttpError ? e.code : null)
  } finally {
    sending.value = false
  }
}

onMounted(load)
</script>

<template>
  <PortalShell>
    <div v-if="person" class="team" data-test="team-page">
      <h1 class="text-h5 mb-1" data-test="team-heading">{{ t('team.title') }}</h1>
      <p class="team__intro">{{ t('team.intro', { brand: person.brandName }) }}</p>

      <v-skeleton-loader
        v-if="state === 'loading'"
        type="list-item-two-line@3"
        data-test="team-loading"
      />
      <section v-else-if="state === 'error'" class="team__box" data-test="team-error">
        <p class="text-subtitle-1 mb-3">{{ t('cv.state.error') }}</p>
        <v-btn variant="outlined" data-test="team-retry" @click="load">{{
          t('cv.state.retry')
        }}</v-btn>
      </section>
      <template v-else-if="team">
        <section class="team__box" data-test="team-list">
          <ul class="team__people">
            <li
              v-for="p in team.people"
              :key="p.id"
              class="team__person"
              :data-test="`team-person-${p.id}`"
            >
              <span class="team__avatar" aria-hidden="true">{{
                p.name.charAt(0).toUpperCase()
              }}</span>
              <span class="team__who">
                <span class="team__name"
                  >{{ p.name
                  }}<span v-if="p.you" class="team__you"> ({{ t('team.you') }})</span></span
                >
                <span class="team__email">{{ p.email }}</span>
              </span>
              <span
                class="team__pill"
                :class="`team__pill--${p.status}`"
                :data-test="`team-state-${p.id}`"
                >{{ t(`team.state.${p.status}`) }}</span
              >
            </li>
          </ul>
        </section>

        <section class="team__box" data-test="team-invite">
          <h2 class="team__h2">{{ t('team.invite.title') }}</h2>
          <p class="team__intro">{{ t('team.invite.body') }}</p>
          <form class="team__form" novalidate @submit.prevent="invite">
            <label class="team__field">
              <span>{{ t('team.name') }}</span>
              <input
                v-model="name"
                class="team__input"
                type="text"
                maxlength="160"
                autocomplete="off"
                data-test="team-name"
              />
            </label>
            <label class="team__field">
              <span>{{ t('team.email') }}</span>
              <input
                v-model="email"
                class="team__input"
                type="email"
                maxlength="320"
                autocomplete="off"
                data-test="team-email"
              />
            </label>
            <v-btn
              type="submit"
              color="primary"
              variant="flat"
              :loading="sending"
              data-test="team-send"
              >{{ t('team.invite.send') }}</v-btn
            >
          </form>
          <p v-if="refusal" class="team__refusal" role="alert" data-test="team-refusal">
            {{ refusal }}
          </p>
          <p v-if="sent" class="team__sent" role="status" data-test="team-sent">
            {{ t('team.invite.sent') }}
          </p>
        </section>
      </template>
    </div>
  </PortalShell>
</template>

<style scoped>
.team__intro {
  margin: 0 0 16px;
  color: rgb(var(--v-theme-on-surface-variant));
  font-size: 14px;
}
.team__box {
  margin-bottom: 16px;
  padding: 20px 24px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: var(--radius-xl, 10px);
  background: rgb(var(--v-theme-surface));
}
.team__h2 {
  margin: 0 0 4px;
  font-size: 17px;
  font-weight: 600;
}
.team__people {
  margin: 0;
  padding: 0;
  list-style: none;
}
.team__person {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 10px 0;
  border-bottom: 1px solid rgb(var(--v-theme-border-color));
}
.team__person:last-child {
  border-bottom: 0;
}
.team__avatar {
  display: grid;
  place-items: center;
  flex: none;
  width: 32px;
  height: 32px;
  border-radius: 50%;
  background: rgb(var(--v-theme-info));
  color: rgb(var(--v-theme-text-inverse, 255 255 255));
  font-size: 13px;
  font-weight: 600;
}
.team__who {
  display: grid;
  min-width: 0;
  flex: 1 1 auto;
}
.team__name {
  font-size: 14px;
  font-weight: 500;
  overflow-wrap: anywhere;
}
.team__you {
  font-weight: 400;
  color: rgb(var(--v-theme-on-surface-variant));
}
.team__email {
  font-size: 13px;
  color: rgb(var(--v-theme-on-surface-variant));
  overflow-wrap: anywhere;
}
.team__pill {
  flex: none;
  padding: 2px 10px;
  border-radius: 999px;
  font-size: 12px;
}
.team__pill--active {
  background: rgba(var(--v-theme-success), 0.16);
  color: rgb(var(--v-theme-success-text));
}
.team__pill--invited {
  background: rgba(var(--v-theme-warning), 0.16);
  color: rgb(var(--v-theme-warning-text));
}
.team__form {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 12px;
}
.team__field {
  display: grid;
  gap: 4px;
  flex: 1 1 220px;
  font-size: 13px;
}
.team__input {
  min-height: 40px;
  padding: 8px 12px;
  border: 1px solid rgb(var(--v-theme-outline));
  border-radius: 8px;
  background: transparent;
  color: inherit;
  font: inherit;
}
.team__input:focus-visible {
  outline: 2px solid rgb(var(--v-theme-primary));
}
.team__refusal {
  margin: 12px 0 0;
  font-size: 14px;
  color: rgb(var(--v-theme-error));
}
.team__sent {
  margin: 12px 0 0;
  font-size: 14px;
  color: rgb(var(--v-theme-success-text));
}
@media (max-width: 760px) {
  .team__box {
    padding: 16px;
  }
  .team__person {
    flex-wrap: wrap;
  }
}
</style>
