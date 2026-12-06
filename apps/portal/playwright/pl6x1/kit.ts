import { readFileSync } from 'node:fs'

import type { APIRequestContext } from '@playwright/test'

import { API } from '../fixtures/stack'
import { ADMIN, Agent, MAIN, creatorEmail } from '../pl61/kit'
import { ANNA, BEN, DORA, portalKey } from '../pl51/kit'

export { ADMIN, ANNA, Agent, BEN, DORA, MAIN, creatorEmail, portalKey }

export const FLAGS = [
  'waves_enabled',
  'strategy_enabled',
  'creators_scripts_enabled',
  'portal_enabled',
  'handoff_enabled',
  'client_onboarding_enabled',
] as const

const HEADERS = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }

/** One flag, on or off, through the test helpers of the throwaway API. */
export async function setFlag(
  request: APIRequestContext,
  flag: (typeof FLAGS)[number],
  on: boolean,
): Promise<void> {
  const url = `${API}/_test/feature-flag/${flag}`
  const res = on
    ? await request.post(url, { headers: HEADERS })
    : await request.delete(url, { headers: HEADERS })
  if (res.status() !== 200) throw new Error(`flag ${flag} -> ${res.status()}`)
}

export async function allFlags(request: APIRequestContext, on: boolean): Promise<void> {
  for (const f of FLAGS) await setFlag(request, f, on)
}

export interface Ids {
  agency: string
  bolt: string
  snacks: string
  wave: string
  wave2: string
  /** First name -> creator ulid. */
  creators: Record<string, string>
}

export function ids(): Ids {
  return JSON.parse(readFileSync('/tmp/pl6x1/ids.json', 'utf8')) as Ids
}
