#!/usr/bin/env node
/**
 * Staging phone build 7 (2026-12-15): which Firebase project is the iOS app's Firebase file for?
 *
 *   node scripts/firebase-project.mjs                      prints the project id, nothing else
 *   node scripts/firebase-project.mjs --expect staging     the same, and fails unless it is staging's
 *   node scripts/firebase-project.mjs --expect production  the same, and fails unless it is production's
 *
 * The file is `ios/App/App/GoogleService-Info.plist`: the iOS project copies it into the app
 * (`project.pbxproj`, "GoogleService-Info.plist in Resources"). The production one is committed
 * (AH-102, plan question 14); the staging one is put in its place by hand for a staging build and
 * is never committed (`docs/runbooks/staging-native-build.md`).
 *
 * It reads only the PROJECT_ID entry and prints only that, or a project id it expected. It never
 * prints the file or any other entry (the file also holds a client API key). A file it cannot read
 * prints "unknown".
 */

import { existsSync, readFileSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

import { NATIVE_TARGETS } from './native-targets.mjs'

export const FIREBASE_FILE = 'ios/App/App/GoogleService-Info.plist'

/** The PROJECT_ID of an XML plist's text, or null. */
export function projectIdFrom(text) {
  const match = /<key>\s*PROJECT_ID\s*<\/key>\s*<string>\s*([a-z0-9-]{1,64})\s*<\/string>/.exec(
    text,
  )
  return match === null ? null : match[1]
}

/** The project id of the file at `file`, or null when it is missing or has none. */
export function readProjectId(file) {
  if (!existsSync(file)) {
    return null
  }
  return projectIdFrom(readFileSync(file, 'utf8'))
}

/** Returns a list of problems (empty = fine) for `--expect <targetName>`. */
export function checkFirebaseProject(targetName, projectId) {
  const target = NATIVE_TARGETS[targetName]
  if (target === undefined) {
    return [`unknown target "${targetName}": use staging or production.`]
  }
  if (projectId === target.firebaseProjectId) {
    return []
  }
  const known = Object.entries(NATIVE_TARGETS).find(([, t]) => t.firebaseProjectId === projectId)
  const what =
    known !== undefined
      ? `the ${known[0].toUpperCase()} Firebase file`
      : 'not a Firebase file we know'
  return [
    `the iOS Firebase file is ${what} (expected ${target.firebaseProjectId}, the ${targetName} project). Put the ${targetName} file in place first.`,
  ]
}

if (
  process.argv[1] !== undefined &&
  path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)
) {
  const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..')
  const projectId = readProjectId(path.join(root, FIREBASE_FILE))
  console.log(projectId ?? 'unknown')
  const expectAt = process.argv.indexOf('--expect')
  if (expectAt !== -1) {
    const problems = checkFirebaseProject(process.argv[expectAt + 1] ?? '', projectId)
    if (problems.length > 0) {
      console.error('')
      console.error('[firebase] FAIL: STOP. DO NOT ARCHIVE THIS BUILD.')
      for (const problem of problems) {
        console.error(`  - ${problem}`)
      }
      console.error('See docs/runbooks/staging-native-build.md.')
      process.exit(1)
    }
  }
}
