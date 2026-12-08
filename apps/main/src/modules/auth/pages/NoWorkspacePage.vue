<script setup lang="ts">
/**
 * PL-7.1 walk fix (A1, Pedram's ruling 2026-12-08) — the one plain page for a signed-in person with no workspace: no live agency
 * membership and no creator account (for example an editor whose only agency removed them). One sentence and Sign out; it names no
 * agency, shows no menu and fetches nothing. `requireAuth` sends such a person here from every signed-in address.
 */
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'

import { useAuthStore } from '@/modules/auth/stores/useAuthStore'

const { t } = useI18n()
const router = useRouter()
const authStore = useAuthStore()

const signingOut = ref(false)

async function signOut(): Promise<void> {
  signingOut.value = true
  try {
    await authStore.logout()
    await router.push({ name: 'auth.sign-in' })
  } finally {
    signingOut.value = false
  }
}
</script>

<template>
  <section class="text-center" role="status" data-test="no-workspace-page">
    <v-icon icon="mdi-lock-outline" size="40" class="mb-3" />
    <h1 class="text-h5 mb-3" data-test="no-workspace-title">
      {{ t('app.editing.noWorkspace.title') }}
    </h1>
    <p class="text-body-1 text-medium-emphasis mb-6" data-test="no-workspace-body">
      {{ t('app.editing.noWorkspace.body') }}
    </p>
    <v-btn
      color="primary"
      block
      class="text-none"
      :loading="signingOut"
      :disabled="signingOut"
      data-test="no-workspace-sign-out"
      @click="signOut"
    >
      {{ t('app.editing.noWorkspace.signOut') }}
    </v-btn>
  </section>
</template>
