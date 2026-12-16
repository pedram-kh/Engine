// The coverage check of the picture user guide (prompt §2 and §5g): every route and every dialog the Production Line added must have a
// screen in screens.mjs, or one written line saying why it is left out. It reads the routers and the Vue files of this checkout and
// compares them with `origin/main` (production): what is on `pl` and not on `main` is the Production Line's.
import { execFileSync } from 'node:child_process'
import { readFileSync, readdirSync, statSync, existsSync } from 'node:fs'
import { join, relative } from 'node:path'

const ROUTERS = ['apps/main/src/core/router/index.ts', 'apps/portal/src/router.ts']
const ROUTER_GLOBS = ['apps/main/src/modules', 'apps/admin/src/modules']
const VUE_ROOTS = ['apps/main/src', 'apps/portal/src', 'apps/admin/src', 'packages/client-view/src']
// A dialog, a sheet, a drawer or tabs, also when drawn as `<component :is="VDialog">`.
const SURFACE =
  /<v-dialog\b|<v-navigation-drawer\b|<v-bottom-sheet\b|<v-tabs\b|\bVDialog\b|\bVBottomSheet\b|\bVNavigationDrawer\b/g

function git(repo, args) {
  try {
    return execFileSync('git', args, {
      cwd: repo,
      encoding: 'utf8',
      stdio: ['ignore', 'pipe', 'ignore'],
      maxBuffer: 64 << 20,
    })
  } catch {
    return null
  }
}

function walk(dir, test, out = []) {
  if (!existsSync(dir)) return out
  for (const name of readdirSync(dir)) {
    if (name === 'node_modules' || name === 'dist') continue
    const p = join(dir, name)
    if (statSync(p).isDirectory()) walk(p, test, out)
    else if (test(p)) out.push(p)
  }
  return out
}

function routeNames(text) {
  return new Set([...text.matchAll(/\bname:\s*'([^']+)'/g)].map((m) => m[1]))
}

/** @returns {{ routes: {app: string, name: string}[], surfaces: string[] }} */
export function findPl(repo) {
  const files = [...ROUTERS]
  for (const root of ROUTER_GLOBS) {
    for (const p of walk(join(repo, root), (f) => /\/routes\.ts$/.test(f)))
      files.push(relative(repo, p))
  }
  const routes = []
  for (const file of files) {
    const now = routeNames(readFileSync(join(repo, file), 'utf8'))
    const before = routeNames(git(repo, ['show', `origin/main:${file}`]) ?? '')
    const app = file.split('/')[1]
    for (const n of now) if (!before.has(n)) routes.push({ app, name: n })
  }
  const surfaces = []
  for (const root of VUE_ROOTS) {
    for (const p of walk(join(repo, root), (f) => f.endsWith('.vue') && !f.endsWith('.spec.vue'))) {
      const file = relative(repo, p)
      const now = (readFileSync(p, 'utf8').match(SURFACE) ?? []).length
      if (now === 0) continue
      const before = ((git(repo, ['show', `origin/main:${file}`]) ?? '').match(SURFACE) ?? [])
        .length
      if (now > before) surfaces.push(file.split('/').pop())
    }
  }
  return { routes, surfaces: [...new Set(surfaces)].sort() }
}

/**
 * @param {string} repo
 * @param {{ routes: Record<string, string>, surfaces: Record<string, string>, out: Record<string, string> }} map  route or file → screen id, or → reason it is out
 * @param {Set<string>} built   the screen ids whose pictures this run makes
 * @param {Set<string>} known   every screen id of the plan
 * @param {{id: string, stage: string}[]} plan  every screen of the plan
 * @param {string[]} done       the stages built (ruling 8 of 2026-12-15: batch by batch): a screen of a built stage with no picture is
 *                              red; a screen of a stage not built yet is named as missing
 */
export function check(repo, map, built, known, plan, done) {
  const stageOf = new Map(plan.map((p) => [p.id, p.stage]))
  if (git(repo, ['rev-parse', '--verify', '-q', 'origin/main']) === null)
    return { red: ['origin/main is not known here: fetch it first'], lines: [] }
  const { routes, surfaces } = findPl(repo)
  const red = []
  const lines = []
  const one = (kind, key) => {
    if (map.out[key] !== undefined) {
      lines.push(`OUT   ${kind} ${key}: ${map.out[key]}`)
      return
    }
    const screen = (kind === 'route' ? map.routes : map.surfaces)[key]
    if (screen === undefined) {
      red.push(`${kind} ${key} has no screen and no written reason`)
      return
    }
    for (const id of screen.split(',')) {
      if (!known.has(id)) red.push(`${kind} ${key} names screen ${id}, which is not in the plan`)
      else if (built.has(id)) lines.push(`OK    ${kind} ${key} → ${id}`)
      else if (done.includes(stageOf.get(id)))
        red.push(`${kind} ${key} → ${id}: no picture yet, and stage ${stageOf.get(id)} is built`)
      else lines.push(`MISSING ${kind} ${key} → ${id} (stage ${stageOf.get(id)} is not built yet)`)
    }
  }
  for (const r of routes) one('route', `${r.app}:${r.name}`)
  for (const s of surfaces) one('dialog', s)
  // Every planned screen of a built stage has its picture, also the ones no route or dialog file leads to (a state, a part of a page).
  for (const p of plan)
    if (done.includes(p.stage) && !built.has(p.id))
      red.push(`screen ${p.id} of the built stage ${p.stage} has no picture`)
  for (const stage of [...new Set(plan.map((p) => p.stage))].filter((s) => !done.includes(s))) {
    const all = plan.filter((p) => p.stage === stage)
    const have = all.filter((p) => built.has(p.id)).length
    lines.push(
      `MISSING stage ${stage}: ${all.length - have} of ${all.length} screens have no picture yet (stage not built yet)`,
    )
  }
  // A map entry that the search no longer finds is stale: said, not red.
  const found = new Set([
    ...routes.map((r) => `route ${r.app}:${r.name}`),
    ...surfaces.map((s) => `dialog ${s}`),
  ])
  for (const k of Object.keys(map.routes))
    if (!found.has(`route ${k}`) && map.out[k] === undefined)
      lines.push(`STALE route ${k} is mapped but not found`)
  for (const k of Object.keys(map.surfaces))
    if (!found.has(`dialog ${k}`) && map.out[k] === undefined)
      lines.push(`STALE dialog ${k} is mapped but not found`)
  return { red, lines, counts: { routes: routes.length, surfaces: surfaces.length } }
}
