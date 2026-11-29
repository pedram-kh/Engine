#!/usr/bin/env node
/**
 * `pnpm db:reset <database>` — migrate:fresh --seed on the API's connected database, guarded (PL-4.1 R4).
 *
 *  - the database name MUST be passed and MUST equal the one the API is connected to (DB_DATABASE in the environment, else apps/api/.env);
 *  - it never runs when APP_ENV is production (environment or apps/api/.env).
 */
import { execFileSync } from 'node:child_process'
import { existsSync, readFileSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const api = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../apps/api')

function fromDotEnv(key) {
  const file = path.join(api, '.env')
  if (!existsSync(file)) return undefined
  const line = readFileSync(file, 'utf8')
    .split('\n')
    .find((l) => l.startsWith(`${key}=`))
  return line === undefined
    ? undefined
    : line
        .slice(key.length + 1)
        .trim()
        .replace(/^["']|["']$/g, '')
}

const connected = process.env.DB_DATABASE ?? fromDotEnv('DB_DATABASE')
const appEnv = (process.env.APP_ENV ?? fromDotEnv('APP_ENV') ?? '').toLowerCase()
const wanted = process.argv[2]

if (appEnv === 'production') {
  console.error('db:reset refuses to run when APP_ENV is production.')
  process.exit(1)
}
if (wanted === undefined || wanted === '') {
  console.error(
    `db:reset needs the database name: pnpm db:reset <database>. The API is connected to "${connected ?? '(unknown)'}".`,
  )
  process.exit(1)
}
if (connected === undefined || wanted !== connected) {
  console.error(
    `db:reset refused: you passed "${wanted}" but the API is connected to "${connected ?? '(unknown)'}".`,
  )
  process.exit(1)
}

console.log(`db:reset: migrate:fresh --seed on database "${connected}"`)
execFileSync('php', ['artisan', 'migrate:fresh', '--seed'], { cwd: api, stdio: 'inherit' })
