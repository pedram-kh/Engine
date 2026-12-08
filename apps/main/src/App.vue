<script setup lang="ts">
/**
 * Top-level application shell — a layout switcher.
 *
 * Dispatches to the correct layout based on route.meta.layout:
 *
 *   - 'auth' | 'error'  → AuthLayout (centred-card, no agency context)
 *   - 'agency'          → AgencyLayout (sidebar + topbar + user menu)
 *   - 'onboarding'      → OnboardingLayout (wizard chrome — progress
 *                         indicator + "Save and exit"); Sprint 3
 *                         Chunk 3 sub-step 2.
 *   - 'creator'         → CreatorDashboardLayout (creator post-submit
 *                         shell — top bar + user menu, no sidebar);
 *                         Sprint 3 Chunk 3 sub-step 2.
 *   - 'editor'          → EditorLayout (the video editor's own workspace,
 *                         PL-7.1; walled off from the agency shell)
 *   - default ('app')   → bare v-app (catch-all for Sprint 0 stubs)
 *
 * Chunk 2: AgencyLayout added. ThemeToggle removed from the bare v-app
 * branch — it now lives exclusively in AgencyLayout / CreatorDashboardLayout's
 * user menu (CreatorDashboardLayout mirrors the agency pattern).
 *
 * Sprint 3 Chunk 3 sub-step 2: OnboardingLayout + CreatorDashboardLayout
 * added per Decision 5.14 (parallel to AgencyLayout). Both own their
 * own `<v-app>` wrapper — App.vue's v-if/v-else-if chain ensures
 * exactly one is active (single-`<v-app>` invariant from chunk 6.8).
 */

import { computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'

import AgencyLayout from '@/modules/agency/layouts/AgencyLayout.vue'
import EditorLayout from '@/modules/agency/layouts/EditorLayout.vue'
import AuthLayout from '@/modules/auth/layouts/AuthLayout.vue'
import CreatorDashboardLayout from '@/modules/creators/layouts/CreatorDashboardLayout.vue'
import ImpersonationBanner from '@/modules/impersonation/components/ImpersonationBanner.vue'
import OnboardingLayout from '@/modules/onboarding/layouts/OnboardingLayout.vue'
import { useImpersonationStore } from '@/modules/impersonation/stores/useImpersonationStore'

const route = useRoute()

// Cold-load hydration of the impersonation banner: a refresh / fresh tab
// while impersonating must re-paint the banner. The status probe swallows
// the anonymous-session 401, so this is a safe no-op for normal visitors.
const impersonationStore = useImpersonationStore()
onMounted(() => {
  void impersonationStore.hydrate()
})

const layout = computed<'auth' | 'agency' | 'onboarding' | 'creator' | 'error' | 'app' | 'editor'>(
  () => route.meta.layout ?? 'app',
)
</script>

<template>
  <!-- The impersonation banner is mounted as the first child INSIDE each
       layout's own <v-app> (see the layout components), so the Vuetify
       layout engine offsets the navbar/drawer/content below it instead of
       the banner masking them. The bare fallback shell mounts it too. -->
  <AuthLayout v-if="layout === 'auth' || layout === 'error'">
    <router-view />
  </AuthLayout>
  <AgencyLayout v-else-if="layout === 'agency'">
    <router-view />
  </AgencyLayout>
  <EditorLayout v-else-if="layout === 'editor'">
    <router-view />
  </EditorLayout>
  <OnboardingLayout v-else-if="layout === 'onboarding'">
    <router-view />
  </OnboardingLayout>
  <CreatorDashboardLayout v-else-if="layout === 'creator'">
    <router-view />
  </CreatorDashboardLayout>
  <v-app v-else>
    <ImpersonationBanner />
    <v-main>
      <router-view />
    </v-main>
  </v-app>
</template>
