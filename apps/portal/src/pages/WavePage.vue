<script setup lang="ts">
/**
 * One shared wave: the strip, the market switcher and the section pages are the shared views (`@catalyst/client-view`); this page
 * only feeds them from the portal's own routes and keeps the choice (section, market, creator, script) in the address, so Back works.
 * A person whose session ended goes to the neutral sign-in page; a section that is no longer shared shows the plain explanation.
 */
import {
  ClientWave,
  registerClientViewMessages,
  type SectionKey,
  type WaveSelection,
} from '@catalyst/client-view'
import { computed, onMounted, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import { portalViewApi } from '@/api/portalApi'
import PortalShell from '@/components/PortalShell.vue'
import { session } from '@/stores/session'
import { resetWaves } from '@/stores/waves'

const { locale, mergeLocaleMessage } = useI18n()
const route = useRoute()
const router = useRouter()
const key = String(route.params['key'])
const wave = computed(() => String(route.params['wave']))
const api = computed(() => portalViewApi(wave.value))

const q = (name: string): string | null => {
  const v = route.query[name]
  return typeof v === 'string' && v !== '' ? v : null
}
const selection = computed<WaveSelection>(() => ({
  section: q('section') as SectionKey | null,
  market: q('market'),
  creator: q('creator'),
  script: q('script'),
}))

function update(next: WaveSelection): void {
  const query: Record<string, string> = {}
  if (next.section !== null) query['section'] = next.section
  if (next.market !== null) query['market'] = next.market
  if (next.creator !== null) query['creator'] = next.creator
  if (next.script !== null) query['script'] = next.script
  void router.push({ name: 'wave', params: { key, wave: wave.value }, query })
}
function home(): void {
  void router.push({ name: 'home', params: { key } })
}
async function signedOut(): Promise<void> {
  session.person = null
  resetWaves()
  await router.replace({ name: 'sign-in', params: { key }, query: { ended: '1' } })
}

const target = { global: { mergeLocaleMessage } }
onMounted(() => void registerClientViewMessages(target, locale.value))
watch(locale, (l) => void registerClientViewMessages(target, l))
</script>

<template>
  <PortalShell>
    <ClientWave
      :key="wave"
      :api="api"
      :model-value="selection"
      @update:model-value="update"
      @home="home"
      @unauthorized="signedOut"
    />
  </PortalShell>
</template>
