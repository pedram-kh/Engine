<script setup lang="ts">
/**
 * PL-7.1 (ruling Q1) — the editor's personal settings only: language, light or dark, notification settings and two-step sign-in.
 * The agency's own settings stay hidden from an editor. Works with `editing_enabled` off too.
 */
import { useI18n } from 'vue-i18n'
import { storeToRefs } from 'pinia'

import ThemeToggle from '@/components/ThemeToggle.vue'
import AgencyPageHeader from '@/modules/agency/components/AgencyPageHeader.vue'
import { useAuthStore } from '@/modules/auth/stores/useAuthStore'
import { buildLocaleOptions } from '@/modules/auth/layouts/localeOptions'
import { useLocaleSwitch } from '@/core/i18n/useLocaleSwitch'

const { t, locale } = useI18n()
const { selectLocale } = useLocaleSwitch()
const authStore = useAuthStore()
const { user, isMfaEnrolled } = storeToRefs(authStore)
const localeOptions = buildLocaleOptions()
</script>

<template>
  <div class="editor-settings" data-test="editor-settings-page">
    <AgencyPageHeader
      :title="t('app.editing.settings.title')"
      :subtitle="t('app.editing.settings.subtitle')"
    />

    <v-card variant="outlined" class="editor-settings__card mt-6">
      <h2 class="text-subtitle-1 mb-1">{{ t('app.editing.settings.account') }}</h2>
      <p class="text-body-2 mb-0">{{ user?.attributes.name }}</p>
      <p class="text-caption text-medium-emphasis mb-0">{{ user?.attributes.email }}</p>
    </v-card>

    <v-card variant="outlined" class="editor-settings__card">
      <h2 class="text-subtitle-1 mb-3">{{ t('app.editing.settings.display') }}</h2>
      <v-select
        :model-value="locale"
        :items="localeOptions"
        :label="t('app.locale.switcher')"
        item-title="title"
        item-value="value"
        density="compact"
        variant="outlined"
        hide-details
        class="mb-4 editor-settings__field"
        data-test="editor-settings-locale"
        @update:model-value="selectLocale"
      />
      <div class="d-flex align-center ga-4">
        <span class="text-body-2">{{ t('app.theme.toggle.label') }}</span>
        <ThemeToggle />
      </div>
    </v-card>

    <v-card variant="outlined" class="editor-settings__card">
      <h2 class="text-subtitle-1 mb-3">{{ t('app.editing.settings.more') }}</h2>
      <v-list density="compact" class="pa-0">
        <v-list-item
          :to="{ name: 'editor.notifications.preferences' }"
          prepend-icon="mdi-bell-cog-outline"
          :title="t('notifications.preferences.menuItem')"
          data-test="editor-settings-notifications"
        />
        <v-list-item
          :to="{ name: isMfaEnrolled ? 'auth.2fa.disable' : 'auth.2fa.enable' }"
          prepend-icon="mdi-shield-lock-outline"
          :title="
            isMfaEnrolled
              ? t('app.editing.settings.twoFactorOn')
              : t('app.editing.settings.twoFactorOff')
          "
          data-test="editor-settings-2fa"
        />
      </v-list>
    </v-card>
  </div>
</template>

<style scoped>
.editor-settings {
  max-width: 720px;
  display: flex;
  flex-direction: column;
  gap: 16px;
}
.editor-settings__card {
  padding: 20px 22px;
}
.editor-settings__field {
  max-width: 320px;
}
</style>
