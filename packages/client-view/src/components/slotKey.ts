import type { InjectionKey } from 'vue'

/** Provided by `SectionSlot`: a section's frame calls it once the section has stopped loading (ready, error or gone). */
export const CV_SETTLE: InjectionKey<() => void> = Symbol('cv-settle')
