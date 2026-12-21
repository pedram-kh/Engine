<script setup lang="ts">
/**
 * Staging walk B10 — pull down at the top of the page to read it again (touch only; the page also refreshes by itself, so a mouse or a
 * keyboard loses nothing). Off while `disabled`: a pull during an upload must not look as if it could stop it. While it is mounted the
 * browser's own pull, which reloads the whole page and would drop an upload, is switched off.
 */
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps<{ disabled: boolean; refresh: () => Promise<void> }>()
const { t } = useI18n()

/** How far the finger travels before letting go refreshes. */
const PULL_PX = 72
const root = ref<HTMLElement | null>(null)
const pulled = ref(0)
const busy = ref(false)
let startY: number | null = null
let startX = 0

const atTop = (): boolean => (document.scrollingElement?.scrollTop ?? 0) <= 0

function onStart(e: TouchEvent): void {
  startY = null
  const finger = e.touches[0]
  if (props.disabled || busy.value || e.touches.length !== 1 || finger === undefined) return
  if (!atTop() || (e.target as Element | null)?.closest('input, textarea, video, audio')) return
  startY = finger.clientY
  startX = finger.clientX
}
function onMove(e: TouchEvent): void {
  const finger = e.touches[0]
  if (startY === null || finger === undefined) return
  const dy = finger.clientY - startY
  // A sideways or upward move is the page's own.
  if (pulled.value === 0 && (dy <= 0 || Math.abs(finger.clientX - startX) > dy)) {
    if (dy < -4 || Math.abs(finger.clientX - startX) > 12) startY = null
    return
  }
  if (e.cancelable) e.preventDefault()
  pulled.value = Math.min(PULL_PX * 1.4, Math.max(0, dy))
}
async function onEnd(): Promise<void> {
  const enough = startY !== null && pulled.value >= PULL_PX && !props.disabled
  startY = null
  pulled.value = 0
  if (!enough || busy.value) return
  busy.value = true
  try {
    await props.refresh()
  } finally {
    busy.value = false
  }
}
function onCancel(): void {
  startY = null
  pulled.value = 0
}

let before = ''
onMounted(() => {
  before = document.documentElement.style.overscrollBehaviorY
  document.documentElement.style.overscrollBehaviorY = 'contain'
  const el = root.value
  el?.addEventListener('touchstart', onStart, { passive: true })
  // Not passive: once the page is being pulled it must not scroll as well.
  el?.addEventListener('touchmove', onMove, { passive: false })
  el?.addEventListener('touchend', onEnd)
  el?.addEventListener('touchcancel', onCancel)
})
onBeforeUnmount(() => {
  document.documentElement.style.overscrollBehaviorY = before
})
</script>

<template>
  <div ref="root" class="ptr" data-testid="pull-to-refresh">
    <div
      v-if="pulled > 0 || busy"
      class="ptr__sign"
      :class="{ 'ptr__sign--busy': busy }"
      :style="busy ? undefined : { height: `${Math.min(pulled, 72)}px` }"
      role="status"
      data-testid="pull-to-refresh-sign"
    >
      <v-progress-circular
        :indeterminate="busy"
        :model-value="Math.min(100, Math.round((pulled / 72) * 100))"
        size="24"
        width="3"
        color="primary"
        aria-hidden="true"
      />
      <span class="ptr__text">{{ busy ? t('creator.ui.brief.refreshing') : '' }}</span>
    </div>
    <slot />
  </div>
</template>

<style scoped>
.ptr__sign {
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
}
.ptr__sign--busy {
  height: 48px;
}
.ptr__text {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip-path: inset(50%);
  white-space: nowrap;
}
</style>
