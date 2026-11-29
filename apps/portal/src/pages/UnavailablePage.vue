<script setup lang="ts">
import { useI18n } from 'vue-i18n'

import PortalFrame from '@/components/PortalFrame.vue'

const { t } = useI18n()
</script>

<template>
  <PortalFrame>
    <h1 class="portal-title" data-test="unavailable-heading">{{ t('unavailable.heading') }}</h1>
    <p class="text-body-2 text-medium-emphasis ma-0">{{ t('unavailable.body') }}</p>
  </PortalFrame>
</template>
