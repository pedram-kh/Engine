import { computed, reactive, ref, type InjectionKey } from 'vue'

import {
  questionnaireApi,
  QuestionnaireError,
  type QFile,
  type QProgress,
  type QQuestion,
  type QState,
  type QTheirs,
} from '@/api/questionnaireApi'
import { BY_KEY, inSection, QUESTIONS, SECTIONS, type SectionKey } from '@/questionnaire/definition'

/**
 * PL-6X.1: the one questionnaire the page works on. Every question has a DRAFT (what the person sees and types) and a last-saved copy and a
 * revision; a change is saved on its own after a short pause (and at once when the field loses focus), one save per question at a time. A save
 * that finds the other person changed the same question first does NOT overwrite: it opens the conflict (their text and name; "Keep mine" or
 * "Use theirs"). A refusal of the value itself (a link that is not https, a number out of range) stays under that field.
 */
export type SaveStatus = 'idle' | 'saving' | 'saved' | 'error'

export interface Conflict {
  key: string
  mine: unknown
  theirs: QTheirs
}

export const QUESTIONNAIRE_KEY: InjectionKey<Questionnaire> = Symbol('questionnaire')

const PAUSE_MS = 800
const RETRY_MS = 5000

const same = (a: unknown, b: unknown): boolean =>
  JSON.stringify(a ?? null) === JSON.stringify(b ?? null)

export function useQuestionnaire(
  api: Pick<typeof questionnaireApi, 'load' | 'answer' | 'submit'> = questionnaireApi,
) {
  const state = ref<QState | null>(null)
  const loading = ref(true)
  const loadFailed = ref(false)
  const missing = ref(false)

  const drafts = reactive<Record<string, unknown>>({})
  const revisions: Record<string, number> = {}
  const saved: Record<string, unknown> = {}
  const inflight = new Set<string>()
  const dirtyAgain = new Set<string>()
  const timers = new Map<string, ReturnType<typeof setTimeout>>()
  const blocked = new Set<string>()

  const status = ref<SaveStatus>('idle')
  const savedAt = ref<number | null>(null)
  const fieldErrors = reactive<Record<string, string>>({})
  const conflict = ref<Conflict | null>(null)
  const submitting = ref(false)
  const submitFailed = ref(false)

  function adopt(q: QQuestion): void {
    revisions[q.key] = q.revision
    saved[q.key] = q.value ?? null
  }

  function replaceQuestion(q: QQuestion): void {
    const s = state.value
    if (s === null) return
    const i = s.questions.findIndex((x) => x.key === q.key)
    if (i >= 0) s.questions[i] = q
  }

  function takeState(s: QState, keepDrafts: boolean): void {
    state.value = s
    for (const q of s.questions) {
      if (keepDrafts && (timers.has(q.key) || inflight.has(q.key) || blocked.has(q.key))) continue
      adopt(q)
      drafts[q.key] = q.value ?? null
    }
  }

  async function load(): Promise<void> {
    loading.value = true
    loadFailed.value = false
    try {
      const s = await api.load()
      if (s === null || s.state === 'unsent') {
        missing.value = true
        state.value = null
      } else {
        missing.value = false
        takeState(s, false)
      }
    } catch {
      loadFailed.value = true
    } finally {
      loading.value = false
    }
  }

  /** The person typed or picked: keep it and save it after the pause. */
  function set(key: string, value: unknown): void {
    drafts[key] = value
    delete fieldErrors[key]
    if (blocked.has(key)) return
    const t = timers.get(key)
    if (t !== undefined) clearTimeout(t)
    timers.set(
      key,
      setTimeout(() => void flush(key), PAUSE_MS),
    )
  }

  /** Save now (the field lost focus, the person moved on, or the pause ended). */
  async function flush(key: string): Promise<void> {
    const t = timers.get(key)
    if (t !== undefined) clearTimeout(t)
    timers.delete(key)
    if (blocked.has(key)) return
    if (inflight.has(key)) {
      dirtyAgain.add(key)
      return
    }
    const value = drafts[key] ?? null
    if (same(value, saved[key])) return
    inflight.add(key)
    status.value = 'saving'
    try {
      const r = await api.answer(key, value, revisions[key] ?? 0)
      revisions[key] = r.question.revision
      saved[key] = value
      replaceQuestion(r.question)
      if (state.value !== null) {
        state.value.progress = r.progress
        state.value.state = r.state
      }
      delete fieldErrors[key]
      status.value = 'saved'
      savedAt.value = Date.now()
    } catch (e) {
      if (
        e instanceof QuestionnaireError &&
        e.status === 409 &&
        e.code === 'answer_changed' &&
        e.theirs !== null
      ) {
        blocked.add(key)
        conflict.value = { key, mine: value, theirs: e.theirs }
        status.value = 'idle'
      } else if (e instanceof QuestionnaireError && e.status === 422) {
        fieldErrors[key] = e.code ?? 'answer_invalid'
        status.value = 'idle'
      } else {
        status.value = 'error'
        timers.set(
          key,
          setTimeout(() => void flush(key), RETRY_MS),
        )
      }
    } finally {
      inflight.delete(key)
      if (dirtyAgain.delete(key)) void flush(key)
    }
  }

  async function flushAll(): Promise<void> {
    await Promise.all([...timers.keys()].map((k) => flush(k)))
    while (inflight.size > 0) await new Promise((r) => setTimeout(r, 30))
  }

  /** "Keep mine": save my text on top of theirs (their revision becomes my base). */
  async function keepMine(): Promise<void> {
    const c = conflict.value
    if (c === null) return
    revisions[c.key] = c.theirs.revision
    saved[c.key] = c.theirs.value ?? null
    blocked.delete(c.key)
    conflict.value = null
    await flush(c.key)
  }

  /** "Use theirs": drop my text, show theirs. */
  function useTheirs(): void {
    const c = conflict.value
    if (c === null) return
    revisions[c.key] = c.theirs.revision
    saved[c.key] = c.theirs.value ?? null
    drafts[c.key] = c.theirs.value ?? null
    blocked.delete(c.key)
    conflict.value = null
    void reloadQuietly()
  }

  /** Reads the questionnaire again without touching what is being typed. */
  async function reloadQuietly(): Promise<void> {
    try {
      const s = await api.load()
      if (s !== null && s.state !== 'unsent') takeState(s, true)
    } catch {
      /* the page keeps what it has */
    }
  }

  async function submit(): Promise<boolean> {
    submitting.value = true
    submitFailed.value = false
    try {
      await flushAll()
      const s = await api.submit()
      takeState(s, true)
      return true
    } catch {
      submitFailed.value = true
      return false
    } finally {
      submitting.value = false
    }
  }

  /** A file was added or removed: the question's files and the progress come from a fresh read. */
  async function filesChanged(): Promise<void> {
    await reloadQuietly()
  }

  function addFile(key: string, file: QFile): void {
    const q = state.value?.questions.find((x) => x.key === key)
    if (q !== undefined && !q.files.some((f) => f.id === file.id)) q.files.push(file)
    void reloadQuietly()
  }

  const question = (key: string): QQuestion | undefined =>
    state.value?.questions.find((q) => q.key === key)
  const progress = computed<QProgress | null>(() => state.value?.progress ?? null)

  /** "Needs answer" questions of one section: the required ones that are not answered. */
  function missingIn(section: string): string[] {
    return inSection(section)
      .filter((d) => d.required && question(d.key)?.answered !== true)
      .map((d) => d.key)
  }
  const skippedIn = (section: string): string[] =>
    inSection(section)
      .filter((d) => !d.required && question(d.key)?.answered !== true)
      .map((d) => d.key)

  /** People of the brand, other than the signed-in one, who answered something in the section. */
  function othersIn(section: string): string[] {
    const names: string[] = []
    for (const d of inSection(section)) {
      const w = question(d.key)?.answered_by
      if (
        w !== null &&
        w !== undefined &&
        !w.mine &&
        !w.former &&
        w.name !== null &&
        !names.includes(w.name)
      )
        names.push(w.name)
    }
    return names
  }

  /** The first section that still needs an answer (or the review step when none does). */
  function firstOpenSection(): SectionKey | 'review' {
    for (const s of SECTIONS) if (missingIn(s).length > 0) return s
    return 'review'
  }

  function dispose(): void {
    for (const t of timers.values()) clearTimeout(t)
    timers.clear()
  }

  return reactive({
    state,
    loading,
    loadFailed,
    missing,
    drafts,
    status,
    savedAt,
    fieldErrors,
    conflict,
    submitting,
    submitFailed,
    progress,
    load,
    set,
    flush,
    flushAll,
    keepMine,
    useTheirs,
    submit,
    filesChanged,
    addFile,
    question,
    missingIn,
    skippedIn,
    othersIn,
    firstOpenSection,
    dispose,
    total: QUESTIONS.length,
    defOf: (key: string) => BY_KEY[key],
  })
}

export type Questionnaire = ReturnType<typeof useQuestionnaire>
