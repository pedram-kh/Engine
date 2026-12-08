<script setup lang="ts">
/** PL-7.1 — the Open pool page: every unassigned job of the agency, with Claim (which opens the job). */
import { useI18n } from 'vue-i18n'

import AgencyPageHeader from '@/modules/agency/components/AgencyPageHeader.vue'
import EditingPoolCard from '@/modules/editing/components/EditingPoolCard.vue'

const { t } = useI18n()
</script>

<template>
  <div class="editor-pool" data-test="editor-pool-page">
    <AgencyPageHeader
      :title="t('app.editing.pool.pageTitle')"
      :subtitle="t('app.editing.pool.pageSubtitle')"
    />
    <EditingPoolCard class="mt-6" open-after-claim />
  </div>
</template>

<style scoped>
.editor-pool {
  max-width: 880px;
}
</style>
