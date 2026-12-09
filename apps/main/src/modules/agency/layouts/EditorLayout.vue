<script setup lang="ts">
/**
 * EditorLayout — the video editor's own workspace (PL-7.1, plan §3 "Web", frame 01).
 *
 * A separate shell, not the agency shell with items hidden: an `agency_editor` never renders `AgencyLayout` (every agency-shell
 * route carries `requireNotEditor`). Menu, as frame 01 without Files, Messages and the agent counter (ruling Q1): My jobs, Open
 * pool, and personal Settings; PL-7.2 adds Deliverables (flag on only). Revisions arrives with PL-7.3 and is not shown yet.
 *
 * With `editing_enabled` off (`/me` `features.editing` false) the shell shows one sentence, "Video editing is not switched on for
 * your agency", and keeps only Settings and sign-out: no job page renders and no `editing/*` request is made.
 *
 * Lives in `modules/agency/` because only that module may import the agency theme (the editor works in the agency's colours);
 * pinned in `agency-frozen.spec.ts` on purpose.
 */

import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { storeToRefs } from 'pinia'
import { useDisplay } from 'vuetify'

import ImpersonationBanner from '@/modules/impersonation/components/ImpersonationBanner.vue'
import AgencyNotificationBell from '@/modules/agency/components/AgencyNotificationBell.vue'
import { useAuthStore } from '@/modules/auth/stores/useAuthStore'
import { useEditorCounts } from '@/modules/editing/composables/useEditorCounts'
import catalystLogo from '@/modules/auth/assets/catalyst-logo.svg'
import { useThemePreference } from '@/composables/useThemePreference'
import { useAgencyTheme } from '@/modules/agency/theme/useAgencyTheme'
import '@/modules/agency/theme/agency.css'

useThemePreference()
const agencyTheme = useAgencyTheme()

const { t } = useI18n()
const router = useRouter()
const route = useRoute()
const authStore = useAuthStore()
const { user, isLoggingOut } = storeToRefs(authStore)

// Open beside the page on a wide screen; closed on a phone, where it would cover the page until the menu button is pressed
// (found in the PL-7.1 browser pass at 390).
const { mobile } = useDisplay()
const drawer = ref(!mobile.value)
const userMenuOpen = ref(false)

const editingOn = computed(() => user.value?.attributes.features?.editing === true)

/** Personal pages (and the wall's "not available" page) work with the flag off too; the job pages do not. */
const PERSONAL = new Set([
  'editor.settings',
  'editor.notifications',
  'editor.notifications.preferences',
  'editor.not-available',
])
const showContent = computed(() => editingOn.value || PERSONAL.has(String(route.name)))

const counts = useEditorCounts()
watch(
  editingOn,
  (on) => {
    if (on) void counts.load()
  },
  { immediate: true },
)

const navItems = computed(() => {
  const items: Array<{ key: string; icon: string; routeName: string; badge: number | null }> = []
  if (editingOn.value) {
    items.push({
      key: 'jobs',
      icon: 'mdi-view-grid-outline',
      routeName: 'editor.jobs',
      badge: null,
    })
    items.push({
      key: 'pool',
      icon: 'mdi-inbox-outline',
      routeName: 'editor.pool',
      badge: counts.counts.value?.ready_to_edit ?? null,
    })
    // PL-7.3: the editor's jobs sent back, with how many are open (`counts.changes_requested`).
    items.push({
      key: 'revisions',
      icon: 'mdi-movie-edit-outline',
      routeName: 'editor.revisions',
      badge: counts.counts.value?.changes_requested ?? null,
    })
    // PL-7.2 (Q21): the deliverables of the editor's own waves, read only (frame 05's "Monthly deliverables").
    items.push({
      key: 'deliverables',
      icon: 'mdi-calendar-blank-outline',
      routeName: 'editor.deliverables',
      badge: null,
    })
  }
  return items
})

async function signOut(): Promise<void> {
  userMenuOpen.value = false
  await authStore.logout()
  await router.push({ name: 'auth.sign-in' })
}
</script>

<template>
  <v-app :theme="agencyTheme" data-test="editor-layout">
    <ImpersonationBanner />

    <v-navigation-drawer
      v-model="drawer"
      width="280"
      class="agency-sidebar"
      data-test="editor-sidebar"
    >
      <div class="px-4 py-4 d-flex align-center ga-2">
        <img :src="catalystLogo" alt="Catalyst" class="editor-sidebar__logo" />
        <span class="editor-sidebar__tag" data-test="editor-tag">{{
          t('app.editing.shell.tag')
        }}</span>
      </div>

      <v-list nav density="compact" class="mt-1">
        <v-list-item
          v-for="item in navItems"
          :key="item.key"
          :to="{ name: item.routeName }"
          :prepend-icon="item.icon"
          :title="t(`app.editing.nav.${item.key}`)"
          :data-test="`editor-nav-${item.key}`"
          rounded="lg"
        >
          <template v-if="item.badge !== null && item.badge > 0" #append>
            <span class="editor-sidebar__badge" :data-test="`editor-nav-${item.key}-count`">
              {{ item.badge }}
            </span>
          </template>
        </v-list-item>
      </v-list>

      <v-divider v-if="navItems.length > 0" class="mx-4 my-2" />

      <v-list nav density="compact">
        <v-list-item
          :to="{ name: 'editor.settings' }"
          prepend-icon="mdi-cog-outline"
          :title="t('app.editing.nav.settings')"
          data-test="editor-nav-settings"
          rounded="lg"
        />
      </v-list>
    </v-navigation-drawer>

    <v-app-bar elevation="0" height="65" class="agency-topbar" data-test="editor-topbar">
      <v-app-bar-nav-icon :aria-label="t('app.editing.shell.menu')" @click="drawer = !drawer" />
      <v-spacer />
      <AgencyNotificationBell v-if="editingOn" view-all-route="editor.notifications" class="mr-1" />
      <v-menu v-model="userMenuOpen" :close-on-content-click="false">
        <template #activator="{ props: menuProps }">
          <v-btn
            v-bind="menuProps"
            variant="text"
            class="text-none"
            data-test="editor-user-menu-btn"
          >
            <v-avatar size="32" color="primary" class="mr-2">
              <span class="text-caption font-weight-bold text-on-primary">
                {{ (user?.attributes.name ?? '?')[0]?.toUpperCase() }}
              </span>
            </v-avatar>
            <span class="text-body-2 d-none d-sm-inline">{{ user?.attributes.name ?? '' }}</span>
            <v-icon icon="mdi-chevron-down" size="small" class="ml-1" />
          </v-btn>
        </template>
        <v-card min-width="220" data-test="editor-user-menu">
          <v-list density="compact">
            <v-list-item
              :to="{ name: 'editor.settings' }"
              :title="t('app.editing.nav.settings')"
              prepend-icon="mdi-cog-outline"
              @click="userMenuOpen = false"
            />
            <v-list-item
              :disabled="isLoggingOut"
              :title="isLoggingOut ? t('app.userMenu.signingOut') : t('app.userMenu.signOut')"
              prepend-icon="mdi-logout"
              data-test="editor-sign-out"
              @click="signOut"
            />
          </v-list>
        </v-card>
      </v-menu>
    </v-app-bar>

    <v-main data-test="editor-main">
      <v-container fluid class="pa-4 pa-md-8">
        <slot v-if="showContent" />
        <div v-else class="editor-off" role="status" data-test="editor-flag-off">
          <v-icon icon="mdi-movie-open-off-outline" size="40" class="mb-3" />
          <p class="text-h6 mb-1">{{ t('app.editing.shell.offTitle') }}</p>
          <p class="text-body-2 text-medium-emphasis">{{ t('app.editing.shell.offBody') }}</p>
        </div>
      </v-container>
    </v-main>
  </v-app>
</template>

<style scoped>
.editor-sidebar__logo {
  display: block;
  height: 22px;
  flex-shrink: 0;
}

.editor-sidebar__tag {
  font-size: 10.5px;
  font-weight: 700;
  letter-spacing: 0.4px;
  text-transform: uppercase;
  line-height: 14px;
  padding: 2px 7px;
  border-radius: 999px;
  color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.16);
}

.editor-sidebar__badge {
  font-size: 11px;
  font-weight: 600;
  line-height: 20px;
  min-width: 22px;
  padding: 0 8px;
  text-align: center;
  border-radius: 999px;
  background: rgba(var(--v-theme-on-surface), 0.12);
}

.editor-off {
  max-width: 520px;
  margin: 64px auto;
  text-align: center;
}
</style>
