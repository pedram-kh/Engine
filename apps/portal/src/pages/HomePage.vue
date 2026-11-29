<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import { portalApi } from '@/api/portalApi'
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
        <span class="portal-header__catalyst"
          ><span class="portal-header__logo" aria-hidden="true">C</span>Catalyst</span
        >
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
.portal-header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px 24px;
  padding: 10px 24px;
  border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  background: rgb(var(--v-theme-surface));
}
.portal-header__brand {
  display: flex;
  align-items: center;
  gap: 10px;
  min-width: 0;
}
.portal-header__catalyst {
  display: flex;
  align-items: center;
  gap: 8px;
  font-weight: 600;
  font-size: 18px;
}
.portal-header__logo {
  display: grid;
  place-items: center;
  width: 24px;
  height: 24px;
  border: 2px solid currentColor;
  border-radius: 7px;
  font-size: 13px;
}
.portal-header__x {
  opacity: 0.5;
}
.portal-header__tile {
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border-radius: 8px;
  background: rgb(var(--v-theme-primary));
  color: rgb(var(--v-theme-on-primary));
  font-size: 12px;
  font-weight: 700;
}
.portal-header__brandname {
  font-weight: 600;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.portal-header__nav {
  flex: 1 1 auto;
  display: flex;
  gap: 8px;
}
.portal-header__tab {
  padding: 8px 12px;
  color: inherit;
  text-decoration: none;
  border-bottom: 2px solid transparent;
}
.portal-header__tab--active {
  border-bottom-color: rgb(var(--v-theme-primary));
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
  width: 28px;
  height: 28px;
  border-radius: 50%;
  background: rgb(var(--v-theme-secondary, var(--v-theme-primary)));
  color: #fff;
  font-size: 11px;
  font-weight: 700;
}
.portal-main {
  max-width: 960px;
  margin: 0 auto;
  padding: 32px 24px;
}
.portal-empty {
  margin-top: 16px;
  padding: 32px 24px;
  border: 1px dashed rgba(var(--v-border-color), 0.4);
  border-radius: var(--radius-lg, 12px);
}
@media (max-width: 600px) {
  .portal-header {
    padding: 10px 16px;
  }
  .portal-header__name {
    display: none;
  }
  .portal-main {
    padding: 24px 16px;
  }
}
</style>
