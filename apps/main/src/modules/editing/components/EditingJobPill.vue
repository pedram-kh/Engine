<script setup lang="ts">
/** PL-7.1 — a job's stage as a pill (dot and word on a tint, the agency rule R9): the word and tone come from `jobView.ts`. */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { EditingJobRow } from '@catalyst/api-client'

import AgencyStatusPill from '@/modules/agency/components/AgencyStatusPill.vue'
import { jobStateKey, jobStateTone } from '@/modules/editing/jobView'

const props = defineProps<{ job: Pick<EditingJobRow, 'state' | 'script_removed'> }>()
const { t } = useI18n()
const label = computed(() => t(jobStateKey(props.job)))
const tone = computed(() => jobStateTone(props.job))
</script>

<template>
  <AgencyStatusPill :tone="tone" :label="label" data-test="editing-job-pill" />
</template>
