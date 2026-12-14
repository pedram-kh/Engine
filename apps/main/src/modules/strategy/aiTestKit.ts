/** PL-9.2 — fixtures for the specs of the AI drafts: a run, a page, the budget's state, a refusal, and the nodes of a page. No AI is called. */
import {
  ApiError,
  type AiDraft,
  type AiDraftPage,
  type AiRun,
  type AiStatus,
} from '@catalyst/api-client'
import { flushPromises } from '@vue/test-utils'

import { overlay } from './strategyTestKit'

export function aiRun(over: Partial<AiRun> = {}): AiRun {
  return {
    id: '01RUN000000000000000000001',
    kind: 'concepts',
    state: 'done',
    reason: null,
    asked_by: 'Sam Agency',
    asked_at: new Date().toISOString(),
    finished_at: new Date(Date.now() + 5000).toISOString(),
    with_file: false,
    ...over,
  }
}
export function aiPage(over: Partial<AiDraftPage> = {}): AiDraftPage {
  return {
    run: null,
    drafts: [],
    changed_since: false,
    approved: false,
    client_sees: false,
    closed: null,
    ...over,
  }
}
export function aiDraft(over: Partial<AiDraft> = {}): AiDraft {
  return {
    id: '01DRAFT0000000000000000001',
    kind: 'scripts',
    state: 'proposed',
    position: 1,
    persona: null,
    usp: null,
    content: {},
    edited: false,
    too_long: [],
    has_code: [],
    became: null,
    ...over,
  }
}
export function aiStatus(over: Partial<AiStatus['budget']> = {}): AiStatus {
  return {
    available: true,
    budget: {
      limit_set: true,
      nearly_used: false,
      used_up: false,
      used_cents: 120,
      limit_cents: 5000,
      ...over,
    },
    file_max_bytes: 20 * 1024 * 1024,
  }
}
export function refusal(code: string, http = 409): ApiError {
  return new ApiError({ status: http, code, message: code, details: [], requestId: null } as never)
}
/** Every element (with its test name) and every comment under `el`, in order. */
export function nodesOf(el: Element): string[] {
  const out: string[] = []
  const walk = document.createTreeWalker(el, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_COMMENT)
  while (walk.nextNode() !== null) {
    const n = walk.currentNode
    out.push(
      n instanceof Element ? n.tagName + (n.getAttribute('data-test') ?? '') : `#${n.nodeValue}`,
    )
  }
  return out
}
/** Clicks something a dialog or a menu put on the body. */
export async function press(selector: string): Promise<void> {
  const el = overlay(selector)
  if (el === null) throw new Error(`no ${selector}`)
  el.click()
  await flushPromises()
}
