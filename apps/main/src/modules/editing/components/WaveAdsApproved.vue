<script setup lang="ts">
/**
 * Staging walk C15 — the green line on the wave page. It asks the wave's Progress answer (which carries `client_approved` only with client ad
 * review on) and draws nothing until every ad of the wave is approved by the client. The page mounts it only with both flags on, so with one
 * off there is no request. A failed read draws nothing: the line is good news, never an error.
 */
import type { AdsClientApproved } from '@catalyst/api-client'
import { onMounted, ref } from 'vue'

import { progressApi } from '@/modules/editing/api/progress.api'
import AdsApprovedLine from '@/modules/editing/components/AdsApprovedLine.vue'

const props = defineProps<{ agencyId: string; brandId: string; waveId: string }>()
const approved = ref<AdsClientApproved[]>([])

onMounted(async () => {
  try {
    const p = await progressApi.show(props.agencyId, props.brandId, props.waveId)
    approved.value = p.client_approved ? [p.client_approved] : []
  } catch {
    approved.value = []
  }
})
</script>

<template>
  <AdsApprovedLine v-for="a in approved" :key="a.approved_at" class="mb-4" :approved="a" />
</template>
