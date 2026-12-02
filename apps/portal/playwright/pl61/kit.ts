import { readFileSync } from 'node:fs'

import type { APIRequestContext } from '@playwright/test'

import { API } from '../fixtures/stack'
import { ADMIN, Agent, MAIN, PASSWORD, STAFF } from '../pl51/kit'

export { ADMIN, Agent, API, MAIN, PASSWORD, STAFF }

/** The manager account of the walk data (admin and manager may tell people they were not selected; staff may not). */
export const MANAGER = 'manager@pl32-walk.local'

export const FLAGS5 = [
  'waves_enabled',
  'strategy_enabled',
  'creators_scripts_enabled',
  'portal_enabled',
  'handoff_enabled',
] as const

const HEADERS = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }

/** One flag, on or off, through the test helpers of the throwaway API. */
export async function setFlag(
  request: APIRequestContext,
  flag: (typeof FLAGS5)[number],
  on: boolean,
): Promise<void> {
  const url = `${API}/_test/feature-flag/${flag}`
  const res = on
    ? await request.post(url, { headers: HEADERS })
    : await request.delete(url, { headers: HEADERS })
  if (res.status() !== 200) throw new Error(`flag ${flag} -> ${res.status()}`)
}

export async function allFlags(request: APIRequestContext, on: boolean): Promise<void> {
  for (const f of FLAGS5) await setFlag(request, f, on)
}

export interface Ids {
  agency: string
  bolt: string
  wave: string
  waveCampaign: string
  normalCampaign: string
  /** First name -> creator ulid (Tomáš, Nina, Astrid, Katarína, Lucia, Martin, Jana, Eva). */
  creators: Record<string, string>
}

export function ids(): Ids {
  return JSON.parse(readFileSync('/tmp/pl61/ids.json', 'utf8')) as Ids
}

export const strategyBase = (i: Ids) =>
  `/agencies/${i.agency}/brands/${i.bolt}/waves/${i.wave}/strategy`

export const creatorEmail = (first: string): string =>
  `${first
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()}@pl32-walk.local`
