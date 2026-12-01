/**
 * PL-5.1 — the shared client-view package has its own strings (`cv.*`). Anything in the agency app that shows its comments box merges them
 * into this app's i18n: English at once (before the first render), the chosen language as soon as it has loaded, and again when the
 * language changes. Merging twice is harmless.
 */
import { registerClientViewMessages } from '@catalyst/client-view'
import { watch } from 'vue'
import { useI18n } from 'vue-i18n'

export function useClientViewStrings(): void {
  const { locale, mergeLocaleMessage } = useI18n()
  const target = { global: { mergeLocaleMessage } }
  void registerClientViewMessages(target, locale.value)
  watch(locale, (next) => void registerClientViewMessages(target, next))
}
