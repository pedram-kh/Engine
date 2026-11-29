<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import { portalApi } from '@/api/portalApi'
import catalystLogo from '@catalyst/ui/assets/brand/catalyst-logo.svg'
import LanguageSwitch from '@/components/LanguageSwitch.vue'
import { session } from '@/stores/session'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()

const key = String(route.params['key'])
const person = computed(() => session.person)
const initials = computed(() =>
  (person.value?.name ?? '')
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((w) => w.charAt(0).toUpperCase())
    .join(''),
)
const brandInitials = computed(() => (person.value?.brandName ?? '').slice(0, 2).toUpperCase())

/** "Home" asks the server again: a person whose access was removed meets the same neutral sign-in page on this very click. */
async function goHome(): Promise<void> {
  const fresh = await portalApi.me().catch(() => null)
  if (fresh === null) {
    session.person = null
    await router.replace({ name: 'sign-in', params: { key }, query: { ended: '1' } })
    return
  }
  session.person = fresh
}

async function signOut(): Promise<void> {
  await portalApi.signOut().catch(() => undefined)
  session.person = null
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
          class="portal-header__tab portal-header__tab--active"
          aria-current="page"
          data-test="portal-nav-home"
          @click.prevent="goHome"
          >{{ t('shell.home') }}</a
        >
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
    <main class="portal-main">
      <h1 class="text-h5 mb-2" data-test="home-heading">
        {{ t('home.heading', { name: person.name }) }}
      </h1>
      <section class="portal-empty" data-test="home-empty">
        <p class="text-subtitle-1 mb-1">{{ t('home.empty') }}</p>
        <p class="text-body-2 text-medium-emphasis ma-0">{{ t('home.emptyBody') }}</p>
      </section>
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
.portal-empty {
  margin-top: 16px;
  padding: 32px 24px;
  border: 1px dashed rgb(var(--v-theme-outline));
  border-radius: var(--radius-xl, 10px);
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
    padding-bottom: 4px;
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
