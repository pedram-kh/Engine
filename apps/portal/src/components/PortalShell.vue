<script setup lang="ts">
/**
 * The signed-in frame: the header (logo, brand, the two tabs Home and "Strategy & scripts", language, person, sign out) and the
 * page under it. The header is the frame's top bar (13:4096 / 13:5062).
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import { portalApi } from '@/api/portalApi'
import catalystLogo from '@catalyst/ui/assets/brand/catalyst-logo.svg'
import LanguageSwitch from '@/components/LanguageSwitch.vue'
import { session } from '@/stores/session'
import { refreshWaves, resetWaves, waves } from '@/stores/waves'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()

const key = String(route.params['key'])
const person = computed(() => session.person)
const onWave = computed(() => route.name === 'wave')
// Home, Files and Team share one page width, so the page does not jump when the tabs are switched (the frames P05, P08 and P09 do the same).
const onHome = computed(
  () => route.name === 'home' || route.name === 'files' || route.name === 'team' || onAds.value,
)
const onTeam = computed(() => route.name === 'team')
const onFiles = computed(() => route.name === 'files')
// PL-8 Session B (g): the Ads tab, only while the waves read said `X-Portal-Ads: review` (a zero-or-one list: no node when off).
const AD_PAGES = ['ads', 'ads-batch', 'ads-folder', 'ads-item', 'ads-sent']
const onAds = computed(() => AD_PAGES.includes(String(route.name)))
const adsTab = computed(() => (session.adReview ? ['ads'] : []))
// PL-6X.2: Files and Team are drawn only when the brand's onboarding features are known to be on (see the session store).
const onboarding = computed(() => session.onboarding === true)
const onQuestionnaire = computed(() => route.name === 'questionnaire')
const initials = computed(() =>
  (person.value?.name ?? '')
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((w) => w.charAt(0).toUpperCase())
    .join(''),
)
const brandInitials = computed(() => (person.value?.brandName ?? '').slice(0, 2).toUpperCase())

async function endSession(): Promise<void> {
  session.person = null
  resetWaves()
  await router.replace({ name: 'sign-in', params: { key }, query: { ended: '1' } })
}

/** "Home" asks the server again: a person whose access was removed meets the same neutral sign-in page on this very click. */
async function goHome(): Promise<void> {
  const fresh = await portalApi.me().catch(() => null)
  if (fresh === null) return endSession()
  session.person = fresh
  if (route.name !== 'home') await router.push({ name: 'home', params: { key } })
}

/** The newest shared wave, or Home while nothing is shared. */
async function goStrategy(): Promise<void> {
  const fresh = await portalApi.me().catch(() => null)
  if (fresh === null) return endSession()
  session.person = fresh
  await refreshWaves()
  if (waves.state === 'signedOut') return endSession()
  const first = waves.list[0]
  if (first === undefined) {
    await router.push({ name: 'home', params: { key } })
    return
  }
  await router.push({ name: 'wave', params: { key, wave: first.id } })
}

/** Ads asks the server again, like Home: one batch opens directly (the Ads page decides). */
async function goAds(): Promise<void> {
  const fresh = await portalApi.me().catch(() => null)
  if (fresh === null) return endSession()
  session.person = fresh
  if (route.name !== 'ads') await router.push({ name: 'ads', params: { key } })
}

/** Files asks the server again, like Home and Team. */
async function goFiles(): Promise<void> {
  const fresh = await portalApi.me().catch(() => null)
  if (fresh === null) return endSession()
  session.person = fresh
  if (route.name !== 'files') await router.push({ name: 'files', params: { key } })
}

/** Team asks the server again, like Home: a person whose access was removed meets the neutral sign-in page on this click. */
async function goTeam(): Promise<void> {
  const fresh = await portalApi.me().catch(() => null)
  if (fresh === null) return endSession()
  session.person = fresh
  if (route.name !== 'team') await router.push({ name: 'team', params: { key } })
}

async function signOut(): Promise<void> {
  await portalApi.signOut().catch(() => undefined)
  session.person = null
  resetWaves()
  await router.replace({ name: 'sign-in', params: { key } })
}
</script>

<template>
  <div v-if="person" class="portal-shell">
    <header class="portal-header" data-test="portal-header">
      <div class="portal-header__brand">
        <img
          :src="catalystLogo"
          alt="Catalyst"
          class="portal-header__logo"
          data-test="portal-logo"
        />
        <span class="portal-header__x" aria-hidden="true">×</span>
        <span class="portal-header__tile" aria-hidden="true">{{ brandInitials }}</span>
        <span class="portal-header__brandname" data-test="portal-brand">{{
          t('shell.brandPortal', { name: person.brandName })
        }}</span>
      </div>
      <nav class="portal-header__nav" aria-label="Portal">
        <a
          href="#"
          class="portal-header__tab"
          :class="{ 'portal-header__tab--active': !onWave && !onTeam && !onFiles && !onAds }"
          :aria-current="onWave || onTeam || onFiles || onAds ? undefined : 'page'"
          data-test="portal-nav-home"
          @click.prevent="goHome"
          >{{ t('shell.home') }}</a
        >
        <a
          href="#"
          class="portal-header__tab"
          :class="{ 'portal-header__tab--active': onWave }"
          :aria-current="onWave ? 'page' : undefined"
          data-test="portal-nav-strategy"
          @click.prevent="goStrategy"
          >{{ t('shell.strategy') }}</a
        >
        <a
          v-for="tab in adsTab"
          :key="tab"
          href="#"
          class="portal-header__tab"
          :class="{ 'portal-header__tab--active': onAds }"
          :aria-current="onAds ? 'page' : undefined"
          data-test="portal-nav-ads"
          @click.prevent="goAds"
          >{{ t('ads.tab') }}</a
        >
        <template v-if="onboarding">
          <a
            href="#"
            class="portal-header__tab"
            :class="{ 'portal-header__tab--active': onFiles }"
            :aria-current="onFiles ? 'page' : undefined"
            data-test="portal-nav-files"
            @click.prevent="goFiles"
            >{{ t('shell.files') }}</a
          >
          <a
            href="#"
            class="portal-header__tab"
            :class="{ 'portal-header__tab--active': onTeam }"
            :aria-current="onTeam ? 'page' : undefined"
            data-test="portal-nav-team"
            @click.prevent="goTeam"
            >{{ t('shell.team') }}</a
          >
        </template>
      </nav>
      <div class="portal-header__user">
        <LanguageSwitch />
        <span class="portal-header__avatar" aria-hidden="true">{{ initials }}</span>
        <span class="portal-header__name" data-test="portal-person">{{ person.name }}</span>
        <v-btn variant="text" size="small" data-test="portal-signout" @click="signOut">{{
          t('shell.signOut')
        }}</v-btn>
      </div>
    </header>
    <main
      class="portal-main"
      :class="{
        'portal-main--wide': onWave || onQuestionnaire || route.name === 'ads-item',
        'portal-main--home': onHome,
      }"
    >
      <slot />
    </main>
  </div>
</template>

<style scoped>
/* Frame 13:4096 / 13:5062 top bar: 72 high on the sidebar fill, 1px default border, 32px side padding, 16px gap. */
.portal-header {
  display: flex;
  align-items: center;
  gap: 16px;
  min-height: 72px;
  padding: 0 32px;
  border-bottom: 1px solid rgb(var(--v-theme-border-color));
  background: rgb(var(--v-theme-surface-variant));
}
.portal-header__brand {
  display: flex;
  align-items: center;
  gap: 16px;
  min-width: 0;
}
.portal-header__logo {
  display: block;
  width: 100px;
  height: auto;
}
.portal-header__x {
  font-size: 14px;
  line-height: 20px;
  color: rgb(var(--v-theme-text-tertiary));
}
.portal-header__tile {
  display: grid;
  place-items: center;
  flex: none;
  width: 32px;
  height: 32px;
  border-radius: 8px;
  background: rgb(var(--v-theme-success));
  color: rgb(var(--v-theme-text-inverse, 255 255 255));
  font-size: 11px;
  font-weight: 800;
}
.portal-header__brandname {
  font-size: 13px;
  font-weight: 500;
  line-height: 19px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.portal-header__nav {
  display: flex;
  align-self: stretch;
}
.portal-header__tab {
  display: flex;
  align-items: center;
  padding: 0 14px;
  border-bottom: 2px solid transparent;
  color: rgb(var(--v-theme-on-surface-variant));
  font-size: 14px;
  font-weight: 500;
  text-decoration: none;
}
.portal-header__tab--active {
  border-bottom-color: rgb(var(--v-theme-primary));
  color: rgb(var(--v-theme-on-surface));
  font-weight: 400; /* the frame sets the active tab Regular and the others Medium */
}
.portal-header__user {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-left: auto;
}
.portal-header__avatar {
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border-radius: 50%;
  background: rgb(var(--v-theme-info));
  color: rgb(var(--v-theme-text-inverse, 255 255 255));
  font-size: 13px;
  font-weight: 600;
}
.portal-header__name {
  font-size: 13px;
  line-height: 19px;
}
.portal-main {
  max-width: 960px;
  margin: 0 auto;
  padding: 32px 48px;
}
.portal-main--home {
  /* The wave card's six-section strip needs the room the wave page has: no label is cut or broken in the middle of a word. */
  max-width: 1280px;
}
.portal-main--wide {
  padding-top: 28px; /* the frames: 28 px above, 48 px below, 48 px at the sides */
  padding-bottom: 48px;
  /* The frames (13:5062, 13:4096) run the strip and the page to 48 px from each edge at 1600 px: 1504 px of content. */
  max-width: 1600px;
}
@media (max-width: 760px) {
  .portal-header {
    flex-wrap: wrap;
    gap: 4px 16px;
    padding: 12px 16px 0;
  }
  .portal-header__brand {
    flex: 1 1 100%;
  }
  .portal-header__nav {
    order: 2;
    flex: 1 1 auto;
    min-height: 48px;
  }
  .portal-header__user {
    order: 3;
    /* Room above the language box: its label stands half above the box, and the tabs end where this row begins. */
    padding: 6px 0 4px;
  }
  .portal-header__name {
    display: none;
  }
  .portal-header__logo {
    width: 84px;
  }
  .portal-main {
    padding: 24px 16px;
  }
}
</style>
