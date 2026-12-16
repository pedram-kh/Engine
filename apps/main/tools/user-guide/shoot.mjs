// The picture user guide: takes the pictures, draws the numbers, writes the descriptions. Started by make.sh, never alone: it needs the
// guide's own servers (main app 5173, portal 5175, API 8000) and its mail catcher, and the password and ids files make.sh writes.
//
//   node shoot.mjs coverage        the checks before any picture: the marker colour (ruling 1) and the coverage of the PL screens
//   node shoot.mjs seed-steps      the steps the example must be brought to, in order, for the screens this run builds
//   node shoot.mjs shoot <step>    the pictures that need the example at that step
//   node shoot.mjs readmes         the stage READMEs and the main README
//
// The rulings of 2026-12-15 it follows (docs/user-guide/PLAN.md, "Rulings for the batches"):
//   1. the numbers and frames are drawn in MARK (colours.mjs), a colour the product never draws with; checked before every run;
//   2. no picture is taller than about one and a half screens (1500 at 1600 wide, 1000 at 390 wide): a longer page is cut into parts
//      along its own sections (a, b, ...), the numbers continuing; a repeated pattern is shown twice and the rest left out, with a note;
//   3. every control on the screen (button, link, field, switch, tab, menu) has a number or a line under "Also on this screen"; the run
//      is red when one has neither. The frame (side menu, top bar, bell, the person's menu, the portal's tabs) has its own pictures;
//   4. the numbers go top to bottom, then left to right, as the eye reads the picture;
//   5. who may use the controls is said once, under "Who uses it"; a number's line says it only where it differs;
//   7. every control that opens a dialog, a drawer or a menu is opened once in the run and closed again (destructive ones only to their
//      confirm box, then cancelled): a label that no longer opens anything makes the run red.
// Red (exit 1) also when: a screen does not open, a control is not on it, a label is not the one written in screens.mjs, a number cannot
// be placed without covering a control, or the page shows an e-mail address that is not an invented one, or a real company name.
import { createRequire } from 'node:module'
import { mkdirSync, readFileSync, readdirSync, realpathSync, rmSync, writeFileSync } from 'node:fs'
import { dirname, join, relative } from 'node:path'
import { fileURLToPath } from 'node:url'
import { BUILT, COVERAGE, DONE, MAIN_README, PLAN, READMES, STAGES } from './screens.mjs'
import { check } from './coverage.mjs'
import { EDGE, INK, MARK, markProblems } from './colours.mjs'

const HERE = dirname(fileURLToPath(import.meta.url))
// `UG_REPO`: make.sh runs a copy of these scripts taken at its start (a stage file being written meanwhile does not change the run).
const REPO = process.env.UG_REPO ?? join(HERE, '..', '..', '..', '..')
const OUT = join(REPO, 'docs', 'user-guide')
const MAIN = 'http://127.0.0.1:5173'
const PORTAL = 'http://127.0.0.1:5175'
// The platform admin's app (08-20, 10-12, 10-13; batch C).
const ADMIN = 'http://127.0.0.1:5174'
/** Where each app of a screen's `signIn.app` is served. */
const BASE = { main: MAIN, portal: PORTAL, admin: ADMIN }
const DOMAIN = '@guide.example.test'
const ALLOWED_ADDRESS = /^[a-z0-9._-]+@[a-z0-9.-]+\.example\.test$/i
const REAL_NAMES = /\b(Bolt Food|Glovo)\b/i
const PROBE = process.env.UG_PROBE === '1'
const ONLY = (process.env.UG_ONLY ?? '')
  .split(',')
  .map((s) => s.trim())
  .filter(Boolean)
/** The height a picture may have, in the page's own pixels (ruling 2). */
const MAX_HEIGHT = { wide: 1500, phone: 1000 }
/**
 * Ruling c of 2026-12-16 (the reviewer, on 07-02b): no picture smaller than about 600 by 300. A part that small is shown inside its
 * surrounding card or panel: the cut to the content stops at this size where the page has more around it (at a phone's width, the
 * height only), and the after-check is red where it could not.
 */
const MIN_SIZE = { width: 600, height: 300 }

/** The frame of each app: around every page, explained once per reader in its own picture (ruling 3), not numbered on a screen. */
const FRAME = [
  '[data-test="agency-sidebar"]',
  '[data-test="agency-topbar"]',
  '[data-test="editor-sidebar"]',
  '[data-test="editor-topbar"]',
  '[data-test="creator-topbar"]',
  '[data-test="creator-bottom-nav"]',
  '[data-test="portal-header"]',
].join(',')
/** Ruling H2 (2026-12-16): a picture whose sides show nothing for this share of its width or more is cut to the content's column. */
const EMPTY_SIDES = 1 / 3
/** The page's own content inside the frame. */
const CONTENT =
  '[data-test="agency-main"],[data-test="editor-main"],[data-test="creator-main"],main.portal-main'
/** What counts as a control for ruling 3. */
const INTERACTIVE = [
  'a[href]',
  'button',
  'input:not([type=hidden])',
  'textarea',
  'select',
  'summary',
  'video[controls]',
  '[role=button]',
  '[role=link]',
  '[role=tab]',
  '[role=switch]',
  '[role=checkbox]',
  '[role=radio]',
  '[role=menuitem]',
  '[role=option]',
  '[role=combobox]',
  '[role=slider]',
  '[contenteditable=""]',
  '[contenteditable=true]',
  '[tabindex]:not([tabindex="-1"])',
].join(',')

const byId = new Map(PLAN.map((p) => [p.id, p]))
const folder = (stage) => {
  const s = STAGES.find(([n]) => n === stage)
  return `${s[0]}-${s[1]}`
}
const fileOf = (id, part = '') => `${byId.get(id).nn}${part}-${byId.get(id).name}`
// `UG_STAGE` (make.sh --stage NN): the screens of one stage only, a helper's turn (Pedram's ruling of 2026-12-16).
const STAGE = process.env.UG_STAGE ?? ''
const built = () =>
  Object.keys(BUILT).filter(
    (id) =>
      (ONLY.length === 0 || ONLY.includes(id)) && (STAGE === '' || id.startsWith(`${STAGE}-`)),
  )

/** A message with every query string hidden: an address in an error (an invitation's link, 08-02) never prints its token. */
const hidden = (text) => String(text).replace(/\?[^\s'"<>)]*/g, '?(hidden)')

function die(msg) {
  console.error(`RED: ${hidden(msg)}`)
  process.exit(1)
}

// ---- the checks before any picture ------------------------------------------------------------------------------------------
function coverage() {
  const colour = markProblems(REPO)
  if (colour.problems.length > 0)
    die(`the marker colour (ruling 1):\n  ${colour.problems.join('\n  ')}`)
  console.log(
    `Marker colour ${MARK}: drawn by nothing in the product (${colour.count} colours read; the nearest, ${colour.nearest.p.hex}, is ${colour.nearest.d.toFixed(1)} away).`,
  )
  const r = check(
    REPO,
    COVERAGE,
    new Set(Object.keys(BUILT)),
    new Set(PLAN.map((p) => p.id)),
    PLAN,
    DONE,
  )
  for (const l of r.lines) console.log(l)
  for (const [k, why] of Object.entries(COVERAGE.outByHand))
    console.log(`OUT   (by hand) ${k}: ${why}`)
  if (r.counts)
    console.log(
      `Found on pl and not on main: ${r.counts.routes} routes, ${r.counts.surfaces} dialog files.`,
    )
  if (r.red.length > 0 && ONLY.length === 0 && STAGE === '')
    die(`coverage:\n  ${r.red.join('\n  ')}`)
  if (r.red.length > 0)
    console.log(
      `NOTE  coverage is red (${r.red.length}); not stopping: ${STAGE ? `--stage ${STAGE}` : 'UG_ONLY'} run`,
    )
  else
    console.log(
      `Coverage: green. Stages built: ${DONE.join(', ')}; the others are named as missing.`,
    )
}

// ---- the browser -----------------------------------------------------------------------------------------------------------
const require = createRequire(join(REPO, 'apps', 'main', 'package.json'))
const { chromium } = require('@playwright/test')

function secret() {
  return readFileSync(process.env.UG_PW_FILE, 'utf8').trim()
}
function ids() {
  return JSON.parse(readFileSync(process.env.UG_IDS, 'utf8'))
}

/**
 * The current 6-digit code of a person with two-step sign-in (Ada and Pat, from the step "pool": batch C), from the product's own
 * test-only route `POST /api/v1/_test/totp`, as the product's end-to-end tests get it (admin-sign-in.spec.ts). The route exists only
 * on a local server started with a test-helper token: make.sh makes one for each run, in its private folder. Typed, never printed.
 */
async function totpFor(address) {
  const token = readFileSync(process.env.UG_TEST_TOKEN_FILE, 'utf8').trim()
  const r = await fetch('http://127.0.0.1:8000/api/v1/_test/totp', {
    method: 'POST',
    headers: {
      'content-type': 'application/json',
      accept: 'application/json',
      'X-Test-Helper-Token': token,
    },
    body: JSON.stringify({ email: address }),
  })
  if (!r.ok)
    die(
      `the two-step sign-in code of ${address} could not be had from the guide's own server (${r.status})`,
    )
  return (await r.json()).data.code
}

/**
 * Presses the sign-in page's submit and waits for the API's answer to it. The product allows 10 requests a minute from one address to
 * its sign-in routes (`auth-ip`, IdentityServiceProvider), and every page of the agency app asks one of them (impersonation/status);
 * the guide's browsers all come from 127.0.0.1, so a sign-in after many pages can be refused (429). Then the run waits the time the
 * API names, says so, and presses again (twice at most). Nothing is changed in the product's limit.
 */
async function submitSignIn(page, who, fill = null) {
  for (let attempt = 0; attempt < 3; attempt++) {
    // `fill`: typed again before each press (a two-step code is fetched afresh: one from before a wait may be out of date).
    if (fill) await fill()
    const answer = page.waitForResponse(
      (r) => r.request().method() === 'POST' && /\/auth\/login$/.test(new URL(r.url()).pathname),
      { timeout: 30_000 },
    )
    await page.locator('button[type=submit]').click()
    const r = await answer
    if (r.status() !== 429) return
    const wait = Math.min(65, Number(r.headers()['retry-after'] ?? 60) + 1)
    console.log(
      `NOTE  ${who}'s sign-in waited ${wait} s: the API allows 10 sign-in requests a minute from one address, and the guide's browsers share one`,
    )
    await page.waitForTimeout(wait * 1000)
  }
  die(`${who}'s sign-in was refused three times by the API's limit of sign-in requests`)
}

async function signInMain(page, who, base = MAIN) {
  await page.goto(`${base}/sign-in`)
  await page.locator('input[type=email]').fill(`${who}${DOMAIN}`)
  await page.locator('input[type=password]').fill(secret())
  await submitSignIn(page, who)
  // With two-step sign-in on, the same page asks for the code in place (main and admin apps alike).
  const code = page
    .locator('[data-test="sign-in-totp"] input, input[data-test="sign-in-totp"]')
    .first()
  const asked = await Promise.race([
    page
      .waitForURL((u) => !u.pathname.startsWith('/sign-in'), { timeout: 30_000 })
      .then(() => false),
    code.waitFor({ state: 'visible', timeout: 30_000 }).then(() => true),
  ])
  if (!asked) return
  await submitSignIn(page, who, async () => code.fill(await totpFor(`${who}${DOMAIN}`)))
  await page.waitForURL((u) => !u.pathname.startsWith('/sign-in'), { timeout: 30_000 })
}

async function portalCode(address) {
  const mail = process.env.UG_MAIL
  for (let i = 0; i < 40; i++) {
    const found = await (
      await fetch(`${mail}/api/v1/search?query=${encodeURIComponent(`to:"${address}"`)}`)
    ).json()
    const id = found.messages?.[0]?.ID
    if (id) {
      const msg = await (await fetch(`${mail}/api/v1/message/${id}`)).json()
      const m = /Your code is:\s*#?\s*(\d{6})\b/.exec(msg.Text ?? '')
      if (m) return m[1]
    }
    await new Promise((r) => setTimeout(r, 500))
  }
  die("the portal sign-in code did not arrive in the guide's mail catcher")
}

/** The first link in the newest e-mail to `address` whose address matches `pattern`, from the guide's own mail catcher. */
async function mailLink(address, pattern) {
  const mail = process.env.UG_MAIL
  for (let i = 0; i < 40; i++) {
    const found = await (
      await fetch(`${mail}/api/v1/search?query=${encodeURIComponent(`to:"${address}"`)}`)
    ).json()
    for (const m of found.messages ?? []) {
      const msg = await (await fetch(`${mail}/api/v1/message/${m.ID}`)).json()
      const link = (`${msg.Text ?? ''} ${msg.HTML ?? ''}`.match(/https?:\/\/[^\s"'<>)]+/g) ?? [])
        .map((l) => l.replace(/&amp;/g, '&'))
        .find((l) => pattern.test(l))
      if (link) return link
    }
    await new Promise((r) => setTimeout(r, 500))
  }
  die(`no e-mail to ${address} with the link wanted arrived in the guide's mail catcher`)
}

async function signInPortal(page, key, address) {
  const mail = process.env.UG_MAIL
  await fetch(`${mail}/api/v1/messages`, { method: 'DELETE' })
  await page.goto(`${PORTAL}/b/${key}`)
  await page.locator('[data-test="signin-email"] input').fill(address)
  await page.locator('[data-test="signin-send"]').click()
  const code = await portalCode(address)
  await page.locator('[data-test="code-input"] input').fill(code)
  await page.locator('[data-test="home-heading"]').waitFor({ timeout: 30_000 })
}

/**
 * A portal person signs in by a code from the e-mail, and the product sends at most 3 codes to one address in 10 minutes
 * (config/portal.php, `code.limits`). So each portal person signs in once in a run of this script; the next screens of that person
 * start from the same session (its cookies), on Home first, as after a sign-in.
 */
const portalSessions = new Map()

/** A fresh context of `browser`, signed in to the portal as `address` (once per run; afterwards the session is reused), on Home. */
async function portalContext(browser, options, key, address) {
  const kept = portalSessions.get(address)
  const ctx = await browser.newContext(kept ? { ...options, storageState: kept } : options)
  const page = await ctx.newPage()
  if (kept) {
    await page.goto(`${PORTAL}/b/${key}/home`)
    await page.locator('[data-test="home-heading"]').waitFor({ timeout: 30_000 })
  } else {
    await signInPortal(page, key, address)
    portalSessions.set(address, await ctx.storageState())
  }
  return { ctx, page }
}

/**
 * The same for the agency app: its sign-in allows 5 tries for one address in a minute (the `auth-login-email` limit), and one stage has
 * more pictures of one person than that. Each person signs in once in a run of this script; the next screens reuse the session.
 */
const mainSessions = new Map()

/** A fresh context of `browser`, signed in to the agency app as `who` (once per run; afterwards the session is reused). */
async function mainContext(browser, options, who, base = MAIN) {
  // The admin app signs in the same way: e-mail and password, then the two-step code for a person who has it (Ada, Pat: totpFor).
  const key = `${base} ${who}`
  const kept = mainSessions.get(key)
  const ctx = await browser.newContext(kept ? { ...options, storageState: kept } : options)
  const page = await ctx.newPage()
  if (!kept) {
    await signInMain(page, who, base)
    mainSessions.set(key, await ctx.storageState())
  }
  return { ctx, page }
}

/** The words a control shows or is named by, as a reader (or a screen reader) meets them; `firstLine`: its first line only. */
function labelOf(el, firstLine) {
  const clean = (s) => (s ?? '').replace(/\s+/g, ' ').trim()
  const aria =
    el.getAttribute('aria-label') ?? el.querySelector('[aria-label]')?.getAttribute('aria-label')
  const field = el.matches('input,textarea,select') ? el : el.querySelector('input,textarea,select')
  if (field && field.type !== 'checkbox' && field.type !== 'radio' && field.type !== 'file') {
    // A floating field label is drawn twice, one copy hidden (its innerText is then empty): the first with words is taken.
    const labels = [...(field.labels ?? []), ...el.querySelectorAll('label')]
    const byLabel =
      labels.map((l) => clean(l.innerText)).find((t) => t !== '') ??
      labels.map((l) => clean(l.textContent)).find((t) => t !== '')
    return clean(
      field.getAttribute('aria-label') ?? byLabel ?? field.getAttribute('placeholder') ?? aria,
    )
  }
  const text = clean(
    firstLine ? (el.innerText ?? '').split('\n').find((l) => l.trim() !== '') : el.innerText,
  )
  return text !== '' ? text : clean(aria ?? el.getAttribute('title'))
}

/**
 * A repeated pattern (Hook B and C after Hook A, lines 3 to 5 after line 2) is shown twice; the rest is left out of the picture, for the
 * picture only, and a note of the guide says so where they were. Returns how many were left out of each.
 */
function leaveOut({ repeats, mark, edge }) {
  const out = []
  for (const r of repeats) {
    const all = [...document.querySelectorAll(r.sel)].filter(
      (e) => e.getBoundingClientRect().height > 0,
    )
    const gone = all.slice(r.keep)
    for (const e of gone) e.style.setProperty('display', 'none', 'important')
    if (gone.length > 0) {
      const note = document.createElement('div')
      note.setAttribute('data-guide-note', '')
      note.textContent = `Guide: ${r.say}`
      Object.assign(note.style, {
        border: `2px dashed ${mark}`,
        boxShadow: `0 0 0 1px ${edge}`,
        background: '#111',
        color: '#fff',
        font: '600 13px/18px system-ui, sans-serif',
        padding: '8px 12px',
        margin: '8px 0',
        borderRadius: '6px',
      })
      all[r.keep - 1].after(note)
    }
    out.push(gone.length)
  }
  return out
}

/**
 * A whole-page picture keeps a pinned bar where the screen was: a phone's bottom menu would land in the middle of a tall page, and the
 * side menu would stop at the first screen's height. This lays each pinned element on the page instead (top bars at the top, bottom bars
 * at the bottom, full-height side menus the whole height), for the picture only; nothing is sent to the server.
 */
function unpinBars() {
  const vh = window.innerHeight
  window.scrollTo(0, 0)
  const pinned = [...document.querySelectorAll('body *')].filter((el) => {
    if (getComputedStyle(el).position !== 'fixed') return false
    const r = el.getBoundingClientRect()
    return r.width > 0 && r.height > 0
  })
  const docH = document.documentElement.scrollHeight
  for (const el of pinned) {
    const r = el.getBoundingClientRect()
    // A pinned element wholly outside the screen (a closed drawer, slid out of it at the side) is not on the screen: laid on the page,
    // it would widen the picture and show; it is hidden instead, for the picture only, and its controls are not on the screen either.
    if (r.right <= 0 || r.left >= window.innerWidth || r.bottom <= 0 || r.top >= vh) {
      el.style.setProperty('visibility', 'hidden', 'important')
      el.setAttribute('data-guide-offscreen', '')
      continue
    }
    const tall = r.height >= vh - 2
    const want = !tall && r.top > vh / 2 ? docH - r.height : r.top
    el.style.setProperty('position', 'absolute', 'important')
    el.setAttribute('data-guide-pinned', '') // still a layer over the page, for what a badge may cover (pageInk)
    el.style.setProperty('bottom', 'auto', 'important')
    if (tall) el.style.setProperty('height', `${docH - r.top}px`, 'important')
    const now = el.getBoundingClientRect().top + window.scrollY
    const top = parseFloat(getComputedStyle(el).top) || 0
    el.style.setProperty('top', `${top + (want - now)}px`, 'important')
  }
  // A sticky element (the questionnaire's list of sections, which follows the scroll) would move with the scrolling the run does to
  // find each control, away from its number: it is laid where the page puts it without the scroll, for the picture only.
  for (const el of document.querySelectorAll('body *'))
    if (getComputedStyle(el).position === 'sticky')
      el.style.setProperty('position', 'static', 'important')
  return pinned.length
}

/**
 * Ruling 3: every control in the screen's part of the page (the frame left out, or the frame only on a frame picture, or only inside the
 * dialog) must be numbered or under "Also on this screen". Returns the ones that are neither, described for the run's log.
 */
/**
 * The page's title row (ruling 2, 2026-12-16): its heading row (and its tabs, where the screen names them in `titleRow`). Marked
 * `data-guide-title`; without `titleRow`, the row of the page's first heading outside the frame and outside a dialog. Returns the
 * selectors of `titleRow` that matched nothing.
 */
function markTitleRow({ sels, frame }) {
  const visible = (e) => {
    const r = e.getBoundingClientRect()
    return (
      r.width > 0 &&
      r.height > 0 &&
      e.checkVisibility({ opacityProperty: true, visibilityProperty: true })
    )
  }
  if (sels) {
    const missing = []
    for (const sel of sels) {
      const e = [...document.querySelectorAll(sel)].find(visible)
      if (e) e.setAttribute('data-guide-title', '')
      else missing.push(sel)
    }
    return missing
  }
  const h1 = [...document.querySelectorAll('h1')].find(
    (e) =>
      visible(e) &&
      !e.closest(frame) &&
      !e.closest('[role=dialog], .v-overlay, [data-guide-layer], [data-guide-note]'),
  )
  if (h1)
    (h1.closest('[data-test="agency-page-header"], header') ?? h1).setAttribute(
      'data-guide-title',
      '',
    )
  return []
}

function unaccounted({ interactive, frame, content, scope, frameOnly, ignore, alsoIn, within }) {
  const root = scope ? document.querySelector(scope) : document.body
  if (!root) return [{ what: `the screen's scope ${scope} is not on the page` }]
  // `alsoIn`: the page's title row, shown above a picture of one section (ruling 2, 2026-12-16): its controls are in the picture.
  const all = new Set(root.querySelectorAll(interactive))
  if (alsoIn)
    for (const r of document.querySelectorAll(alsoIn))
      for (const e of [r, ...r.querySelectorAll(interactive)])
        if (e.matches(interactive)) all.add(e)
  const visible = (el) => {
    const r = el.getBoundingClientRect()
    return (
      r.width > 0 &&
      r.height > 0 &&
      el.checkVisibility({ opacityProperty: true, visibilityProperty: true })
    )
  }
  // Under the dim of an open dialog or drawer the page behind cannot be used: only the open box's own controls count there.
  const dimmed =
    within &&
    [
      ...document.querySelectorAll(
        '.v-overlay--active > .v-overlay__scrim, .v-navigation-drawer__scrim',
      ),
    ].some(visible)
  const marked = '[data-guide-n],[data-guide-also]'
  const sameControl = (el) =>
    [...el.querySelectorAll(marked)].some(
      (m) =>
        (m.innerText ?? '').trim() !== '' && m.innerText.trim() === (el.innerText ?? '').trim(),
    )
  const ignored = ignore.length > 0 ? ignore.join(',') : null
  const out = []
  for (const el of all) {
    if (!visible(el) || el.closest('[data-guide-layer],[data-guide-note]')) continue
    // `within`: only what the pictures show (a control beside the screen's own section, at a picture's edge).
    if (within) {
      const b = el.getBoundingClientRect()
      const cx = b.left + window.scrollX + b.width / 2
      const cy = b.top + window.scrollY + b.height / 2
      if (!within.some((p) => cx >= p.left && cx <= p.right && cy >= p.top && cy <= p.bottom))
        continue
      if (
        dimmed &&
        !el.closest('.v-overlay--active .v-overlay__content, .v-navigation-drawer--active')
      )
        continue
    }
    const inFrame = el.closest(frame) !== null
    if (frameOnly ? !inFrame : inFrame) continue
    if (frameOnly && el.closest(content)) continue
    if (ignored && el.closest(ignored)) continue
    if (el.closest(marked) || sameControl(el)) continue
    // A list, menu or tab bar that holds numbered controls is their container, not a control of its own.
    const container = /^(list|listbox|menu|menubar|tablist|group|radiogroup|navigation)$/.test(
      el.getAttribute('role') ?? '',
    )
    if (container && el.querySelector(marked)) continue
    const r = el.getBoundingClientRect()
    const attr = (n) => el.getAttribute(n)
    const holder = el.closest('[data-test],[data-testid]')
    out.push({
      tag: el.tagName.toLowerCase(),
      test: attr('data-test') ?? attr('data-testid'),
      holder: holder
        ? (holder.getAttribute('data-test') ?? holder.getAttribute('data-testid'))
        : null,
      role: attr('role'),
      aria: attr('aria-label'),
      popup: attr('aria-haspopup'),
      disabled: el.disabled === true || attr('aria-disabled') === 'true',
      text: (el.innerText ?? el.value ?? '').replace(/\s+/g, ' ').trim().slice(0, 60),
      at: `${Math.round(r.left + window.scrollX)},${Math.round(r.top + window.scrollY)} ${Math.round(r.width)}x${Math.round(r.height)}`,
    })
  }
  return out
}

/** The frame picture: the page's own content is dimmed, with a note of the guide, so the eye goes to the frame. */
function dimContent({ content, edge }) {
  const main = document.querySelector(content)
  if (!main) return false
  // The content box: the page's main area reaches under the bars, which keep their room by its padding.
  const b = main.getBoundingClientRect()
  const cs = getComputedStyle(main)
  const px = (v) => parseFloat(v) || 0
  const r = {
    left: b.left + px(cs.paddingLeft),
    top: b.top + px(cs.paddingTop),
    width: b.width - px(cs.paddingLeft) - px(cs.paddingRight),
    height: b.height - px(cs.paddingTop) - px(cs.paddingBottom),
  }
  const veil = document.createElement('div')
  veil.setAttribute('data-guide-note', '')
  Object.assign(veil.style, {
    position: 'absolute',
    left: `${r.left + window.scrollX}px`,
    top: `${r.top + window.scrollY}px`,
    width: `${r.width}px`,
    // A frame picture is the screen only: the veil ends where the bottom bar (a phone's) begins.
    height: `${window.innerHeight - r.top - px(cs.paddingBottom)}px`,
    // Dark enough that the page's own words no longer read (the run then counts them as covered, so badges may lie over them):
    // the picture is about the frame; the page's shapes still show, faintly.
    background: 'rgba(0,0,0,0.92)',
    // Above the page (its bars are about 1004 to 1006), under the menus the frame picture opens (2000 and up).
    zIndex: '1500',
    display: 'flex',
    alignItems: 'center',
    justifyContent: 'center',
  })
  const say = document.createElement('div')
  say.textContent = "Guide: the page's own content. Each page has its own picture and description."
  Object.assign(say.style, {
    color: '#fff',
    background: '#111',
    border: `1px solid ${edge}`,
    padding: '10px 14px',
    borderRadius: '6px',
    font: '600 14px/20px system-ui, sans-serif',
    maxWidth: '80%',
    textAlign: 'center',
  })
  veil.append(say)
  document.body.append(veil)
  return true
}

/**
 * What a badge must not cover, read from the page: the visible text (words, and the typed text or placeholder of a field, measured), the
 * icons, and the controls. Anything covered by something else (an open menu, a dialog's dim, the frame picture's veil) is left out:
 * only what is seen counts. The guide's own layer is left out; its notes are not (a badge must not cover them either).
 */
function pageInk({ interactive }) {
  const doc = (r) => ({
    x: r.left + window.scrollX,
    y: r.top + window.scrollY,
    w: r.width,
    h: r.height,
  })
  // Seen = nothing opaque is painted over it: an open menu, a dialog's card, a bar fixed on the screen, the page's own panels. A
  // see-through cover leaves it seen, as the reader sees it: the guide's veil over a frame picture's content (dimmed, still
  // readable), a dialog's dim, a field's own transparent input over its label. Tried at five points, so a text half under a bar
  // counts by its visible half. (The guide's own frames and badges are what is checked, never a cover.)
  const styles = new Map()
  const style = (e) => styles.get(e) ?? styles.set(e, getComputedStyle(e)).get(e)
  const alphaOf = (colour) => {
    const m = colour.match(/rgba?\(([^)]*)\)/)
    if (!m) return 0
    const p = m[1].split(/[\s,/]+/).filter(Boolean)
    if (p.length < 4) return 1
    return p[3].endsWith('%') ? parseFloat(p[3]) / 100 : parseFloat(p[3])
  }
  const covers = (e) => {
    if (/^(IMG|VIDEO|CANVAS)$/.test(e.tagName)) return true
    const cs = style(e)
    if (cs.backgroundImage !== 'none') return true
    return alphaOf(cs.backgroundColor) * parseFloat(cs.opacity) >= 0.9
  }
  const seenAt = (el, x, y) => {
    if (x < 0 || y < 0 || x >= window.innerWidth || y >= window.innerHeight) return true
    for (const e of document.elementsFromPoint(x, y)) {
      if (e === el || e.contains(el)) return true // down to the thing itself (or what holds it): nothing opaque above it
      if (el.contains(e) || e.closest('[data-guide-layer]')) continue
      if (covers(e)) return false
    }
    return true
  }
  // The stretches of a box that show. Wholly shown when its nine test points show; otherwise it is tried in columns about 6px
  // apart (each at three heights), and each run of columns that shows is kept, its edges found to a fraction of a pixel by halving
  // the gap to the next column (and its top and bottom the same way): a line that runs on under a dialog's card, or half under a
  // bar, counts only where it shows.
  // (Its two ends too: a word whose end runs under a dialog's card is otherwise taken as wholly seen, 03-02 and 03-09.)
  const POINTS = [
    [0.5, 0.5],
    [0.25, 0.5],
    [0.75, 0.5],
    [0.5, 0.2],
    [0.5, 0.8],
    [0.5, 0.05],
    [0.5, 0.95],
    [0.02, 0.5],
    [0.98, 0.5],
  ]
  const halve = (yes, no, test) => {
    for (let k = 0; k < 6; k++) {
      const m = (yes + no) / 2
      if (test(m)) yes = m
      else no = m
    }
    return yes
  }
  const showing = (el, r) => {
    if (POINTS.every(([fx, fy]) => seenAt(el, r.left + r.width * fx, r.top + r.height * fy)))
      return [r]
    const atX = (x) => [0.2, 0.5, 0.8].some((fy) => seenAt(el, x, r.top + r.height * fy))
    const n = Math.max(1, Math.ceil(r.width / 6))
    const mid = (i) => r.left + (i + 0.5) * (r.width / n)
    const shows = []
    for (let i = 0; i < n; i++) shows.push(atX(mid(i)))
    const runs = []
    for (let i = 0, start = -1; i <= n; i++) {
      if (i < n && shows[i]) {
        if (start < 0) start = i
        continue
      }
      if (start < 0) continue
      const left = start === 0 ? r.left : halve(mid(start), mid(start - 1), atX)
      const right = i === n ? r.left + r.width : halve(mid(i - 1), mid(i), atX)
      const x = (left + right) / 2
      const atY = (y) => seenAt(el, x, y)
      const inside = [0.5, 0.2, 0.8].map((fy) => r.top + r.height * fy).find(atY)
      const top = inside === undefined || atY(r.top + 0.5) ? r.top : halve(inside, r.top + 0.5, atY)
      const end = r.top + r.height // (a clipped box has no right or bottom of its own)
      const bottom = inside === undefined || atY(end - 0.5) ? end : halve(inside, end - 0.5, atY)
      runs.push({ left, top, width: right - left, height: bottom - top })
      start = -1
    }
    return runs
  }
  const shown = (el) => el.checkVisibility({ opacityProperty: true, visibilityProperty: true })
  // What of a text is left once its containers clip it (a text range's box ignores clipping: a screen-reader-only text, clipped to
  // nothing, would otherwise count, and so would the hidden end of a cut-off line).
  const clipped = (el, r) => {
    let x1 = r.left
    let y1 = r.top
    let x2 = r.right
    let y2 = r.bottom
    for (let e = el; e && e !== document.documentElement; e = e.parentElement) {
      const cs = style(e)
      if ((cs.clip && cs.clip !== 'auto') || (cs.clipPath && cs.clipPath !== 'none')) return null
      if (cs.position === 'fixed') break
      const clipsX = cs.overflowX !== 'visible'
      const clipsY = cs.overflowY !== 'visible'
      if (clipsX || clipsY) {
        const b = e.getBoundingClientRect()
        if (clipsX) {
          x1 = Math.max(x1, b.left)
          x2 = Math.min(x2, b.right)
        }
        if (clipsY) {
          y1 = Math.max(y1, b.top)
          y2 = Math.min(y2, b.bottom)
        }
      }
      if (x2 - x1 < 1 || y2 - y1 < 1) return null
    }
    return { left: x1, top: y1, width: x2 - x1, height: y2 - y1 }
  }
  const words = []
  const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT)
  for (let n = walker.nextNode(); n; n = walker.nextNode()) {
    const el = n.parentElement
    if (!el || n.textContent.trim() === '' || el.closest('[data-guide-layer]') || !shown(el))
      continue
    const range = document.createRange()
    range.selectNodeContents(n)
    for (const whole of range.getClientRects()) {
      const r = whole.width > 0 && whole.height > 0 ? clipped(el, whole) : null
      if (r)
        for (const part of showing(el, r))
          words.push({ ...doc(part), text: n.textContent.trim().slice(0, 40) })
    }
  }
  // A field's own text is not a text node: measured with its font, from its left padding, line by line (wrapping is approximated).
  const ctx = document.createElement('canvas').getContext('2d')
  for (const f of document.querySelectorAll(
    'input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file]),textarea',
  )) {
    const text = f.value || f.getAttribute('placeholder') || ''
    const b = f.getBoundingClientRect()
    if (text.trim() === '' || b.width === 0 || !shown(f) || f.closest('[data-guide-layer]'))
      continue
    const runs = showing(f, b)
    if (runs.length === 0) continue
    const cs = getComputedStyle(f)
    ctx.font = `${cs.fontStyle} ${cs.fontWeight} ${cs.fontSize} ${cs.fontFamily}`
    const left = b.left + parseFloat(cs.paddingLeft) + parseFloat(cs.borderLeftWidth)
    const inner = b.width - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight)
    const lh = parseFloat(cs.lineHeight) || parseFloat(cs.fontSize) * 1.4
    const lines = f.tagName === 'TEXTAREA' ? text.split('\n') : [text]
    let top =
      f.tagName === 'TEXTAREA'
        ? b.top + parseFloat(cs.paddingTop) + parseFloat(cs.borderTopWidth)
        : b.top + b.height / 2 - lh / 2
    for (const line of lines) {
      let w = ctx.measureText(line).width
      do {
        if (top + lh > b.bottom) break
        if (line.trim() !== '')
          for (const run of runs) {
            const x1 = Math.max(left, run.left)
            const x2 = Math.min(left + Math.min(w, inner), run.left + run.width)
            if (x2 > x1)
              words.push({
                ...doc({ left: x1, top, width: x2 - x1, height: lh }),
                text: line.trim().slice(0, 40),
              })
          }
        w -= inner
        top += lh
      } while (w > 0)
    }
  }
  const icons = [...document.querySelectorAll('.v-icon, svg, img')]
    .filter((e) => !e.closest('[data-guide-layer]') && shown(e))
    .flatMap((e) => showing(e, e.getBoundingClientRect()).map(doc))
    .filter((r) => r.w > 0 && r.h > 0)
  // A list or menu that holds controls is their container, not one more control in the way (as in the accounting).
  const container = (e) =>
    /^(list|listbox|menu|menubar|tablist|group|radiogroup|navigation)$/.test(
      e.getAttribute('role') ?? '',
    ) && e.querySelector(interactive) !== null
  // `dim`: a control under the dim of an open dialog or drawer, which cannot be used while it is open (as in the accounting): a badge
  // may lie over it, never over its words.
  const scrim = [
    ...document.querySelectorAll(
      '.v-overlay--active > .v-overlay__scrim, .v-navigation-drawer__scrim',
    ),
  ].some((e) => e.getBoundingClientRect().width > 0 && style(e).visibility !== 'hidden')
  const controls = [...document.querySelectorAll(interactive)]
    .filter((e) => !e.closest('[data-guide-layer],[data-guide-note]') && !container(e) && shown(e))
    .flatMap((e) => {
      const what = `${e.tagName.toLowerCase()}${e.getAttribute('data-test') ? `[${e.getAttribute('data-test')}]` : ''}`
      const dim =
        scrim && !e.closest('.v-overlay--active .v-overlay__content, .v-navigation-drawer--active')
      return showing(e, e.getBoundingClientRect()).map((r) => ({ ...doc(r), what, dim }))
    })
    .filter((r) => r.w > 0 && r.h > 0)
  // For cutting a picture to its content (ruling 2, 2026-12-16): what else the page draws. `marks`: pictures, and boxes the page
  // fills or edges that are small (a bar, a chip, a pill, an avatar, a progress line, a small card); `edges`: larger ones (a card, a
  // panel, a column), whose bottom edge may close the picture just below the last thing shown.
  const marks = []
  const edges = []
  for (const e of document.body.querySelectorAll('*')) {
    if (e.closest('[data-guide-layer]')) continue
    const whole = e.getBoundingClientRect()
    if (whole.width < 2 || whole.height < 2) continue
    const media = /^(img|video|canvas|svg)$/i.test(e.tagName)
    if (!media) {
      const cs = style(e)
      const filled =
        alphaOf(cs.backgroundColor) * parseFloat(cs.opacity) >= 0.08 ||
        cs.backgroundImage !== 'none'
      const edged = ['Top', 'Right', 'Bottom', 'Left'].some(
        (s) =>
          parseFloat(cs[`border${s}Width`]) > 0 &&
          cs[`border${s}Style`] !== 'none' &&
          alphaOf(cs[`border${s}Color`]) >= 0.08,
      )
      if (!filled && !edged) continue
    }
    if (!shown(e)) continue
    const r = clipped(e, whole)
    if (!r) continue
    const d = doc(r)
    if (media || d.h <= 120) marks.push(d)
    else edges.push(d)
  }
  return { words, icons, controls, marks, edges }
}

/**
 * Draws the numbers (rulings 1 and 3; the reviewer's two rules on badges, 2026-12-15): a frame round each numbered control, then, on
 * top of every frame, a round badge for each. A badge
 * - lies wholly inside the picture of its part: never cut by the picture's edge;
 * - lies wholly inside a frame or wholly outside it: never cut by a frame's line;
 * - covers no text of the page, and no control (a control or a panel round its own control may hold it);
 * - sits beside its control; where there is no room beside it, inside the control's outline, in a corner with no text;
 * - is not nearer to another numbered control than to its own, and covers as little of an icon as it can (these two by cost).
 * Returns the numbers it could not place (with what blocked each spot) and where the others went, for the probe file.
 * `badgeProblems` checks the drawn result again, on its own.
 */
function drawBadges({ boxes, mark, number, edge, ink, width, parts, lists }) {
  // `boxes`: each with its picture (`part`, and that picture's `left`, `top`, `right`, `bottom`); `parts`: every picture's rectangle;
  // `lists`: each list's numbers and whether its rows go down or side by side.
  const R = 13
  const D = R * 2
  const hit = (a, b) => a.x < b.x + b.w && b.x < a.x + a.w && a.y < b.y + b.h && b.y < a.y + a.h
  const within = (o, i) =>
    i.x >= o.x && i.y >= o.y && i.x + i.w <= o.x + o.w && i.y + i.h <= o.y + o.h
  const grow = (r, d) => ({ x: r.x - d, y: r.y - d, w: r.w + 2 * d, h: r.h + 2 * d })
  const area = (a, b) =>
    Math.max(0, Math.min(a.x + a.w, b.x + b.w) - Math.max(a.x, b.x)) *
    Math.max(0, Math.min(a.y + a.h, b.y + b.h) - Math.max(a.y, b.y))
  const holds = (o, c) =>
    o.x <= c.x + 1 && o.y <= c.y + 1 && o.x + o.w >= c.x + c.w - 1 && o.y + o.h >= c.y + c.h - 1
  // A frame: a 2px line with a 1px dark edge either side, drawn 3px outside the control (its label taken in). Each side is placed on
  // its own, as near to that as it can be without striking a word through: out to 6px, in to 4px inside the control's outline. Where
  // the control's own box lies inside its label (an outlined field: the floating label stands half above the box), a side may also
  // run 3px outside the box itself, its line broken round the label as the field's own outline is: so a dialog's title right above a
  // field is never taken into the field's frame (ruling 3, 2026-12-16). A word not the control's own is never taken in.
  const frameOf = (b) => {
    const c = b.rect
    const k = c.core ?? c
    const own = (w) => {
      const cx = w.x + w.w / 2
      const cy = w.y + w.h / 2
      return cx >= c.x - 1 && cx <= c.x + c.w + 1 && cy >= c.y - 1 && cy <= c.y + c.h + 1
    }
    // The line of one side, with its two edges, as a box (the frame is drawn border-box, 2px wide, with a 1px edge either side).
    const band = (side, p) =>
      side === 'l'
        ? { x: p.l - 1, y: p.t - 1, w: 4, h: p.b - p.t + 2 }
        : side === 'r'
          ? { x: p.r - 3, y: p.t - 1, w: 4, h: p.b - p.t + 2 }
          : side === 't'
            ? { x: p.l - 1, y: p.t - 1, w: p.r - p.l + 2, h: 4 }
            : { x: p.l - 1, y: p.b - 3, w: p.r - p.l + 2, h: 4 }
    const outward = { l: -1, t: -1, r: 1, b: 1 }
    const edgeOf = (r, side) =>
      side === 'l' ? r.x : side === 't' ? r.y : side === 'r' ? r.x + r.w : r.y + r.h
    const p = { l: c.x - 3, t: c.y - 3, r: c.x + c.w + 3, b: c.y + c.h + 3 }
    const crossedAt = (side, q) => ink.words.filter((w) => hit(w, band(side, q)))
    for (let round = 0; round < 3; round++) {
      for (const side of ['t', 'b', 'l', 'r']) {
        const refs = [edgeOf(c, side)]
        if (Math.abs(edgeOf(k, side) - edgeOf(c, side)) > 2) refs.push(edgeOf(k, side))
        let best = null
        for (const ref of refs)
          for (let d = -4; d <= 6; d++) {
            const at = ref + outward[side] * d
            const q = { ...p, [side]: at }
            if (q.r - q.l < 10 || q.b - q.t < 10) continue
            const crossed = crossedAt(side, q)
            const foreign = crossed.filter((w) => !own(w)).length
            const mine = crossed.length - foreign
            const off = Math.min(...refs.map((r) => Math.abs(outward[side] * (at - r) - 3)))
            const cost = foreign * 1000 + mine * 10 + off
            if (best === null || cost < best.cost) best = { at, cost }
          }
        p[side] = best.at
      }
    }
    // The gaps: the line breaks round the control's own words it would cross (3px clear either side), as along its length.
    const gaps = {}
    for (const side of ['t', 'b', 'l', 'r']) {
      const along = side === 't' || side === 'b'
      const from = along ? p.l : p.t
      const runs = crossedAt(side, p)
        .filter(own)
        .map((w) =>
          along ? [w.x - 3 - from, w.x + w.w + 3 - from] : [w.y - 3 - from, w.y + w.h + 3 - from],
        )
        .sort((a, z) => a[0] - z[0])
      const merged = []
      for (const r of runs) {
        const last = merged.at(-1)
        if (last && r[0] <= last[1]) last[1] = Math.max(last[1], r[1])
        else merged.push([...r])
      }
      if (merged.length > 0) gaps[side] = merged
    }
    return { x: p.l, y: p.t, w: p.r - p.l, h: p.b - p.t, gaps }
  }
  for (const b of boxes) b.frame = frameOf(b)
  const frameOut = (o) => grow(o.frame, 1)
  const frameIn = (o) => grow(o.frame, -3)
  const cut = (me, o) => hit(me, frameOut(o)) && !within(frameIn(o), me)
  const H = document.documentElement.scrollHeight
  const layer = document.createElement('div')
  layer.setAttribute('data-guide-layer', '')
  Object.assign(layer.style, {
    position: 'absolute',
    left: '0',
    top: '0',
    width: `${width}px`,
    height: `${H}px`,
    pointerEvents: 'none',
    zIndex: '2147483647',
  })
  document.body.appendChild(layer)
  const placed = []
  const failed = []
  const where = []
  // Beside the frame (3px clear of its line), or inside it (2px clear of its inner edge).
  const spotsOf = (box) => {
    const F = box.frame
    const g = 4
    const out = [
      ['left', F.x - D - g, F.y + F.h / 2 - R],
      ['right', F.x + F.w + g, F.y + F.h / 2 - R],

      ['above, left', F.x - R, F.y - D - g],
      ['above, right', F.x + F.w - R, F.y - D - g],
      ['above, middle', F.x + F.w / 2 - R, F.y - D - g],
      ['below, left', F.x - R, F.y + F.h + g],
      ['below, right', F.x + F.w - R, F.y + F.h + g],
      ['below, middle', F.x + F.w / 2 - R, F.y + F.h + g],
      ['top-left, outside', F.x - D - g, F.y - D - g + 8],
      ['top-right, outside', F.x + F.w + g, F.y - D - g + 8],
      ['bottom-left, outside', F.x - D - g, F.y + F.h + g - 8],
      ['bottom-right, outside', F.x + F.w + g, F.y + F.h + g - 8],
    ]
    // Then the same sides, slid: beside it, the badge's middle anywhere within the control's height; above or below it, anywhere
    // along its width (in small steps, the nearest to the usual spot first).
    const steps = (span, by) => {
      const out = []
      for (let k = by; k <= span / 2; k += by) out.push(k, -k)
      return out
    }
    for (const dy of steps(F.h, 2)) {
      out.push(['left, slid', F.x - D - g, F.y + F.h / 2 - R + dy])
      out.push(['right, slid', F.x + F.w + g, F.y + F.h / 2 - R + dy])
    }
    for (const dx of steps(F.w, 4)) {
      out.push(['above, slid', F.x + F.w / 2 - R + dx, F.y - D - g])
      out.push(['below, slid', F.x + F.w / 2 - R + dx, F.y + F.h + g])
    }
    const beside = out.map(([name, x, y]) => ({ name, x, y, inside: false }))
    const I = frameIn(box)
    const P = 2
    const inside = [
      ['inside, top-left', I.x + P, I.y + P],
      ['inside, top-right', I.x + I.w - D - P, I.y + P],
      ['inside, bottom-left', I.x + P, I.y + I.h - D - P],
      ['inside, bottom-right', I.x + I.w - D - P, I.y + I.h - D - P],
      ['inside, right end', I.x + I.w - D - P, I.y + I.h / 2 - R],
      ['inside, left end', I.x + P, I.y + I.h / 2 - R],
    ].map(([name, x, y]) => ({ name, x, y, inside: true }))
    return [...beside, ...inside]
  }
  // One spot judged for the badge of `b`: null where a rule forbids it (the reason kept in `why`), else its cost (0 is best). `mates`:
  // the other rows of b's list, whose nearness makes no badge unclear (the list's one side says which row a badge is for).
  const judge = (b, s, why, mates = [], inList = false) => {
    const c = b.rect
    const me = { x: s.x, y: s.y, w: D, h: D }
    const seenAs = grow(me, 1) // the badge with its 1px light ring
    const no = (reason) => {
      why.push(`${s.name} ${Math.round(s.x)},${Math.round(s.y)}: ${reason}`)
      return null
    }
    if (s.inside && !within(frameIn(b), seenAs)) return null // too small to hold a badge
    if (
      seenAs.x < b.left ||
      seenAs.x + seenAs.w > b.right ||
      seenAs.y < b.top ||
      seenAs.y + seenAs.h > b.bottom
    )
      return no('off the picture')
    // Parts may share a strip at their edge: a badge there would show, cut, in the neighbouring picture too.
    if (
      parts.some(
        (p, i) =>
          i !== b.part &&
          hit(seenAs, { x: p.left, y: p.top, w: p.right - p.left, h: p.bottom - p.top }),
      )
    )
      return no('shows in the next picture too')
    const word = ink.words.find((w) => hit(seenAs, w))
    if (word) return no(`text "${word.text}"`)
    // The frames: no badge across a frame's line; none over another numbered control, unless that control holds this one (a panel).
    const frame = boxes.find((o) =>
      o.n === b.n || holds(o.rect, c) ? cut(seenAs, o) : hit(seenAs, frameOut(o)),
    )
    if (frame) return no(frame.n === b.n ? 'its own frame' : `the frame of number ${frame.n}`)
    // Any other control is in the way; the control itself, or a larger one round it (a card), may hold the badge. Inside a field, the
    // badge may sit in the field's own typing box (an input or text area that is most of the field), in its empty end.
    const ownBox = (r) =>
      s.inside && /^(input|textarea)/.test(r.what) && holds(c, r) && r.w * r.h >= 0.4 * c.w * c.h
    const ctl = ink.controls.find(
      (r) => !r.dim && !holds(r, c) && !ownBox(r) && hit(seenAs, grow(r, 2)),
    )
    if (ctl)
      return no(
        `${ctl.what} ${Math.round(ctl.x)},${Math.round(ctl.y)} ${Math.round(ctl.w)}x${Math.round(ctl.h)}`,
      )
    if (placed.some((p) => hit(seenAs, grow(p, 3)))) return no('another badge')
    // A badge must point at its own control: a spot nearer to another numbered control than to its own is a last resort; so is a
    // spot above or below the control, or at a corner, with another numbered control within 40px (ruling H1, 2026-12-16: such a
    // badge goes inside its own control's outline, where there is room).
    const far = (r) => {
      const px = me.x + R
      const py = me.y + R
      return Math.hypot(
        Math.max(r.x - px, 0, px - (r.x + r.w)),
        Math.max(r.y - py, 0, py - (r.y + r.h)),
      )
    }
    // (Measured to the frames, as the reader sees them.)
    const beside = inList || /^(left|right)(,|$)/.test(s.name)
    const unclear = boxes.some(
      (o) =>
        o.n !== b.n &&
        !mates.includes(o) &&
        !holds(o.rect, c) &&
        (far(o.frame) < far(b.frame) + 3 || (!beside && !s.inside && far(o.frame) < 40)),
    )
    const cost =
      ink.icons.reduce((n, w) => n + area(me, w), 0) + (s.inside ? 50 : 0) + (unclear ? 5000 : 0)
    return { ...me, cost, name: s.name }
  }
  // Ruling H1 (2026-12-16): the rows of one list have their badges on one side, each at its own row's height: beside the rows on the
  // left, or on the right, or inside them at their right end, or at their left end, whichever holds every row's badge. Lists first.
  const listFailed = []
  const sideSpots = (b, side) => {
    const F = b.frame
    const I = frameIn(b)
    const g = 4
    const P = 2
    // A row side by side: above or below each item, at its own middle (slid, its middle within the item's width).
    if (side === 'above' || side === 'below') {
      const y = side === 'above' ? F.y - D - g : F.y + F.h + g
      const middle = F.x + F.w / 2 - R
      const out = [{ name: `${side}, list`, x: middle, y, inside: false }] // (its middle at least R inside the item: below)
      for (let k = 2; k <= F.w / 2 - R; k += 2)
        out.push(
          { name: `${side}, list, slid`, x: middle + k, y, inside: false },
          { name: `${side}, list, slid`, x: middle - k, y, inside: false },
        )
      return out
    }
    const inside = side.startsWith('inside')
    // Inside a field, at the height of its own typing box (not of the box and its hint line together).
    const c = b.rect
    const box = ink.controls.find(
      (r) => /^(input|textarea)/.test(r.what) && holds(c, r) && r.w * r.h >= 0.4 * c.w * c.h,
    )
    const band = inside ? (box ? { x: I.x, y: box.y, w: I.w, h: box.h } : I) : F
    const x =
      side === 'left'
        ? F.x - D - g
        : side === 'right'
          ? F.x + F.w + g
          : side === 'inside, right end'
            ? I.x + I.w - D - P
            : I.x + P
    const middle = band.y + band.h / 2 - R
    const out = [{ name: `${side}, list`, x, y: middle, inside }]
    // Slid, the badge's middle within its row's height (the nearest to the middle first): wholly within it where the row is taller
    // than the badge, else its middle at least 5px inside the row.
    for (let k = 2; k <= (band.h >= D ? band.h / 2 - R : band.h / 2 - 5); k += 2)
      out.push(
        { name: `${side}, list, slid`, x, y: middle + k, inside },
        { name: `${side}, list, slid`, x, y: middle - k, inside },
      )
    return out
  }
  for (const list of lists) {
    const rows = list.n.map((n) => boxes.find((b) => b.n === n)).filter(Boolean)
    if (rows.length < 2) continue
    let done = false
    const tried = []
    const sides =
      list.dir === 'across'
        ? ['above', 'below']
        : ['left', 'right', 'inside, right end', 'inside, left end']
    for (const side of sides) {
      const got = []
      for (const b of rows) {
        let best = null
        const why = []
        for (const s of sideSpots(b, side)) {
          const r = judge(
            b,
            s,
            why,
            rows.filter((o) => o !== b),
            true,
          )
          if (r && (best === null || r.cost < best.cost)) best = r
          if (best && best.cost === 0) break
        }
        if (!best) {
          tried.push(`${side}: number ${b.n} ${why.slice(0, 2).join('; ') || 'too small'}`)
          break
        }
        placed.push(best)
        got.push([b, best])
      }
      if (got.length === rows.length) {
        for (const [b, best] of got) {
          b.badge = best
          where.push(
            `${b.n} control ${Math.round(b.rect.x)},${Math.round(b.rect.y)} ${Math.round(b.rect.w)}x${Math.round(b.rect.h)} badge ${Math.round(best.x)},${Math.round(best.y)} (${best.name}) cost ${Math.round(best.cost)}`,
          )
        }
        done = true
        break
      }
      for (let i = 0; i < got.length; i++) placed.pop()
    }
    if (!done) {
      // A list going down must have one side (ruling 1). A row side by side may be placed one by one: its badges are then checked
      // only to stand clear of the borders between its items (badgeProblems).
      if (list.dir === 'down') listFailed.push(rows.map((b) => b.n))
      where.push(`list ${rows.map((b) => b.n).join(', ')} on no one side: ${tried.join(' | ')}`)
    }
  }
  // The spots on a control's chosen side, the nearest to the middle of that side first (a corner would stand over a neighbour).
  const chosenSide = (b) => {
    const F = b.frame
    const off = (s) =>
      b.side === 'above' || b.side === 'below'
        ? Math.abs(s.x + R - (F.x + F.w / 2))
        : Math.abs(s.y + R - (F.y + F.h / 2))
    return spotsOf(b)
      .filter((s) => !s.inside && s.name.startsWith(b.side))
      .sort((p, q) => off(p) - off(q))
  }
  for (const b of boxes) {
    if (b.badge) continue
    const c = b.rect
    let best = null
    const why = []
    // `badge: 'inside'` on the control's entry: the spots inside its own outline first (ruling d, 2026-12-16); where none holds the
    // badge (a control too small for one), the usual spots, said in the probe file.
    // `badge: 'above'` (or 'below', 'left', 'right'): that side first, where a badge beside the control would stand over another's
    // row (a dialog's button over the page behind it, 08-20); where that side has no room, the usual spots.
    const order = b.inside
      ? [spotsOf(b).filter((s) => s.inside), spotsOf(b)]
      : b.side
        ? [chosenSide(b), spotsOf(b)]
        : [spotsOf(b)]
    for (const spots of order) {
      for (const s of spots) {
        const r = judge(b, s, why)
        if (r && (best === null || r.cost < best.cost)) best = r
        if (best && best.cost === 0) break
      }
      if (best) break
      if (b.inside)
        where.push(`${b.n} badge 'inside': no room inside its own outline; placed beside it`)
      if (b.side) where.push(`${b.n} badge '${b.side}': no room on that side; placed elsewhere`)
    }
    if (best === null) {
      failed.push(b.n)
      where.push(
        `${b.n} NO PLACE, control ${Math.round(c.x)},${Math.round(c.y)} ${Math.round(c.w)}x${Math.round(c.h)}: ${why.join('; ') || 'too small, and no spot beside it'}`,
      )
      continue
    }
    placed.push(best)
    b.badge = best
    where.push(
      `${b.n} control ${Math.round(c.x)},${Math.round(c.y)} ${Math.round(c.w)}x${Math.round(c.h)} badge ${Math.round(best.x)},${Math.round(best.y)} (${best.name}) cost ${Math.round(best.cost)}`,
    )
  }
  // All the frames first, then all the badges: a badge is never under another control's frame.
  for (const b of boxes) {
    const F = b.frame
    const frame = document.createElement('div')
    frame.setAttribute('data-guide-frame', String(b.n))
    // For the after-check: the control's own box (a word inside the frame and outside it is a word taken in), and the gaps.
    frame.setAttribute(
      'data-guide-rect',
      JSON.stringify({ x: b.rect.x, y: b.rect.y, w: b.rect.w, h: b.rect.h }),
    )
    frame.setAttribute('data-guide-gaps', JSON.stringify(F.gaps))
    // A gap: the line (and its edges) cut away there, 5px deep, by a clip path round the frame's outer edge.
    const g = F.gaps
    if (Object.keys(g).length > 0) {
      const w = F.w
      const h = F.h
      const pts = [[-1, -1]]
      for (const [a, z] of g.t ?? [])
        pts.push(
          [Math.max(-1, a), -1],
          [Math.max(-1, a), 5],
          [Math.min(w + 1, z), 5],
          [Math.min(w + 1, z), -1],
        )
      pts.push([w + 1, -1])
      for (const [a, z] of g.r ?? [])
        pts.push(
          [w + 1, Math.max(-1, a)],
          [w - 5, Math.max(-1, a)],
          [w - 5, Math.min(h + 1, z)],
          [w + 1, Math.min(h + 1, z)],
        )
      pts.push([w + 1, h + 1])
      for (const [a, z] of [...(g.b ?? [])].reverse())
        pts.push(
          [Math.min(w + 1, z), h + 1],
          [Math.min(w + 1, z), h - 5],
          [Math.max(-1, a), h - 5],
          [Math.max(-1, a), h + 1],
        )
      pts.push([-1, h + 1])
      for (const [a, z] of [...(g.l ?? [])].reverse())
        pts.push(
          [-1, Math.min(h + 1, z)],
          [5, Math.min(h + 1, z)],
          [5, Math.max(-1, a)],
          [-1, Math.max(-1, a)],
        )
      frame.style.clipPath = `polygon(${pts.map(([x, y]) => `${x}px ${y}px`).join(', ')})`
    }
    Object.assign(frame.style, {
      position: 'absolute',
      left: `${F.x}px`,
      top: `${F.y}px`,
      width: `${F.w}px`,
      height: `${F.h}px`,
      border: `2px solid ${mark}`,
      boxShadow: `0 0 0 1px ${edge}, inset 0 0 0 1px ${edge}`,
      borderRadius: '6px',
      boxSizing: 'border-box',
    })
    layer.append(frame)
  }
  for (const b of boxes) {
    if (!b.badge) continue
    const badge = document.createElement('div')
    badge.textContent = String(b.n)
    badge.setAttribute('data-guide-badge', String(b.n))
    badge.setAttribute('data-guide-part', String(b.part))
    Object.assign(badge.style, {
      position: 'absolute',
      left: `${b.badge.x}px`,
      top: `${b.badge.y}px`,
      width: `${D}px`,
      height: `${D}px`,
      borderRadius: '50%',
      background: mark,
      color: number,
      border: `1.5px solid ${edge}`,
      boxShadow: `0 0 0 1px ${mark}`,
      boxSizing: 'border-box',
      font: `800 ${b.n > 9 ? 12 : 13}px/23px system-ui, sans-serif`,
      textAlign: 'center',
    })
    layer.append(badge)
  }
  return { failed, where, listFailed }
}

/**
 * The check of the drawn badges (the reviewer's two rules, 2026-12-15), on its own: measured from the page as drawn, not from the
 * placing. A badge that covers any text of the page, or is cut by the picture's edge or by a frame's line, is named.
 */
function badgeProblems({ ink, parts, lists }) {
  const doc = (r) => ({
    x: r.left + window.scrollX,
    y: r.top + window.scrollY,
    w: r.width,
    h: r.height,
  })
  const hit = (a, b) => a.x < b.x + b.w && b.x < a.x + a.w && a.y < b.y + b.h && b.y < a.y + a.h
  const within = (o, i) =>
    i.x >= o.x - 0.5 &&
    i.y >= o.y - 0.5 &&
    i.x + i.w <= o.x + o.w + 0.5 &&
    i.y + i.h <= o.y + o.h + 0.5
  const out = []
  const frames = [...document.querySelectorAll('[data-guide-frame]')].map((f) => {
    const r = doc(f.getBoundingClientRect())
    const gaps = JSON.parse(f.getAttribute('data-guide-gaps') ?? '{}')
    // The line of each side with its two 1px edges, less its gaps: the stretches that are drawn.
    const sides = {
      t: { box: { x: r.x - 1, y: r.y - 1, w: r.w + 2, h: 4 }, along: true, from: r.x },
      b: { box: { x: r.x - 1, y: r.y + r.h - 3, w: r.w + 2, h: 4 }, along: true, from: r.x },
      l: { box: { x: r.x - 1, y: r.y - 1, w: 4, h: r.h + 2 }, along: false, from: r.y },
      r: { box: { x: r.x + r.w - 3, y: r.y - 1, w: 4, h: r.h + 2 }, along: false, from: r.y },
    }
    const lines = []
    for (const [side, { box, along, from }] of Object.entries(sides)) {
      let start = along ? box.x : box.y
      const end = along ? box.x + box.w : box.y + box.h
      const piece = (a, z) =>
        lines.push(along ? { ...box, x: a, w: z - a } : { ...box, y: a, h: z - a })
      for (const [a, z] of gaps[side] ?? []) {
        if (from + a > start) piece(start, from + a)
        start = Math.max(start, from + z)
      }
      if (start < end) piece(start, end)
    }
    return {
      n: f.getAttribute('data-guide-frame'),
      rect: JSON.parse(f.getAttribute('data-guide-rect')),
      lines,
      inner: { x: r.x + 3, y: r.y + 3, w: r.w - 6, h: r.h - 6 },
    }
  })
  const pictureOf = (p) => ({ x: p.left, y: p.top, w: p.right - p.left, h: p.bottom - p.top })
  for (const el of document.querySelectorAll('[data-guide-badge]')) {
    const n = el.getAttribute('data-guide-badge')
    const mine = Number(el.getAttribute('data-guide-part'))
    const r = doc(el.getBoundingClientRect())
    const seen = { x: r.x - 1, y: r.y - 1, w: r.w + 2, h: r.h + 2 } // with its 1px light ring
    if (!within(pictureOf(parts[mine]), seen))
      out.push({ n, what: 'is cut by the edge of its picture' })
    for (const [i, p] of parts.entries())
      if (i !== mine && hit(seen, pictureOf(p)))
        out.push({
          n,
          what: `shows in picture ${p.letter || 'of another part'} too, which is not its own`,
        })
    for (const f of frames)
      if (f.lines.some((l) => hit(seen, l)))
        out.push({
          n,
          what: f.n === n ? 'is cut by its own frame' : `is cut by the frame of number ${f.n}`,
        })
    const words = ink.words.filter((w) => hit(seen, w))
    if (words.length > 0)
      out.push({ n, what: `covers the words "${words.map((w) => w.text).join('", "')}"` })
  }
  // Ruling H1 (2026-12-16): the badges of a list's rows all on one side of their rows, each at its own row's height.
  const badgeOf = (n) => {
    const el = document.querySelector(`[data-guide-badge="${n}"]`)
    return el ? doc(el.getBoundingClientRect()) : null
  }
  for (const { dir, n: list } of lists) {
    const seen = list.map((n) => {
      const f = frames.find((x) => x.n === String(n))
      const b = badgeOf(n)
      if (!f || !b) return { n, side: 'none' }
      const F = { x: f.inner.x - 3, y: f.inner.y - 3, w: f.inner.w + 6, h: f.inner.h + 6 }
      const cx = b.x + b.w / 2
      const cy = b.y + b.h / 2
      // Side by side: its middle clearly over or under its own item (13px in from its edges, or the item's middle if narrower), or
      // beside the row's outer end at the row's height; never at the border between two of the row's items.
      if (dir === 'across') {
        const m = Math.min(13, F.w / 2) - 1
        const level = cy >= F.y + 4 && cy <= F.y + F.h - 4
        const first = n === list[0]
        const last = n === list.at(-1)
        if (level && first && cx < F.x) return { n, side: 'clear' }
        if (level && last && cx > F.x + F.w) return { n, side: 'clear' }
        if (!level && cx >= F.x + m && cx <= F.x + F.w - m) return { n, side: 'clear' }
        return { n, side: 'at the border between two items, or off its own' }
      }
      const m = Math.min(13, F.h / 2) - 1
      if (cy < F.y + Math.min(m, 4) || cy > F.y + F.h - Math.min(m, 4))
        return { n, side: "not at its row's height" }
      return {
        n,
        side:
          cx < F.x
            ? 'left'
            : cx > F.x + F.w
              ? 'right'
              : cx < F.x + F.w / 2
                ? 'inside, left'
                : 'inside, right',
      }
    })
    if (dir === 'across') {
      const bad = seen.filter((x) => x.side !== 'clear')
      if (bad.length > 0)
        out.push({
          n: list.join(', '),
          what: `are items of one row side by side, and a badge stands at the border between two of them (ruling H1, 2026-12-16): ${bad.map((x) => `${x.n} ${x.side}`).join('; ')}`,
        })
      continue
    }
    if (new Set(seen.map((x) => x.side)).size > 1)
      out.push({
        n: list.join(', '),
        what: `are rows of one list, but their badges are not on one side at their rows' height (ruling H1, 2026-12-16): ${seen.map((x) => `${x.n} ${x.side}`).join('; ')}`,
      })
  }
  for (const f of frames) {
    // A frame's line must not strike words through: each word is wholly inside a frame or clear of its drawn line.
    const crossed = ink.words.filter((w) => f.lines.some((l) => hit(w, l)))
    if (crossed.length > 0)
      out.push({
        n: f.n,
        what: `has its frame across the words "${crossed.map((w) => w.text).join('", "')}"`,
      })
    // Ruling 3 (2026-12-16): a frame takes in its control only, never a word of the page outside it (a dialog's title above a field).
    const c = f.rect
    const foreign = ink.words.filter((w) => {
      const cx = w.x + w.w / 2
      const cy = w.y + w.h / 2
      return (
        within(f.inner, w) &&
        !(cx >= c.x - 1 && cx <= c.x + c.w + 1 && cy >= c.y - 1 && cy <= c.y + c.h + 1)
      )
    })
    if (foreign.length > 0)
      out.push({
        n: f.n,
        what: `has its frame round words that are not its control's: "${foreign.map((w) => w.text).join('", "')}"`,
      })
  }
  return out
}

/** Top to bottom, then left to right, as the eye reads the picture (ruling 4): one row = the same middle height, give or take. */
function readingOrder(found) {
  const sorted = [...found].sort((a, b) => a.cy - b.cy)
  const rows = []
  for (const f of sorted) {
    const row = rows.at(-1)
    if (row && Math.abs(f.cy - row[0].cy) <= 14) row.push(f)
    else rows.push([f])
  }
  return rows.flatMap((r) => r.sort((a, b) => a.rect.x - b.rect.x))
}

/**
 * A picture with the page's title row above it (ruling 2, 2026-12-16): the strip of the title row, a dashed line in the guide's
 * colour, then the picture; laid out in a page of its own, at the same pixel scale, and taken again.
 */
async function withHead(ctx, p, body, background, SEP) {
  const h = p.headRect
  const hw = h.right - h.left
  const hh = h.bottom - h.top
  const bw = p.right - p.left
  const bh = p.bottom - p.top
  const off = h.left >= p.left && h.right <= p.right ? h.left - p.left : 0
  const w = Math.max(bw, off + hw)
  const tall = hh + SEP + bh
  const sheet = await ctx.newPage()
  try {
    await sheet.setViewportSize({ width: w, height: Math.min(tall, 4000) })
    const img = (buf, left, top, width, height) =>
      `<img style="position:absolute;left:${left}px;top:${top}px;width:${width}px;height:${height}px;image-rendering:pixelated" src="data:image/png;base64,${buf.toString('base64')}">`
    await sheet.setContent(
      `<!doctype html><html><body style="margin:0;background:${background};position:relative;width:${w}px;height:${tall}px;overflow:hidden">` +
        img(p.headPicture, off, 0, hw, hh) +
        `<div style="position:absolute;left:0;top:${hh + SEP / 2 - 1}px;width:${w}px;height:2px;background:repeating-linear-gradient(90deg, ${MARK} 0 10px, transparent 10px 18px)"></div>` +
        img(body, 0, hh + SEP, bw, bh) +
        '</body></html>',
    )
    await sheet.waitForFunction(() =>
      [...document.images].every((i) => i.complete && i.naturalWidth > 0),
    )
    return await sheet.screenshot({
      fullPage: true,
      clip: { x: 0, y: 0, width: w, height: tall },
      animations: 'disabled',
    })
  } finally {
    await sheet.close()
  }
}

async function locate(page, sel, nth) {
  const all = page.locator(sel).filter({ visible: true })
  return nth === 'all' ? all : all.nth(nth ?? 0)
}

async function shootOne(browser, id, idsNow) {
  const s = BUILT[id]
  const plan = byId.get(id)
  const phone = s.signIn.width < 600
  const screenOnly = s.shot === 'screen'
  const options = {
    viewport: { width: s.signIn.width, height: phone ? 844 : 1000 },
    deviceScaleFactor: phone ? 2 : 1,
    reducedMotion: 'reduce',
    locale: 'en-GB',
    timezoneId: 'Europe/Bratislava',
  }
  const portal = s.signIn.app === 'portal' && s.signIn.email
  // Other people's contexts a `prepare` opened (`tools.portalAs`): closed with this screen's own.
  const others = []
  const closeAll = async () => {
    for (const o of others) await o.close().catch(() => {})
    await ctx.close()
  }
  let ctx
  let page
  const errors = []
  const red = []
  try {
    if (portal)
      ({ ctx, page } = await portalContext(browser, options, idsNow.portal_key, s.signIn.email))
    else if (s.signIn.email)
      ({ ctx, page } = await mainContext(browser, options, s.signIn.email, BASE[s.signIn.app]))
    else {
      ctx = await browser.newContext(options)
      page = await ctx.newPage()
    }
  } catch (e) {
    if (ctx) await ctx.close()
    die(
      `${id} ${plan.name}: ${s.signIn.email} could not sign in: ${String(e.message).split('\n')[0]}`,
    )
  }
  page.on('pageerror', (e) => errors.push(hidden(e.message).slice(0, 200)))
  try {
    // `open(page, ids, mailLink)`: a screen reached from an e-mail (08-02: an invitation's link, which carries a private token): the
    // link is read from the guide's own mail catcher and opened, never printed. Otherwise the screen's address.
    if (s.open) await s.open(page, idsNow, mailLink)
    else await page.goto(`${BASE[s.signIn.app]}${s.url(idsNow)}`)
    await page.locator(s.ready).first().waitFor({ state: 'visible', timeout: 30_000 })
  } catch (e) {
    await closeAll()
    die(`${id} ${plan.name} did not open: ${String(e.message).split('\n')[0]}`)
  }
  await page.waitForLoadState('networkidle').catch(() => {})
  await page.waitForTimeout(800)
  if (s.prepare) {
    // `tools.portalAs(address)`: a second portal person's own page, in a context of its own, signed in as on any portal screen
    // (a change made by someone else while this page is open: 01-10).
    const tools = {
      portalAs: async (address) => {
        const other = await portalContext(browser, options, idsNow.portal_key, address)
        others.push(other.ctx)
        return other.page
      },
    }
    try {
      await s.prepare(page, idsNow, tools)
    } catch (e) {
      await closeAll()
      die(
        `${id}: could not bring the page into the picture's state: ${String(e.message).split('\n')[0]}`,
      )
    }
  }
  // Videos: wait for a picture, so the player is not a black box.
  await page.evaluate(() =>
    Promise.all(
      [...document.querySelectorAll('video')].map((v) =>
        v.readyState >= 2
          ? null
          : new Promise((r) => {
              v.addEventListener('loadeddata', r, { once: true })
              setTimeout(r, 8000)
            }),
      ),
    ),
  )
  await page.mouse.move(0, 0)

  // Invented data only (prompt §5h, ruling 4 of the pilot): read before the guide writes anything into the page.
  const text = await page.evaluate(
    () =>
      document.body.innerText +
      '\n' +
      [...document.querySelectorAll('input,textarea')].map((e) => e.value).join('\n'),
  )
  red.push(...textProblems(id, text))

  const repeats = s.repeats ?? []
  const leftOut = await page.evaluate(leaveOut, { repeats, mark: MARK, edge: EDGE })
  for (const [i, n] of leftOut.entries())
    if (n === 0)
      red.push(
        `${id}: the repeat "${repeats[i].sel}" left nothing out (is the pattern still repeated?)`,
      )
  if (!screenOnly) await page.evaluate(unpinBars)
  if (s.frame) await page.evaluate(dimContent, { content: CONTENT, edge: EDGE })
  // `openOut`: a page part that scrolls sideways (the board) is laid out at its full width, so every column is in the pictures; the
  // screen's parts cut it into pictures side by side, each with the page's title row (ruling 1, 2026-12-16).
  if (s.openOut) {
    const opened = await page.evaluate((sel) => {
      const el = document.querySelector(sel)
      if (!el) return false
      for (let e = el; e && e !== document.body; e = e.parentElement) {
        const cs = getComputedStyle(e)
        if (e === el || cs.overflowX !== 'visible' || cs.overflowY !== 'visible') {
          e.style.setProperty('overflow', 'visible', 'important')
        }
      }
      return true
    }, s.openOut.sel)
    if (!opened)
      red.push(`${id}: the part to lay out at full width, ${s.openOut.sel}, is not on the page`)
    await page.waitForTimeout(300)
  }
  // The page's title row (ruling 2, 2026-12-16), marked for the pictures and the accounting.
  if (!s.frame)
    for (const sel of await page.evaluate(markTitleRow, { sels: s.titleRow ?? null, frame: FRAME }))
      red.push(`${id}: the title row's ${sel} is not on the page`)

  // The numbered controls: each found, its label checked, marked in the page for the accounting.
  const found = []
  for (const [k, c] of s.controls.entries()) {
    const el = await locate(page, c.sel, c.nth)
    if ((await el.count()) === 0) {
      red.push(`${id} control "${c.label}": no visible control for ${c.sel}`)
      continue
    }
    await el.scrollIntoViewIfNeeded().catch(() => {})
    // `own`: a whole bar or panel, named by its own aria-label or heading (a field inside it would otherwise give the label).
    const label = c.own
      ? await el.evaluate((e) =>
          (e.getAttribute('aria-label') ?? e.querySelector('h1,h2,h3,h4')?.innerText ?? '')
            .replace(/\s+/g, ' ')
            .trim(),
        )
      : await el.evaluate(labelOf, c.line === 1)
    const ok = typeof c.label === 'string' ? label === c.label : c.label.test(label)
    if (!ok) red.push(`${id}: the label reads "${label}", the list says ${c.label}`)
    const rect = await el.evaluate((e, k) => {
      e.setAttribute('data-guide-n', String(k))
      // The control's own visible label is part of it: an outlined field's floating label stands half above the field's box, and a
      // frame drawn round the box alone would strike it through.
      // So is a count the product sets beside it (a Vuetify badge wrapped round the control alone, as on the bell).
      const wrap = e.closest('.v-badge')
      const count =
        wrap && wrap.querySelector('.v-badge__wrapper')?.contains(e)
          ? [...wrap.querySelectorAll('.v-badge__badge')]
          : []
      // G3: a field's frame takes in the field only. A Vuetify input is measured without its strip of messages under it
      // (`.v-input__details`: the hint, the error, the counter, or an empty row kept for them); its icons beside it stay in.
      const own = e.classList.contains('v-input')
        ? [...e.children].filter((x) => !x.classList.contains('v-input__details'))
        : [e]
      const all = [
        ...own,
        ...own.flatMap((x) => [...x.querySelectorAll('label, .v-label, .v-badge__badge')]),
        ...count,
      ].filter(
        (x) =>
          own.includes(x) || x.checkVisibility({ opacityProperty: true, visibilityProperty: true }),
      )
      const box = (list) => {
        const rs = list
          .map((x) => x.getBoundingClientRect())
          .filter((r) => r.width > 0 && r.height > 0)
        const left = Math.min(...rs.map((r) => r.left))
        const top = Math.min(...rs.map((r) => r.top))
        const right = Math.max(...rs.map((r) => r.right))
        const bottom = Math.max(...rs.map((r) => r.bottom))
        return {
          x: left + window.scrollX,
          y: top + window.scrollY,
          w: right - left,
          h: bottom - top,
        }
      }
      // `core`: the control's own box without its label (a floating label stands half above an outlined field's box): a frame side
      // may run 3px outside it, broken round the label, where the label's own top has a dialog's title right above it (ruling 3).
      return { ...box(all), core: box([...own, ...count]) }
    }, k)
    // `groups`: a frame picture is read one bar at a time (the top bar, its open menu, the side menu), each as the eye reads it.
    const group = s.groups
      ? await el.evaluate((e, g) => g.findIndex((sel) => e.closest(sel)), s.groups)
      : 0
    if (group < 0) red.push(`${id}: "${label}" is in none of the groups ${s.groups.join(' | ')}`)
    const popup = await el.evaluate((e) => e.getAttribute('aria-haspopup'))
    if (popup && popup !== 'false' && !c.opens)
      red.push(
        `${id}: "${label}" opens a ${popup} (aria-haspopup) but the list does not say what it opens (ruling 7)`,
      )
    found.push({ k, rect, label, c, group, cy: rect.y + rect.h / 2 })
  }
  // "Also on this screen": each entry may cover several controls (the same control on every hook, say).
  const also = []
  for (const [k, a] of (s.also ?? []).entries()) {
    const els = await locate(page, a.sel, 'all')
    const n = await els.count()
    if (n === 0) {
      red.push(`${id} also "${a.name}": nothing visible for ${a.sel}`)
      continue
    }
    const labels = []
    for (let i = 0; i < n; i++) {
      const e = els.nth(i)
      labels.push(await e.evaluate(labelOf, false))
      await e.evaluate((el, k) => el.setAttribute('data-guide-also', String(k)), k)
    }
    if (a.label) {
      const bad = labels.find((l) =>
        typeof a.label === 'string' ? l !== a.label : !a.label.test(l),
      )
      if (bad !== undefined)
        red.push(`${id}: an "Also" control reads "${bad}", the list says ${a.label}`)
    }
    also.push({ a, label: labels[0], count: n })
  }
  const missing = await page.evaluate(unaccounted, {
    interactive: INTERACTIVE,
    // `frameAlso`: a menu of the frame, open in the frame picture (it sits in the page's overlay layer, outside the bars).
    frame: [FRAME, ...(s.frameAlso ?? [])].join(','),
    content: CONTENT,
    scope: s.scope ?? null,
    frameOnly: s.frame === true,
    ignore: (s.ignore ?? []).map((i) => i.sel),
    alsoIn: s.scope && !screenOnly && !s.frame ? '[data-guide-title]' : null,
  })
  for (const m of missing)
    red.push(
      `${id}: a control has no number and is not under "Also" (ruling 3): ${m.what ?? `${m.tag}${m.test ? ` data-test=${m.test}` : ''}${m.holder ? ` in ${m.holder}` : ''}${m.role ? ` role=${m.role}` : ''}${m.aria ? ` aria-label="${m.aria}"` : ''}${m.popup ? ` haspopup=${m.popup}` : ''}${m.disabled ? ' (disabled)' : ''} "${m.text}" at ${m.at}`}`,
    )

  // The parts (ruling 2): each from the top of one of the page's own sections to the bottom of another; `left` and `right` cut a page
  // laid out wider than the screen (`openOut`) into pictures side by side.
  const vh = phone ? 844 : 1000
  const docH = await page.evaluate(() => document.documentElement.scrollHeight)
  const W = await page.evaluate(() => document.documentElement.scrollWidth)
  const screenW = await page.evaluate(() => window.innerWidth)
  const contentLeft = await page.evaluate((sel) => {
    const e = [...document.querySelectorAll(sel)].find((x) => x.getBoundingClientRect().width > 0)
    if (!e) return 0
    const cs = getComputedStyle(e)
    return Math.max(
      0,
      Math.floor(
        e.getBoundingClientRect().left +
          window.scrollX +
          parseFloat(cs.paddingLeft) +
          parseFloat(cs.borderLeftWidth),
      ),
    )
  }, CONTENT)
  const edgeOf = async (sel, side) => {
    const page0 = { top: 0, left: 0, bottom: docH, right: W }
    if (sel === 'top' || sel === 'left') return 0
    if (sel === 'bottom') return docH
    if (sel === 'right') return W
    if (sel === 'screen') return screenW // the right edge of the screen as the reader has it (the board's first picture)
    const el = await locate(page, sel, 0)
    if ((await el.count()) === 0) {
      red.push(`${id}: the part's edge ${sel} is not on the page`)
      return page0[side]
    }
    const r = await el.evaluate((e) => {
      const b = e.getBoundingClientRect()
      return {
        top: b.top + window.scrollY,
        bottom: b.bottom + window.scrollY,
        left: b.left + window.scrollX,
        right: b.right + window.scrollX,
      }
    })
    return side === 'top' || side === 'left'
      ? Math.max(0, r[side] - 16)
      : Math.min(page0[side], r[side] + 16)
  }
  const parts = []
  const specs = screenOnly
    ? [{ from: 'top', to: 'top' }]
    : (s.parts ?? [{ from: 'top', to: 'bottom' }])
  for (const [i, p] of specs.entries()) {
    const top = await edgeOf(p.from, 'top')
    // `screenTo` on a screen picture (a full-screen box): it ends 16px below that element, not at the screen's foot (G2; 09-03).
    const bottom = screenOnly
      ? s.screenTo
        ? Math.min(vh, await edgeOf(s.screenTo, 'bottom'))
        : vh
      : await edgeOf(p.to, 'bottom')
    // A picture lower on the page (not from its top) starts where the page's content starts: the frame's side menu beside it would
    // only show some of its items, cut (the frame is explained once, in its own picture: ruling 3).
    const left = p.left
      ? await edgeOf(p.left, 'left')
      : !screenOnly && (i > 0 || p.from !== 'top')
        ? contentLeft
        : 0
    const right = await edgeOf(p.right ?? 'right', 'right')
    const letter = specs.length > 1 ? String.fromCharCode(97 + i) : ''
    // `inner`: where the section itself starts and ends (the picture has 16px more each way): an edge never moves inside it.
    const inner = {
      top: p.from === 'top' ? top : top + 16,
      bottom: screenOnly || p.to === 'bottom' ? bottom : bottom - 16,
    }
    parts.push({
      ...p,
      letter,
      inner,
      top: Math.round(top),
      bottom: Math.round(bottom),
      left: Math.round(left),
      right: Math.round(right),
    })
  }
  // A picture's edge cuts no word or icon of the page (a menu item of the frame beside a section, say): an edge that would is moved
  // to leave it out (not into the section itself), or else out to take it in whole.
  const ink0 = await page.evaluate(pageInk, { interactive: INTERACTIVE })
  if (!screenOnly) {
    // The page's own words, not the frame's side menu beside them (it runs on, cut, at any height: explained once, in its own picture).
    // Beside the content (the frame's side menu) only its words and icons count: its 48px rows would straddle any edge and push it
    // into the picture below; a word of the menu is never cut either (02-06a).
    const solid = [
      ...ink0.words,
      ...ink0.icons,
      ...ink0.controls.filter((r) => r.h <= 60 && r.x >= contentLeft - 1),
    ]
    const across = (p, y) =>
      solid.filter(
        (r) => r.x < p.right && r.x + r.w > p.left && r.y < y - 0.5 && r.y + r.h > y + 0.5,
      )
    for (const p of parts)
      for (let k = 0; k < 6; k++) {
        const top = across(p, p.top)
        const bottom = across(p, p.bottom)
        if (top.length === 0 && bottom.length === 0) break
        if (top.length > 0) {
          ;(p.moves ??= []).push(
            `top ${p.top} crosses ${top.map((r) => `${Math.round(r.y)}..${Math.round(r.y + r.h)}`).join(', ')}`,
          )
          const below = Math.ceil(Math.max(...top.map((r) => r.y + r.h))) + 2
          // (Its 2px of room may fall inside the section when the thing left out touches it: then the edge is the thing's own edge.)
          const last = Math.ceil(Math.max(...top.map((r) => r.y + r.h)))
          p.top =
            below <= p.inner.top
              ? below
              : last <= p.inner.top
                ? last
                : Math.max(0, Math.floor(Math.min(...top.map((r) => r.y))) - 4)
        }
        if (bottom.length > 0) {
          ;(p.moves ??= []).push(
            `bottom ${p.bottom} crosses ${bottom.map((r) => `${Math.round(r.y)}..${Math.round(r.y + r.h)}`).join(', ')}`,
          )
          const above = Math.floor(Math.min(...bottom.map((r) => r.y))) - 2
          const first = Math.floor(Math.min(...bottom.map((r) => r.y)))
          p.bottom =
            above >= p.inner.bottom
              ? above
              : first >= p.inner.bottom
                ? first
                : Math.min(docH, Math.ceil(Math.max(...bottom.map((r) => r.y + r.h))) + 4)
        }
      }
  }
  for (const [i, p] of parts.entries())
    for (const q of parts.slice(0, i))
      if (
        Math.min(p.right, q.right) - Math.max(p.left, q.left) > 40 &&
        Math.min(p.bottom, q.bottom) - Math.max(p.top, q.top) > 40
      )
        red.push(`${id}: parts ${q.letter} and ${p.letter} overlap`)

  // No empty pictures (ruling 2, 2026-12-16): each picture ends just below the last thing it shows (a card's bottom edge close below
  // it included), with room left for a badge below the last control; once the badges are drawn, it is cut again below the last one.
  const inPart = (r, p) =>
    r.x + r.w / 2 >= p.left && r.x + r.w / 2 <= p.right && r.y < p.bottom && r.y + r.h > p.top
  const shownIn = (ink) => [...ink.words, ...ink.controls, ...ink.icons, ...ink.marks]
  // Ruling c (MIN_SIZE): the room a picture may take below its content, to reach its least height: down to the page's end, or to the
  // top of another picture below it that stands across the same columns.
  const pageBox = await page.evaluate(() => ({
    w: document.documentElement.scrollWidth,
    h: document.documentElement.scrollHeight,
  }))
  const roomBelow = (p) =>
    Math.min(
      pageBox.h,
      ...parts
        .filter((q) => q !== p && q.top >= p.bottom - 1 && q.left < p.right && q.right > p.left)
        .map((q) => q.top),
    )
  const roomAbove = (p) =>
    Math.max(
      0,
      ...parts
        .filter((q) => q !== p && q.bottom <= p.top + 1 && q.left < p.right && q.right > p.left)
        .map((q) => q.bottom),
    )
  for (const p of parts) {
    const last = Math.min(
      p.bottom,
      Math.max(
        p.top,
        ...shownIn(ink0)
          .filter((r) => inPart(r, p))
          .map((r) => r.y + r.h),
      ),
    )
    const close = ink0.edges
      .filter(
        (e) =>
          e.x < p.right &&
          e.x + e.w > p.left &&
          e.y < last &&
          e.y + e.h > last &&
          e.y + e.h <= last + 48,
      )
      .map((e) => e.y + e.h)
    p.end = Math.min(p.bottom, Math.max(last, ...close))
    const room = Math.max(p.bottom, roomBelow(p))
    p.bottom = Math.min(p.bottom, Math.ceil(p.end) + 44)
    // Ruling c (MIN_SIZE): never cut shorter than about 300; below the content the page goes on as it is (a card's or a column's
    // own space), where the page has it.
    if (p.bottom - p.top < MIN_SIZE.height && room > p.bottom) {
      p.bottom = Math.min(room, p.top + MIN_SIZE.height)
      p.floored = true
    }
    // At the page's end (a form's last fields): it takes in the page above it instead, down to the picture before it.
    if (p.bottom - p.top < MIN_SIZE.height && roomAbove(p) < p.top) {
      const top = Math.max(roomAbove(p), p.bottom - MIN_SIZE.height)
      ;(p.moves ??= []).push(
        `raised to about ${MIN_SIZE.height} high (ruling c): top ${p.top} to ${top}`,
      )
      p.top = top
      p.floored = true
    }
    // The floor's new edge cuts no word either (G2; 07-08a): it moves out to take in whole a word or icon it would cut.
    if (p.floored) {
      const solid = [...ink0.words, ...ink0.icons]
      const cut = (y) =>
        solid.filter(
          (r) => r.x < p.right && r.x + r.w > p.left && r.y < y - 0.5 && r.y + r.h > y + 0.5,
        )
      for (let k = 0; k < 6 && cut(p.bottom).length > 0; k++) {
        p.bottom = Math.min(
          pageBox.h,
          Math.ceil(Math.max(...cut(p.bottom).map((r) => r.y + r.h))) + 4,
        )
        ;(p.moves ??= []).push(`floored bottom moved below a word it cut: ${p.bottom}`)
      }
      for (let k = 0; k < 6 && cut(p.top).length > 0; k++) {
        p.top = Math.max(0, Math.floor(Math.min(...cut(p.top).map((r) => r.y))) - 4)
        ;(p.moves ??= []).push(`floored top moved above a word it cut: ${p.top}`)
      }
    }
  }
  // No empty sides (ruling H2, 2026-12-16): where the content sits in one column and a third or more of a picture's width shows
  // nothing beside it, the picture is cut to the content's column, with 40px to spare each side (room for a badge beside a control
  // at its edge); the title strip above it is cut to the same width. A box as wide as the picture (the page's own background) is
  // not content.
  const sidesOf = (things, p) => {
    const mine = things.filter((r) => inPart(r, p) && r.w < (p.right - p.left) * 0.95)
    if (mine.length === 0) return null
    return {
      left: Math.min(...mine.map((r) => r.x)),
      right: Math.max(...mine.map((r) => r.x + r.w)),
    }
  }
  const sideCut = !screenOnly && !s.frame && !s.openOut
  if (sideCut)
    for (const p of parts) {
      const c = sidesOf([...shownIn(ink0), ...ink0.edges], p)
      if (!c) continue
      const empty = Math.max(0, c.left - p.left) + Math.max(0, p.right - c.right)
      if (empty < (p.right - p.left) * EMPTY_SIDES) continue
      const left = Math.max(p.left, Math.floor(c.left) - 40)
      const right = Math.min(p.right, Math.ceil(c.right) + 40)
      ;(p.moves ??= []).push(
        `sides cut to the content's column: ${p.left}..${p.right} to ${left}..${right}`,
      )
      p.left = left
      p.right = right
      p.sideCut = true
    }

  // Ruling c (MIN_SIZE): at a computer's width, no picture narrower than about 600, whatever made it narrow (the side cut above, or a
  // part's own left and right, a card): it takes in the page round it, evenly, as far as the page goes.
  if (!phone && !s.frame)
    for (const p of parts) {
      if (p.right - p.left >= MIN_SIZE.width) continue
      const want = Math.min(MIN_SIZE.width, pageBox.w)
      const more = want - (p.right - p.left)
      let left = Math.max(0, p.left - Math.ceil(more / 2))
      const right = Math.min(pageBox.w, left + want)
      left = Math.max(0, right - want)
      ;(p.moves ??= []).push(
        `widened to about ${MIN_SIZE.width} (ruling c): ${p.left}..${p.right} to ${left}..${right}`,
      )
      p.left = left
      p.right = right
      p.widened = true
    }

  // The title row (ruling 2, 2026-12-16): a picture that is not a part b, c, ... of a longer page shows the page's title row; so does
  // a part with `head: true` (the board's second picture). Where the picture does not hold it, it is put above the picture, from the
  // same page, with a dashed line between: the title row's controls are not numbered there (they are under "Also").
  const title = s.frame
    ? null
    : await page.evaluate(() => {
        const rs = [...document.querySelectorAll('[data-guide-title]')].map((e) =>
          e.getBoundingClientRect(),
        )
        if (rs.length === 0) return null
        return {
          left: Math.min(...rs.map((r) => r.left)) + window.scrollX,
          top: Math.min(...rs.map((r) => r.top)) + window.scrollY,
          right: Math.max(...rs.map((r) => r.right)) + window.scrollX,
          bottom: Math.max(...rs.map((r) => r.bottom)) + window.scrollY,
        }
      })
  const titleWords = title
    ? ink0.words.filter(
        (w) =>
          w.x >= title.left - 1 &&
          w.x + w.w <= title.right + 1 &&
          w.y >= title.top - 1 &&
          w.y + w.h <= title.bottom + 1,
      )
    : []
  const holdsTitle = (p) =>
    titleWords.length > 0 &&
    titleWords.every((w) => inPart(w, p) && w.y >= p.top && w.y + w.h <= p.bottom)
  for (const [i, p] of parts.entries()) {
    p.wantsTitle = !s.frame && (i === 0 || p.head === true)
    if (
      !p.wantsTitle ||
      titleWords.length === 0 ||
      screenOnly ||
      (holdsTitle(p) && p.head !== true)
    )
      continue
    p.headRect = {
      left: Math.max(0, Math.floor(title.left - 16)),
      top: Math.max(0, Math.floor(title.top - 12)),
      right: Math.min(W, Math.ceil(title.right + 16)),
      bottom: Math.min(docH, Math.ceil(title.bottom + 12)),
    }
    const h = p.headRect
    // A picture cut at its sides (ruling H2, 2026-12-16): the strip at the picture's width, from the title's own start (the page's
    // name and its tabs); its other end is left out, at a gap between its words and buttons, never through one.
    if (p.sideCut && h.right - h.left > p.right - p.left) {
      let right = h.left + (p.right - p.left)
      const solidOf = [
        ...ink0.words,
        ...ink0.icons,
        ...ink0.controls.filter((r) => r.w <= 400),
      ].filter((r) => r.y < h.bottom && r.y + r.h > h.top)
      for (let k = 0; k < 20; k++) {
        const through = solidOf.filter((r) => r.x < right && r.x + r.w > right)
        if (through.length === 0) break
        right = Math.floor(Math.min(...through.map((r) => r.x))) - 8
      }
      ;(p.moves ??= []).push(`title strip cut to ${h.left}..${right}`)
      h.right = right
    }
    // Taken now, before the numbers are drawn: the strip is there to show where the picture is, not to be numbered again.
    p.headPicture = await page.screenshot({
      fullPage: true,
      clip: { x: h.left, y: h.top, width: h.right - h.left, height: h.bottom - h.top },
      animations: 'disabled',
      caret: 'hide',
    })
  }

  // Number them: by part, then as the eye reads (ruling 4).
  for (const f of found) {
    const at = parts.findIndex(
      (p) =>
        inPart({ x: f.rect.x, w: f.rect.w, y: f.cy, h: 0 }, p) && f.cy >= p.top && f.cy <= p.bottom,
    )
    if (at < 0) red.push(`${id}: "${f.label}" is in none of the pictures (ruling 2)`)
    f.part = at
  }
  const groupsOf = (list) => [...new Set(list.map((f) => f.group))].sort((a, b) => a - b)
  const numbered = parts.flatMap((_, i) => {
    const mine = found.filter((f) => f.part === i)
    return groupsOf(mine).flatMap((g) => readingOrder(mine.filter((f) => f.group === g)))
  })
  numbered.forEach((f, i) => (f.n = i + 1))

  // Ruling H1 (2026-12-16): the rows of one list (switches, menu lines, table rows, cards): numbered controls in one picture with the
  // same left edge and the same width, 3px either way, one under another.
  const lists = []
  // A control whose entry says where its badge goes (`badge: 'inside'`, ruling d of 2026-12-16, or a side) is in no list.
  for (const f of numbered.filter((f) => f.part >= 0 && !f.c.badge)) {
    const r = f.rect
    const list = lists.find(
      (L) =>
        L[0].part === f.part &&
        Math.abs(L[0].rect.x - r.x) <= 3 &&
        Math.abs(L[0].rect.w - r.w) <= 3 &&
        L.every((o) => o.rect.y + o.rect.h <= r.y + 1 || r.y + r.h <= o.rect.y + 1),
    )
    if (list) list.push(f)
    else lists.push([f])
  }
  const down = lists.filter((L) => L.length > 1)
  // The same, side by side (a row of tabs, a bottom bar, Reply / Edit / Delete): the same top edge and height, 3px either way, each
  // touching the next or nearly (4px at most): a badge at the end of one would stand at the start of the next. Buttons further apart
  // (Cancel and Save) keep a badge at each end, which says which is which. A control already in a list going down stays in that one.
  const inDown = new Set(down.flat())
  const across = []
  for (const f of numbered
    .filter((f) => f.part >= 0 && !inDown.has(f) && !f.c.badge)
    .sort((a, b) => a.rect.x - b.rect.x)) {
    const r = f.rect
    const row = across.find((L) => {
      const last = L.at(-1).rect
      return (
        L[0].part === f.part &&
        Math.abs(last.y - r.y) <= 3 &&
        Math.abs(last.h - r.h) <= 3 &&
        r.x - (last.x + last.w) >= -1 &&
        r.x - (last.x + last.w) <= 4
      )
    })
    if (row) row.push(f)
    else across.push([f])
  }
  const listNumbers = [
    ...down.map((L) => ({ dir: 'down', n: L.map((f) => f.n) })),
    ...across.filter((L) => L.length > 1).map((L) => ({ dir: 'across', n: L.map((f) => f.n) })),
  ]

  const rects = () =>
    parts.map((p) => ({
      left: p.left,
      top: p.top,
      right: p.right,
      bottom: p.bottom,
      letter: p.letter,
    }))
  const { failed, where, listFailed } = await page.evaluate(drawBadges, {
    boxes: numbered
      .filter((f) => f.part >= 0)
      .map((f) => {
        const p = parts[f.part]
        return {
          n: f.n,
          rect: f.rect,
          part: f.part,
          left: p.left,
          top: p.top,
          right: p.right,
          bottom: p.bottom,
          inside: f.c.badge === 'inside',
          side: ['above', 'below', 'left', 'right'].includes(f.c.badge) ? f.c.badge : null,
        }
      }),
    mark: MARK,
    number: INK,
    edge: EDGE,
    ink: ink0,
    width: W,
    parts: rects(),
    lists: listNumbers,
  })
  for (const l of listFailed)
    red.push(
      `${id} numbers ${l.join(', ')}: rows of one list, but no one side holds all their badges (ruling H1, 2026-12-16)`,
    )
  if (PROBE) for (const l of listNumbers) where.push(`list ${l.dir}: ${l.n.join(', ')}`)
  for (const n of failed)
    red.push(
      `${id} number ${n}: no place for its badge that covers no text and no control and is cut by nothing`,
    )
  const layer = await page.evaluate(() =>
    [...document.querySelectorAll('[data-guide-frame],[data-guide-badge]')].map((e) => {
      const r = e.getBoundingClientRect()
      return {
        x: r.left + window.scrollX - 1,
        y: r.top + window.scrollY - 1,
        w: r.width + 2,
        h: r.height + 2,
      }
    }),
  )
  for (const p of parts) {
    const drawnEnd = Math.max(p.end, ...layer.filter((r) => inPart(r, p)).map((r) => r.y + r.h))
    // A picture held at its least height (ruling c, MIN_SIZE) keeps it.
    if (!p.floored) p.bottom = Math.min(p.bottom, Math.ceil(drawnEnd) + 16)
  }
  // Ruling 3 on all a picture shows: a control outside the screen's own section (`scope`) but in the picture is accounted too.
  if (s.scope && !screenOnly && !s.frame) {
    const seen = new Set(missing.map((m) => m.at))
    const beside = await page.evaluate(unaccounted, {
      interactive: INTERACTIVE,
      frame: [FRAME, ...(s.frameAlso ?? [])].join(','),
      content: CONTENT,
      scope: null,
      frameOnly: false,
      ignore: (s.ignore ?? []).map((i) => i.sel),
      alsoIn: null,
      within: rects(),
    })
    for (const m of beside.filter((m) => !seen.has(m.at)))
      red.push(
        `${id}: a control in the picture, beside its section, has no number and is not under "Also" (ruling 3): ${m.tag}${m.test ? ` data-test=${m.test}` : ''}${m.holder ? ` in ${m.holder}` : ''}${m.aria ? ` aria-label="${m.aria}"` : ''} "${m.text}" at ${m.at}`,
      )
  }
  // The reviewer's rules on badges, checked on the page as drawn (not trusted from the placing): no text covered, nothing cut.
  const ink2 = await page.evaluate(pageInk, { interactive: INTERACTIVE })
  const drawn = await page.evaluate(badgeProblems, {
    ink: ink2,
    parts: rects(),
    lists: listNumbers,
  })
  for (const d of drawn) red.push(`${id} number ${d.n} ${d.what}`)
  // No empty picture (ruling 2), measured again on the page as drawn.
  for (const p of parts) {
    const last = Math.max(
      p.top,
      ...[...shownIn(ink2), ...layer]
        .filter((r) => inPart(r, p))
        .map((r) => Math.min(r.y + r.h, p.bottom)),
    )
    if (p.bottom - last > 64 && !p.floored)
      red.push(
        `${id}${p.letter ? ` picture ${p.letter}` : ''}: its last ${Math.round(p.bottom - last)}px show nothing (ruling 2: cut it to its content)`,
      )
    // The sides (ruling H2, 2026-12-16), measured again on the page as drawn (its own content, as the cut measures it: not the guide's
    // badges); and the title strip no wider than the picture.
    if (sideCut) {
      const c = sidesOf([...shownIn(ink2), ...ink2.edges], p)
      const width = p.right - p.left
      const empty = c ? Math.max(0, c.left - p.left) + Math.max(0, p.right - c.right) : 0
      if (empty >= width * EMPTY_SIDES && !p.widened)
        red.push(
          `${id}${p.letter ? ` picture ${p.letter}` : ''}: ${Math.round(empty)}px of its ${width}px width show nothing at the sides (ruling H2, 2026-12-16: cut it to the content's column)`,
        )
      if (p.headRect && p.headRect.right - p.headRect.left > width)
        red.push(
          `${id}${p.letter ? ` picture ${p.letter}` : ''}: the title strip is ${p.headRect.right - p.headRect.left}px wide, the picture ${width}px (ruling H2, 2026-12-16: the same width)`,
        )
    }
  }
  const SEP = 20
  const limit = phone ? MAX_HEIGHT.phone : MAX_HEIGHT.wide
  for (const p of parts) {
    const high = p.bottom - p.top + (p.headRect ? p.headRect.bottom - p.headRect.top + SEP : 0)
    if (high > limit)
      red.push(`${id}${p.letter}: the picture is ${high} high; at most ${limit} (ruling 2)`)
    // Ruling c (MIN_SIZE), on the picture as cut: about 600 by 300 at least (the width at a computer's width only). 5% is "about".
    const across = p.right - p.left
    if ((!phone && across < MIN_SIZE.width * 0.95) || high < MIN_SIZE.height * 0.95)
      red.push(
        `${id}${p.letter ?? ''}: the picture is ${Math.round(across)} by ${Math.round(high)}; at least about ${MIN_SIZE.width} by ${MIN_SIZE.height} (ruling c, 2026-12-16: show it inside its card or panel)`,
      )
  }

  const wide = s.openOut
    ? 0
    : await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)
  if (wide > 1)
    console.log(
      `NOTE  ${id}: the page is ${wide}px wider than the screen (said in its description)`,
    )

  const background = await page.evaluate(() => {
    for (let e = document.querySelector('[data-guide-title]'); e; e = e.parentElement) {
      const c = getComputedStyle(e).backgroundColor
      const m = c.match(/rgba?\(([^)]*)\)/)
      const p = m ? m[1].split(/[\s,/]+/).filter(Boolean) : []
      if (p.length === 3 || (p.length === 4 && parseFloat(p[3]) >= 0.95)) return c
    }
    return getComputedStyle(document.body).backgroundColor
  })
  const pictures = []
  for (const p of parts) {
    let picture = await page.screenshot({
      fullPage: !screenOnly,
      clip: { x: p.left, y: p.top, width: p.right - p.left, height: p.bottom - p.top },
      animations: 'disabled',
      caret: 'hide',
    })
    if (p.headPicture) picture = await withHead(ctx, p, picture, background, SEP)
    pictures.push({ p, picture })
  }
  // The title row (ruling 2, 2026-12-16), checked on the pictures as made: in the picture itself, or in the strip above it.
  for (const p of parts) {
    if (!p.wantsTitle) continue
    const where = `${id}${p.letter ? ` picture ${p.letter}` : ''}`
    if (titleWords.length === 0)
      red.push(`${where}: shows no title row of the page (ruling 2); name it with titleRow`)
    else if (!(p.headPicture && p.headRect) && !(holdsTitle(p) && p.head !== true))
      red.push(`${where}: the page's title row is not in the picture (ruling 2)`)
  }
  // The drawers hidden outside the screen (unpinBars) are given back, so a control below can open one.
  await page.evaluate(() => {
    for (const el of document.querySelectorAll('[data-guide-offscreen]')) {
      el.style.removeProperty('visibility')
      el.removeAttribute('data-guide-offscreen')
    }
  })

  // Ruling 7: what opens a dialog, a drawer or a menu is opened once and closed again; destructive ones are cancelled at the confirm box.
  const opened = []
  for (const item of [
    ...numbered.map((f) => ({ c: f.c, label: f.label, n: f.n })),
    ...also.map((x) => ({ c: x.a, label: x.a.name })),
  ]) {
    const o = item.c.opens
    if (!o || o.elsewhere) continue
    // `shut`: on this screen the control is shut (a list of waves while the brand has none, say), so nothing can open. The run checks
    // that it is shut indeed, and opens nothing; a control that is no longer shut makes the run red, so the entry is looked at again.
    if (o.shut) {
      const sel = item.n ? `[data-guide-n="${numbered.find((f) => f.n === item.n).k}"]` : item.c.sel
      const shut = await page
        .locator(sel)
        .filter({ visible: true })
        .first()
        .evaluate(
          (e) =>
            e.disabled === true ||
            e.getAttribute('aria-disabled') === 'true' ||
            e.closest('.v-input--disabled, [aria-disabled="true"], fieldset:disabled') !== null ||
            e.querySelector('input:disabled, button:disabled') !== null,
        )
        .catch(() => false)
      if (!shut)
        red.push(
          `${id}: "${item.label}" is not shut, but the list says it is (${o.shut}); say what it opens (ruling 7)`,
        )
      continue
    }
    // A control inside a menu is found again by its selector once the menu is open (the menu's content is made anew).
    const el =
      item.n && !o.via
        ? page.locator(`[data-guide-n="${numbered.find((f) => f.n === item.n).k}"]`).first()
        : page.locator(item.c.sel).filter({ visible: true }).first()
    try {
      // From a closed page each time: a menu the picture opened (or the last check) is closed first. `keepOpen`: the picture is a
      // sheet that Escape closes itself (the notes sheet), so its controls are checked without it; each box they open has a `close`.
      if (!s.keepOpen) {
        await page.keyboard.press('Escape')
        await page.waitForTimeout(250)
      }
      // `via`: a control inside a menu is reached by opening that menu first.
      if (o.via) {
        await page.locator(o.via).filter({ visible: true }).first().click({ timeout: 5_000 })
        await page.waitForTimeout(400)
      }
      await el.scrollIntoViewIfNeeded()
      await el.click({ timeout: 5_000 })
      await page
        .locator(o.sel)
        .filter({ visible: true })
        .first()
        .waitFor({ state: 'visible', timeout: 6_000 })
    } catch {
      // What did open, if anything: the overlays on the page, for the probe file.
      const open = await page
        .evaluate(() =>
          [
            ...document.querySelectorAll(
              '.v-overlay--active, [role=dialog], [role=menu], [role=listbox]',
            ),
          ]
            .map(
              (e) =>
                `${e.tagName.toLowerCase()}.${[...e.classList].slice(0, 4).join('.')}${e.getAttribute('data-test') ? `[${e.getAttribute('data-test')}]` : ''}`,
            )
            .join(' | '),
        )
        .catch(() => '')
      red.push(
        `${id}: "${item.label}" did not open ${o.what ?? o.sel} (ruling 7)${open ? `; open on the page: ${open}` : ''}`,
      )
      continue
    }
    if (o.close)
      await page
        .locator(o.close)
        .filter({ visible: true })
        .first()
        .click({ timeout: 5_000 })
        .catch(() => {})
    else await page.keyboard.press('Escape')
    const closed = await page
      .locator(o.sel)
      .filter({ visible: true })
      .first()
      .waitFor({ state: 'hidden', timeout: 6_000 })
      .then(() => true)
      .catch(() => false)
    if (!closed)
      red.push(`${id}: ${o.what ?? o.sel}, opened by "${item.label}", did not close again`)
    opened.push({ ...item, o })
    await page.waitForTimeout(250)
  }

  if (errors.length > 0)
    console.log(`NOTE  ${id}: the page reported ${errors.length} script error(s): ${errors[0]}`)
  if (PROBE || red.length > 0) {
    const lines = missing.map(
      (m) =>
        `${m.tag} test=${m.test ?? '-'} in=${m.holder ?? '-'} role=${m.role ?? '-'} aria="${m.aria ?? ''}" popup=${m.popup ?? '-'} ${m.disabled ? 'DISABLED ' : ''}"${m.text}" @${m.at}`,
    )
    writeFileSync(
      join(process.env.UG_LOGS ?? '/tmp', `probe-${id}.txt`),
      `${red.join('\n')}\n----\n${lines.join('\n')}\n---- badges\n${where.join('\n')}\n---- pictures\n${parts.map((p) => `${p.letter || '-'} x ${p.left}..${p.right} y ${p.top}..${p.bottom}${p.headRect ? ` with the title row ${p.headRect.top}..${p.headRect.bottom}` : ''}${(p.moves ?? []).map((m) => `\n    edge moved: ${m}`).join('')}`).join('\n')}\n`,
    )
  }
  await closeAll()
  // A red screen writes nothing: the pictures and the description stay as the last green run left them.
  if (red.length > 0 && !PROBE) die(red.join('\n  '))
  if (red.length > 0) console.log(`PROBE ${id}:\n  ${red.join('\n  ')}`)

  const dir = join(OUT, folder(plan.stage))
  mkdirSync(dir, { recursive: true })
  const mine = new RegExp(`^${plan.nn}[a-z]?-${plan.name}\\.png$`)
  for (const f of readdirSync(dir)) if (mine.test(f)) rmSync(join(dir, f))
  for (const { p, picture } of pictures)
    writeFileSync(join(dir, `${fileOf(id, p.letter)}.png`), picture)
  writeFileSync(
    join(dir, `${fileOf(id)}.md`),
    describe(id, numbered, also, parts, opened, leftOut, wide),
  )
  console.log(
    `OK    ${relative(REPO, join(dir, fileOf(id)))} (${parts.length} picture${parts.length > 1 ? 's' : ''}, ${numbered.length} numbers, ${also.length} also, ${opened.length} opened)`,
  )
}

/** Invented data only (prompt §5h, ruling 4): every e-mail address an invented one, no real company name. */
export function textProblems(id, text) {
  const out = []
  for (const m of text.matchAll(/[^\s"'()<>,;:]*@[^\s"'()<>,;:]*/g)) {
    const address = m[0].replace(/[.!?]+$/, '') // a full stop after an address ends the sentence, it is not part of it
    if (!ALLOWED_ADDRESS.test(address)) out.push(`${id}: the page shows "${address}"`)
  }
  const real = REAL_NAMES.exec(text)
  if (real) out.push(`${id}: the page shows the real company name "${real[1]}"`)
  return out
}

const READERS = {
  agency: 'the agency',
  creator: 'the creator',
  editor: 'the editor',
  client: 'the client',
  admin: 'the platform admin',
}

function describe(id, numbered, also, parts, opened, leftOut, wide) {
  const s = BUILT[id]
  const p = byId.get(id)
  const several = parts.length > 1
  const width =
    s.signIn.width < 600
      ? `phone width (${s.signIn.width}); the app shows the same screen`
      : `computer width (${s.signIn.width})`
  const line = (f) => {
    const who = f.c.who ? ` Who: ${f.c.who}` : ''
    return `${f.n}. **${f.c.name ?? f.label}**: ${f.c.does} Next: ${f.c.next}${who}`
  }
  const lines = [
    `# ${s.title}`,
    '',
    `Reader: ${READERS[p.reader]} · ${width}${several ? ` · ${parts.length} pictures (${parts.map((x) => x.letter).join(', ')}), the numbers continuing` : ''}`,
    '',
    `**Who uses it.** ${s.who}`,
    '',
    `**What it is for.** ${s.what}`,
    '',
    `**How to get there.** ${s.how}`,
    '',
    `**In this picture.** ${s.state}`,
    '',
    `**The usual order.** ${s.usual}`,
    '',
  ]
  const strip = (part) =>
    part.headRect
      ? [
          part.sideCut
            ? 'Above the dashed line: the page\'s title row, to show where this is (the page goes on between the two; its controls are under "Also on this screen"). The picture shows only the page\'s column with this part, so the title row is cut at the same width: its other end is not in the picture.'
            : 'Above the dashed line: the page\'s title row, to show where this is (the page goes on between the two; its controls are under "Also on this screen").',
          '',
        ]
      : []
  if (!several) {
    lines.push(
      `![${s.title}](${fileOf(id)}.png)`,
      '',
      ...strip(parts[0]),
      // No heading over nothing: a screen with no numbered control (10-04) has no "The numbers" part.
      ...(numbered.length > 0 ? ['## The numbers', '', ...numbered.map(line), ''] : []),
    )
  } else {
    for (const [i, part] of parts.entries()) {
      const mine = numbered.filter((f) => f.part === i)
      lines.push(
        `## Picture ${part.letter}: ${part.title}`,
        '',
        `![${s.title}, picture ${part.letter}](${fileOf(id, part.letter)}.png)`,
        '',
        ...strip(part),
        ...(mine.length > 0
          ? mine.map(line)
          : ['No numbers in this picture: it shows what the page says here.']),
        '',
      )
    }
  }
  if (also.length > 0) {
    lines.push('## Also on this screen', '')
    for (const x of also) lines.push(`- **${x.a.name ?? x.label}**: ${x.a.does}`)
    lines.push('')
  }
  const repeats = (s.repeats ?? []).filter((_, i) => leftOut[i] > 0)
  // The heading only over something: a screen with nothing left out of its picture has no "Not shown" part.
  const notShown = [
    ...repeats.map((r) => `- ${r.say}`),
    ...s.notShown.map((l) => `- ${l}`),
    ...(wide > 1
      ? [`- Note: at this width the page is ${wide} pixels wider than the screen.`]
      : []),
  ]
  if (notShown.length > 0)
    lines.push(
      `## Not shown in ${several ? 'these pictures' : 'this picture'}`,
      '',
      ...notShown,
      '',
    )
  if (opened.length > 0) {
    const named = opened.map((o) => (o.n ? `${o.n}` : `"${o.label}"`))
    const cancelled = opened
      .filter((o) => o.o.destructive)
      .map((o) => (o.n ? `${o.n}` : `"${o.label}"`))
    lines.push(
      `Opened in the run, to check that they still open, and closed again: ${named.join(', ')}${cancelled.length > 0 ? ` (of these, ${cancelled.join(', ')} only to the confirm box, then cancelled)` : ''}.`,
      '',
    )
  }
  lines.push(
    `Read from: ${s.read.join(', ')}. The labels above were read from the page when the picture was taken${numbered.some((f) => f.c.name) ? ' (where a control shows counts beside its name, only the name is printed)' : ''}; what each control does was read from the code and its tests.`,
    '',
  )
  return lines.join('\n')
}

async function shoot(step) {
  const list = built().filter((id) => BUILT[id].seed === step)
  if (list.length === 0) return
  const idsNow = ids()
  const browser = await chromium.launch()
  try {
    for (const id of list) await shootOne(browser, id, idsNow)
  } finally {
    await browser.close()
  }
}

/** Where a planned screen is, with "same" read as the place of the screen before it. */
function places(screens) {
  let place = ''
  return screens.map((p) => {
    if (!p.where.startsWith('same'))
      place = p.where.replace(/ \((dialog|changed part|drawer|sheet)[^)]*\)$/, '')
    return p.where.startsWith('same') ? p.where.replace(/^same/, place) : p.where
  })
}

function screenLine(p, where, link) {
  const b = BUILT[p.id]
  const what = b ? b.what.split('. ')[0].replace(/\.$/, '') : where
  const name = b ? `[${p.nn} ${b.title}](${link}${fileOf(p.id)}.md)` : `${p.nn} ${p.name}`
  return `- ${name}: ${what}. Reader: ${READERS[p.reader]}${b ? '' : ' (picture to come)'}.`
}

function readmes() {
  for (const [stage, r] of Object.entries(READMES)) {
    const [, , name] = STAGES.find(([n]) => n === stage)
    const screens = PLAN.filter((p) => p.stage === stage)
    const where = places(screens)
    const md = [
      `# Stage ${stage}: ${name}`,
      '',
      '## Before you start',
      '',
      ...r.before.map((l) => `- ${l}`),
      '',
      '## The screens, in order',
      '',
      ...screens.map((p, i) => screenLine(p, where[i], '')),
      '',
      '## What happens next',
      '',
      ...r.next.map((l) => `- ${l}`),
      '',
    ].join('\n')
    const dir = join(OUT, folder(stage))
    mkdirSync(dir, { recursive: true })
    writeFileSync(join(dir, 'README.md'), md)
    console.log(`OK    ${relative(REPO, join(dir, 'README.md'))}`)
  }
  // The main README: what the guide is, the stages, then each reader's own list, the frame first (ruling 3).
  const md = [...MAIN_README.top, '', '## The stages, in the order of one wave', '']
  for (const [n, f, name] of STAGES) {
    const count = PLAN.filter((p) => p.stage === n).length
    const done = PLAN.filter((p) => p.stage === n && BUILT[p.id]).length
    const readme = READMES[n] ? `[${n} ${name}](${n}-${f}/README.md)` : `${n} ${name}`
    md.push(`- ${readme}: ${done} of ${count} screens with pictures.`)
  }
  md.push('', '## Each reader, in order', '')
  for (const reader of ['agency', 'creator', 'editor', 'client', 'admin']) {
    md.push(`### ${READERS[reader][0].toUpperCase()}${READERS[reader].slice(1)}`, '')
    const mine = PLAN.filter((p) => p.reader === reader)
    for (const p of mine) {
      const stageScreens = PLAN.filter((x) => x.stage === p.stage)
      const where = places(stageScreens)[stageScreens.indexOf(p)]
      md.push(
        screenLine(p, where, `${folder(p.stage)}/`)
          .replace(/^- \[(\d\d)/, `- [${p.stage}-$1`)
          .replace(/^- (\d\d) /, `- ${p.stage}-$1 `),
      )
    }
    md.push('')
  }
  md.push(...MAIN_README.bottom, '')
  writeFileSync(join(OUT, 'README.md'), md.join('\n'))
  console.log(`OK    ${relative(REPO, join(OUT, 'README.md'))}`)
}

const [cmd, arg] = process.argv.slice(2)
// Run as the program (not imported by the check of the checks): compared by real path, as the run's copy lies in a folder reached
// through a link (/var is /private/var on a Mac), and a mere text compare would run nothing and pass.
if (realpathSync(process.argv[1]) !== realpathSync(fileURLToPath(import.meta.url))) {
  // imported (the check of the checks): run nothing
} else if (cmd === 'coverage') coverage()
else if (cmd === 'seed-steps') {
  const steps = new Set(built().map((id) => BUILT[id].seed))
  const order = (await import('./screens.mjs')).STEPS
  // The list must be the seeder's own, and every screen's step in it: a step missing from it would drop its screens from the run
  // without a word (found by the stage 07 helper, 2026-12-16).
  const php = readFileSync(
    join(REPO, 'apps', 'api', 'database', 'seeders', 'GuideWalkSeeder.php'),
    'utf8',
  )
  const seeder = [
    ...(php.match(/const array STEPS = \[([^\]]*)\]/)?.[1] ?? '').matchAll(/'([a-z]+)'/g),
  ].map((m) => m[1])
  if (seeder.join(' ') !== order.join(' '))
    die(
      `screens.mjs STEPS (${order.join(' ')}) is not GuideWalkSeeder::STEPS (${seeder.join(' ') || 'not found'}).`,
    )
  const unknown = [...steps].filter((s) => !order.includes(s))
  if (unknown.length)
    die(
      `screens ${built()
        .filter((id) => unknown.includes(BUILT[id].seed))
        .join(', ')} name a step not in STEPS: ${unknown.join(', ')}.`,
    )
  console.log(order.filter((s) => steps.has(s)).join(' '))
} else if (cmd === 'shoot') await shoot(arg)
else if (cmd === 'readmes') readmes()
else die('usage: shoot.mjs coverage | seed-steps | shoot <step> | readmes')
