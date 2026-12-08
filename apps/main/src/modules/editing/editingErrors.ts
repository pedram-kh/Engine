/**
 * PL-7.1 — the sentence a person sees for an editing refusal. The API sends a stable code (`EditingRefused`); the screen shows our
 * own words for it, never the server's English, so the 24 locales hold. An unknown code gets the generic sentence.
 */

import { ApiError } from '@catalyst/api-client'

export const EDITING_ERROR_KEYS: Readonly<Record<string, string>> = {
  'editing.already_taken': 'app.editing.errors.alreadyTaken',
  'editing.on_hold': 'app.editing.errors.onHold',
  'editing.not_an_editor': 'app.editing.errors.notAnEditor',
  'editing.stale': 'app.editing.errors.stale',
  'editing.not_your_job': 'app.editing.errors.notYourJob',
  'editing.limit_reached': 'app.editing.errors.limitReached',
  'editing.storage_unavailable': 'app.editing.errors.storage',
  'editing.too_large': 'app.editing.errors.tooLarge',
  not_found: 'app.editing.errors.notFound',
}

export function editingErrorKey(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.status === 429) return 'app.editing.errors.tooFast'
    const key = EDITING_ERROR_KEYS[error.code]
    if (key !== undefined) return key
  }
  return 'app.editing.errors.generic'
}

export function editingErrorCode(error: unknown): string | null {
  return error instanceof ApiError ? error.code : null
}
