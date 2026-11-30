<script setup lang="ts">
/** One picture, asked for through the host's `api.image` every time it is shown (never cached by the views). */
import { onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { ClientViewError, type ClientViewApi, type CvImageSpec } from '../api'

const props = defineProps<{ api: ClientViewApi; spec: CvImageSpec; alt: string }>()
const emit = defineEmits<{ unauthorized: [] }>()
const { t } = useI18n()

const src = ref<string | null>(null)
const failed = ref(false)
let release: (() => void) | undefined
let seq = 0

function drop(): void {
  release?.()
  release = undefined
}

async function load(): Promise<void> {
  const mine = ++seq
  drop()
  src.value = null
  failed.value = false
  try {
    const got = await props.api.image(props.spec)
    if (mine !== seq) {
      got.release?.()
      return
    }
    release = got.release
    src.value = got.src
  } catch (e) {
    if (mine !== seq) return
    if (e instanceof ClientViewError && e.status === 401) emit('unauthorized')
    failed.value = true
  }
}

watch(() => JSON.stringify(props.spec), load, { immediate: true })
onBeforeUnmount(() => {
  seq++
  drop()
})
</script>

<template>
  <img
    v-if="src !== null"
    :src="src"
    :alt="alt"
    class="cv-tile__img"
    data-test="cv-image"
    @error="failed = true"
  />
  <span
    v-else-if="failed"
    class="cv-faint"
    role="img"
    :aria-label="alt"
    data-test="cv-image-failed"
  >
    <span class="mdi mdi-image-off-outline" aria-hidden="true"></span>
    <span class="cv-sr">{{ t('cv.state.imageFailed') }}</span>
  </span>
  <span v-else class="mdi mdi-image-outline cv-faint" aria-hidden="true"></span>
</template>
