import { execSync } from 'node:child_process'
import { readFileSync, writeFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

import {
  API,
  ADMIN,
  Agent,
  FLAGS5,
  MAIN,
  MANAGER,
  PASSWORD,
  STAFF,
  allFlags,
  creatorEmail,
  setFlag,
  type Ids,
} from '../pl61/kit'

export {
  API,
  ADMIN,
  Agent,
  FLAGS5,
  MAIN,
  MANAGER,
  PASSWORD,
  STAFF,
  allFlags,
  creatorEmail,
  setFlag,
}

export function ids(): Ids {
  return JSON.parse(readFileSync('/tmp/pl63/ids.json', 'utf8')) as Ids
}

export const strategyBase = (i: Ids) =>
  `/agencies/${i.agency}/brands/${i.bolt}/waves/${i.wave}/strategy`

const DB = process.env.DB_DATABASE ?? 'pl63_e2e'
const API_DIR = fileURLToPath(new URL('../../../api', import.meta.url))

/** Run a small PHP script in the throwaway database (never `catalyst`) and return what it printed after `OUT=`. */
export function tinker(code: string, env: Record<string, string> = {}): string {
  if (DB === 'catalyst') throw new Error('Refusing to touch the database named "catalyst".')
  writeFileSync('/tmp/pl63/script.php', `<?php\n${code}\n`)
  const out = execSync(`php artisan tinker --execute="include '/tmp/pl63/script.php';"`, {
    cwd: API_DIR,
    encoding: 'utf8',
    env: { ...process.env, APP_ENV: 'local', CACHE_STORE: 'array', DB_DATABASE: DB, ...env },
  })
  return (
    out
      .split('\n')
      .find((l) => l.startsWith('OUT='))
      ?.slice(4) ?? ''
  )
}
