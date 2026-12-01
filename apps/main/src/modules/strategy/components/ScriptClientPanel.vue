<script setup lang="ts">
/**
 * PL-5.1 2.4 / fix B — the client's comments on one script, in the agency's own panel (blue, "Visible to the client"; the amber notes
 * panel is the internal one). It shows the shared comments box over the script's store: one group per part (the whole script, a hook, a
 * line, a picture) with its heading, so a comment on a picture is found under that picture, never under a catch-all.
 */
import { CommentsBox, useCommentStore } from '@catalyst/client-view'
import { computed } from 'vue'

import type { WaveScope } from '../api/strategy.api'
import { agencyCommentsApi } from '../client/agencyComments'
import { useClientViewStrings } from '../client/useClientViewStrings'

const props = defineProps<{
  scope: WaveScope
  market: string
  creator: string
  script: string
}>()

useClientViewStrings()
const api = computed(() => agencyCommentsApi(props.scope))
const store = useCommentStore()
const anchor = computed(() => ({
  kind: 'script' as const,
  market: props.market,
  creator: props.creator,
  script: props.script,
}))
</script>

<template>
  <section class="scp" data-test="script-client-panel">
    <CommentsBox
      v-if="store"
      variant="agency"
      :api="api"
      :anchor="anchor"
      :store="store"
      :parts="store.parts.value"
      copy-word="version"
      eager
    />
  </section>
</template>

<style scoped>
.scp {
  margin: 0 0 12px;
}
.scp :deep(.cv-comments) {
  padding: 8px 12px;
  border-radius: 10px;
  border-width: 1px 1px 1px 4px;
  border-style: solid;
}
</style>
