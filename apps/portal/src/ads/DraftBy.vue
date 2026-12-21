<script setup lang="ts">
/**
 * PL-8 walk ruling R.6.14 (F14) — who set the shared draft decision, when, and their note, so a colleague sees it before changing it.
 * Colleagues of one brand only: the draft never leaves the portal (the agency is not told of it before a Submit).
 */
import { quoted } from '@catalyst/api-client'
import { useI18n } from 'vue-i18n'

import type { AdDraft } from '@/api/adsApi'
import { formatWhen } from '@/ads/adFormat'

const props = defineProps<{ draft: AdDraft }>()
const { t, locale } = useI18n()
</script>

<template>
  <div class="draft-by" data-test="ads-draft-by">
    <p class="draft-by__who">
      {{
        t('ads.decisionPanel.setBy', {
          name: props.draft.by.name ?? t('ads.conversation.formerClient'),
          when: formatWhen(props.draft.decided_at, locale),
        })
      }}
    </p>
    <p v-if="props.draft.note" class="draft-by__note" data-test="ads-draft-note">
      {{ quoted(props.draft.note) }}
    </p>
  </div>
</template>

<style scoped>
.draft-by {
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.draft-by p {
  margin: 0;
}
.draft-by__note {
  margin-top: 2px;
  color: rgb(var(--v-theme-on-surface));
  white-space: pre-line;
  overflow-wrap: anywhere;
}
</style>
