import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

import type { Page } from '@playwright/test'

/** The E2E-only password of every walk account in the throwaway `pl71_e2e` database (a test value; never used anywhere else). */
export const E2E_PASSWORD = 'Pl71-e2e-walk-only-9'

export const EDNA = 'edna@pl71-walk.example.test'
export const ELI = 'eli@pl71-walk.example.test'
export const STAFF = 'staff@pl32-walk.local'

export interface Ids {
  agencyA: string
  agencyB: string
  edna: string
  bea: string
  filipJob: string
  hanaJob: string
}

export function ids(): Ids {
  return JSON.parse(readFileSync('/tmp/pl71/ids.json', 'utf8')) as Ids
}

export async function signInMain(page: Page, email: string): Promise<void> {
  await page.goto('/sign-in')
  await page.locator('[data-test="sign-in-email"] input').fill(email)
  await page.locator('[data-test="sign-in-password"] input').fill(E2E_PASSWORD)
  await page.locator('[data-test="sign-in-submit"]').click()
  await page.waitForURL((u) => !u.pathname.startsWith('/sign-in'), { timeout: 30_000 })
}

const DUMMY = '01HZZZZZZZZZZZZZZZZZZZZZZZ'

/**
 * Every address of the agency shell (each route whose guards carry `requireAgencyMember`, named `requireNotEditor` before the walk
 * fix A1), read from the router file itself so a new agency route is covered without editing this spec. A child path is joined to
 * its parent; every `:param` becomes a made-up ULID.
 */
export function agencyAddresses(): string[] {
  return addressesCarrying('requireAgencyMember')
}

/** Every address of the editor workspace (each route whose guards carry `requireEditor`). */
export function editorAddresses(): string[] {
  return addressesCarrying('requireEditor')
}

function addressesCarrying(guard: string): string[] {
  const source = readFileSync(
    fileURLToPath(new URL('../../src/modules/auth/routes.ts', import.meta.url)),
    'utf8',
  )
  const out: string[] = []
  let parent = ''
  const re = /path: '([^']*)'/g
  const hits = [...source.matchAll(re)]
  hits.forEach((m, i) => {
    const path = m[1] ?? ''
    if (path.startsWith('/')) parent = path
    const end = hits[i + 1]?.index ?? source.length
    const block = source.slice(m.index ?? 0, end)
    if (!block.includes(`'${guard}'`)) return
    const full = path.startsWith('/') ? path : `${parent}/${path}`
    out.push(full.replace(/:[A-Za-z]+/g, DUMMY))
  })
  return out
}
