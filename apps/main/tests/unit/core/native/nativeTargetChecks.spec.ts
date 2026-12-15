/**
 * Staging phone build 7 (2026-12-15): the checks that keep a staging phone build and a production
 * phone build apart. Bundle texts and Firebase files here are invented; the real repo is read only
 * for the committed Firebase file's project id, `package.json`, the settings example and `.gitignore`.
 */

import { execFileSync } from 'node:child_process'
import { readFileSync } from 'node:fs'
import path from 'node:path'

import { describe, expect, it } from 'vitest'

import { checkBundleTexts } from '../../../../scripts/check-native-bundle.mjs'
import {
  FIREBASE_FILE,
  checkFirebaseProject,
  projectIdFrom,
  readProjectId,
} from '../../../../scripts/firebase-project.mjs'
import { NATIVE_TARGETS } from '../../../../scripts/native-targets.mjs'

const APP = path.resolve(__dirname, '../../../..')
const STAGING = NATIVE_TARGETS.staging
const PRODUCTION = NATIVE_TARGETS.production
const INVENTED_DSN = `https://${'a'.repeat(32)}@o0.ingest.example.invalid/1`

function bundle(apiBaseUrl: string, extra = ''): string[] {
  return [`const api={baseUrl:"${apiBaseUrl}"};${extra}`, '<html><body></body></html>']
}

function plist(projectId: string): string {
  return [
    '<?xml version="1.0" encoding="UTF-8"?>',
    '<plist version="1.0"><dict>',
    '<key>API_KEY</key><string>invented-not-a-key</string>',
    `<key>PROJECT_ID</key>\n\t<string>${projectId}</string>`,
    '</dict></plist>',
  ].join('\n')
}

describe('the bundle check, staging', () => {
  it('passes a bundle with the staging address, library mentions of the bare word localhost included', () => {
    const texts = bundle(
      STAGING.apiBaseUrl,
      'd==="localhost"||x.replace(/^https?:\\/\\/localhost(:\\d+)?/,"")',
    )
    expect(checkBundleTexts('staging', texts)).toEqual([])
  })

  it('fails a bundle without the staging address', () => {
    expect(checkBundleTexts('staging', bundle('/api/v1'))).toEqual([
      `the bundle does not hold the staging API address ${STAGING.apiBaseUrl}.`,
    ])
  })

  it('fails a bundle that also holds the production API host', () => {
    const problems = checkBundleTexts(
      'staging',
      bundle(STAGING.apiBaseUrl, `"${PRODUCTION.apiBaseUrl}"`),
    )
    expect(problems).toHaveLength(1)
    expect(problems[0]).toContain(PRODUCTION.apiHost)
  })

  it('fails a bundle built against production', () => {
    const problems = checkBundleTexts('staging', bundle(PRODUCTION.apiBaseUrl))
    expect(problems).toHaveLength(2)
    expect(problems[0]).toContain('does not hold the staging API address')
    expect(problems[1]).toContain(PRODUCTION.apiHost)
  })

  it.each([
    'http://localhost:8000/api/v1',
    'http://127.0.0.1:8000/api/v1',
    'http://[::1]:8000/api/v1',
  ])('fails a bundle that holds a local address (%s)', (local) => {
    const problems = checkBundleTexts('staging', bundle(STAGING.apiBaseUrl, `"${local}"`))
    expect(problems).toHaveLength(1)
    expect(problems[0]).toContain('local address')
  })

  it('fails a bundle with a Sentry DSN, and does not print it', () => {
    const problems = checkBundleTexts('staging', bundle(STAGING.apiBaseUrl, `"${INVENTED_DSN}"`))
    expect(problems).toHaveLength(1)
    expect(problems[0]).toContain('Sentry DSN')
    expect(problems[0]).not.toContain('a'.repeat(32))
  })

  it('fails an empty build folder', () => {
    expect(checkBundleTexts('staging', [])).toEqual(['no .js or .html file found: build first.'])
  })

  it('refuses an unknown target', () => {
    expect(checkBundleTexts('stage', bundle(STAGING.apiBaseUrl))).toHaveLength(1)
  })
})

describe('the bundle check, production (the way back)', () => {
  it('passes a bundle with the production address, a Sentry DSN allowed', () => {
    expect(
      checkBundleTexts('production', bundle(PRODUCTION.apiBaseUrl, `"${INVENTED_DSN}"`)),
    ).toEqual([])
  })

  it('fails a bundle built against staging', () => {
    const problems = checkBundleTexts('production', bundle(STAGING.apiBaseUrl))
    expect(problems).toHaveLength(2)
    expect(problems[1]).toContain(STAGING.apiHost)
  })

  it('fails a production bundle that holds a local address', () => {
    expect(
      checkBundleTexts('production', bundle(PRODUCTION.apiBaseUrl, '"http://localhost:8000"')),
    ).toHaveLength(1)
  })
})

describe('the Firebase check', () => {
  it('reads only the project id of a plist', () => {
    expect(projectIdFrom(plist(STAGING.firebaseProjectId))).toBe(STAGING.firebaseProjectId)
    expect(projectIdFrom('<plist><dict></dict></plist>')).toBeNull()
  })

  it('passes the staging file for a staging build', () => {
    expect(checkFirebaseProject('staging', STAGING.firebaseProjectId)).toEqual([])
  })

  it('fails the production file for a staging build and names it', () => {
    const problems = checkFirebaseProject('staging', PRODUCTION.firebaseProjectId)
    expect(problems).toHaveLength(1)
    expect(problems[0]).toContain('the PRODUCTION Firebase file')
  })

  it('fails a missing or unknown file for a staging build', () => {
    expect(checkFirebaseProject('staging', null)).toHaveLength(1)
    expect(checkFirebaseProject('staging', 'another-project')[0]).toContain(
      'not a Firebase file we know',
    )
  })

  it('the way back: passes production for production, fails staging', () => {
    expect(checkFirebaseProject('production', PRODUCTION.firebaseProjectId)).toEqual([])
    expect(checkFirebaseProject('production', STAGING.firebaseProjectId)[0]).toContain(
      'the STAGING Firebase file',
    )
  })

  it('the repository keeps the PRODUCTION Firebase file (a committed staging file turns this red)', () => {
    expect(readProjectId(path.join(APP, FIREBASE_FILE))).toBe(PRODUCTION.firebaseProjectId)
  })
})

describe('the staging build script and its settings', () => {
  const scripts = JSON.parse(readFileSync(path.join(APP, 'package.json'), 'utf8'))
    .scripts as Record<string, string>

  it('runs every step of build:native, with the two staging checks before the .map check, which stays last', () => {
    expect(scripts['build:native']).toBe(
      'vue-tsc --noEmit && vite build --mode native-production && node scripts/check-no-sourcemaps.mjs',
    )
    expect(scripts['build:native:staging']).toBe(
      'vue-tsc --noEmit && vite build --mode native-staging' +
        ' && node scripts/check-native-bundle.mjs staging && node scripts/firebase-project.mjs --expect staging' +
        ' && node scripts/check-no-sourcemaps.mjs',
    )
  })

  it('the example names every setting the app reads, with no value', () => {
    const example = readFileSync(path.join(APP, '.env.native-staging.example'), 'utf8')
    const lines = example.split('\n').filter((line) => line.trim() !== '' && !line.startsWith('#'))
    const declared = [
      ...readFileSync(path.join(APP, 'env.d.ts'), 'utf8').matchAll(/readonly (VITE_[A-Z_]+)/g),
    ].map((m) => m[1])
    expect(declared.length).toBeGreaterThan(0)
    expect(lines.map((line) => line.split('=')[0]).sort()).toEqual([...declared].sort())
    for (const line of lines) {
      expect(line.endsWith('=')).toBe(true)
    }
  })

  it('git ignores the filled-in staging settings file and not the example', () => {
    // `git check-ignore -v` names the rule that ignores the path, and exits 1 when none does.
    // It looks at the path only; the file need not exist and is never opened.
    const rule = (file: string): string | null => {
      try {
        return execFileSync('git', ['check-ignore', '-v', file], {
          cwd: APP,
          encoding: 'utf8',
          stdio: ['ignore', 'pipe', 'ignore'],
        })
      } catch {
        return null
      }
    }
    expect(rule('.env.native-staging')).toContain(
      ':apps/main/.env.native-staging\t.env.native-staging',
    )
    expect(rule('.env.native-staging.example')).toBeNull()
  })
})
