#!/usr/bin/env node
/**
 * Staging phone build 7 (2026-12-15): fails when a built phone bundle points at the wrong server.
 *
 *   node scripts/check-native-bundle.mjs <staging|production> [dir ...]
 *
 * Reads every `.js` and `.html` file under the given folders (default `dist`) and fails unless:
 *  - the bundle holds the target's API address (`native-targets.mjs`);
 *  - it does NOT hold the other server's API host;
 *  - it does NOT hold a local address with a port (`localhost:8000`, `127.0.0.1:…`). Library code
 *    mentions the bare word `localhost` (link finders, URL checks), so the bare word is not a failure;
 *  - for staging only: it holds no Sentry DSN (build 7 sends nothing to Sentry; see
 *    `docs/runbooks/staging-native-build.md`, "Sentry").
 *
 * `build:native:staging` runs it with `staging`. `build:native` is left as it was; the way back to a
 * production build runs it by hand with `production` (same runbook, "How to go back").
 * It prints only addresses and file counts, never a DSN or any other value from the bundle.
 */

import { existsSync, readdirSync, readFileSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

import { NATIVE_TARGETS, otherTarget } from './native-targets.mjs'

const LOCAL_ADDRESS = /(?:localhost|127\.0\.0\.1|0\.0\.0\.0|\[::1\]):\d{2,5}/g
// A Sentry DSN: a 32-character public key before the `@` of the ingest host.
const SENTRY_DSN = /\/\/[0-9a-f]{32}@/

/** Every `.js` and `.html` file under `dir`, recursively. A missing folder has none. */
export function bundleFiles(dir) {
  if (!existsSync(dir)) {
    return []
  }
  const found = []
  for (const entry of readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, entry.name)
    if (entry.isDirectory()) {
      found.push(...bundleFiles(full))
    } else if (entry.name.endsWith('.js') || entry.name.endsWith('.html')) {
      found.push(full)
    }
  }
  return found
}

/** Returns a list of problems (empty = fine). `texts` are the bundle files' contents. */
export function checkBundleTexts(targetName, texts) {
  const target = NATIVE_TARGETS[targetName]
  if (target === undefined) {
    return [`unknown target "${targetName}": use staging or production.`]
  }
  const other = NATIVE_TARGETS[otherTarget(targetName)]
  const problems = []

  if (texts.length === 0) {
    problems.push('no .js or .html file found: build first.')
    return problems
  }
  if (!texts.some((text) => text.includes(target.apiBaseUrl))) {
    problems.push(`the bundle does not hold the ${targetName} API address ${target.apiBaseUrl}.`)
  }
  const withOther = texts.filter((text) => text.includes(other.apiHost)).length
  if (withOther > 0) {
    problems.push(
      `the bundle holds the ${otherTarget(targetName)} API host ${other.apiHost} (${withOther} file(s)).`,
    )
  }
  const local = new Set()
  for (const text of texts) {
    for (const match of text.matchAll(LOCAL_ADDRESS)) {
      local.add(match[0])
    }
  }
  if (local.size > 0) {
    problems.push(`the bundle holds a local address: ${[...local].sort().join(', ')}.`)
  }
  if (targetName === 'staging') {
    const withDsn = texts.filter((text) => SENTRY_DSN.test(text)).length
    if (withDsn > 0) {
      problems.push(
        `the bundle holds a Sentry DSN (${withDsn} file(s); not printed): leave VITE_SENTRY_DSN_APP and VITE_SENTRY_DSN_MAIN empty for staging.`,
      )
    }
  }
  return problems
}

/** Reads the folders and checks them. */
export function checkNativeBundle(targetName, dirs) {
  const texts = dirs.flatMap((dir) => bundleFiles(dir)).map((file) => readFileSync(file, 'utf8'))
  return checkBundleTexts(targetName, texts)
}

if (
  process.argv[1] !== undefined &&
  path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)
) {
  const targetName = process.argv[2] ?? ''
  const dirs = process.argv.length > 3 ? process.argv.slice(3) : ['dist']
  const problems = checkNativeBundle(targetName, dirs)
  if (problems.length > 0) {
    console.error(
      `[native] FAIL: this is not a clean ${targetName} phone bundle (${dirs.join(', ')}):`,
    )
    for (const problem of problems) {
      console.error(`  - ${problem}`)
    }
    console.error('See docs/runbooks/staging-native-build.md.')
    process.exit(1)
  }
  console.log(
    `[native] ok: ${dirs.join(', ')} holds the ${targetName} API address, not the ${otherTarget(targetName)} one, and no local address`,
  )
}
