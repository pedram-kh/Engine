/**
 * PL-5.1 2.6 — a notification opens a step with `?focus=<id>`: once the step has loaded, scroll to that card, give it the keyboard
 * focus and flash an outline for two seconds so the eye finds it. A focus id that is not on the page does nothing.
 */
import { nextTick, watch } from 'vue'
import { useRoute } from 'vue-router'

export function useFocusFromRoute(ready: () => boolean): void {
  const route = useRoute()
  watch(
    [ready, () => route.query.focus],
    async ([isReady, focus]) => {
      if (!isReady || typeof focus !== 'string') return
      await nextTick()
      const el = document.querySelector<HTMLElement>(`[data-focus-id="${CSS.escape(focus)}"]`)
      if (el === null) return
      el.scrollIntoView({ block: 'center' })
      if (!el.hasAttribute('tabindex')) el.setAttribute('tabindex', '-1')
      el.focus({ preventScroll: true })
      const before = el.style.outline
      el.style.outline = '3px solid #2f6fed'
      setTimeout(() => {
        el.style.outline = before
      }, 2000)
    },
    { immediate: true },
  )
}
