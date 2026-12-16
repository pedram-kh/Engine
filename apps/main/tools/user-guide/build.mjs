// The finished guides (the reviewer's prompt of 2026-12-16, part 4): from the committed folders of docs/user-guide, one guide for each
// reader (the agency, the creator, the editor, the client), each as ONE web page and ONE PDF made from that page.
//
//   node build.mjs <out folder> [--draft]
//
// Run by build.sh, which names the folder (~/Desktop/catalyst-user-guide) and passes GUIDE_PASSWORD in the environment, nowhere else.
// - <out>/pdf/<reader>.pdf: always, with no lock.
// - <out>/site/: only with GUIDE_PASSWORD set. One static site: index.html (the four guides), <reader>/index.html, robots.txt. Every
//   page is stored compressed and encrypted (gzip, then AES-GCM, 256 bits; the key from the password by PBKDF2-SHA-256, a random salt, 600 000 rounds; a random
//   IV per page) and opened in the browser with Web Crypto, with no outside script; the pictures are inside the encrypted page. One
//   password for every page; "Remember on this device" keeps the key (not the password) in the tab's session storage only.
//   Without GUIDE_PASSWORD the site is not built and the run says so (exit 3, after the PDFs).
// - Checks, red (exit 1) when they fail: every screen of a reading list is in its guide (with --draft, a screen not built yet is listed
//   and passes); every picture loads (in the page as built, opened with the password, and in the page the PDF is made from); no text
//   names a file path or a code host; every line that says "not verified", "not proven" or "not read" is listed in the report;
//   the right password opens every page, a wrong one opens none, and no picture or sentence of a guide stands in the site's files.
// The password is never printed, never written to a file and never put in a URL.
import { createServer } from 'node:http'
import { createRequire } from 'node:module'
import { webcrypto, randomBytes } from 'node:crypto'
import { existsSync, mkdirSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { gzipSync } from 'node:zlib'

const HERE = dirname(fileURLToPath(import.meta.url))
const REPO = join(HERE, '..', '..', '..', '..')
const DOCS = join(REPO, 'docs', 'user-guide')
const require = createRequire(join(REPO, 'apps', 'main', 'package.json'))
const { chromium } = require('@playwright/test')

const OUT = process.argv[2]
const DRAFT = process.argv.includes('--draft')
if (!OUT || !OUT.startsWith('/')) die('usage: node build.mjs <absolute out folder> [--draft]')

const READERS = [
  { key: 'agency', heading: 'The agency', title: 'For the agency', frame: '00-01' },
  { key: 'creator', heading: 'The creator', title: 'For the creator', frame: '00-02' },
  { key: 'editor', heading: 'The editor', title: 'For the editor', frame: '00-03' },
  { key: 'client', heading: 'The client', title: 'For the client (the brand)', frame: '00-04' },
]
/** Who works in a stage, in words (for a stage with nothing for this reader). */
const WHO = {
  agency: 'the agency',
  creator: 'the creator',
  editor: 'the editor',
  client: 'the client',
  admin: 'the platform admin',
}
/** The readers' order in a sentence that names several ("the agency, the client and the creator work here"). */
const WHO_ORDER = ['agency', 'client', 'creator', 'editor', 'admin']
/**
 * "The Production Line in ten steps" (ruling 1d of batch D): one line for each stage 01 to 10, who does what, written from the stage
 * READMEs. A reader's own steps (the stages its reading list has screens in) are printed in bold.
 */
const STEPS = [
  "the agency gives the brand's people access to the client portal and sends the onboarding questionnaire; the client answers it.",
  'the agency makes the wave and its campaign; creators apply to the campaign or are invited.',
  'the agency writes the selling points (USPs), the personas, the messaging matrix and the concepts.',
  'the agency shares the strategy; the client approves it, asks for changes or comments.',
  'the agency chooses the creators and writes a script for each; the creator accepts the job.',
  "the client approves the creators and their scripts (or the agency records the client's answer).",
  'the agency sends the brief; the creator reads it, films and uploads the footage; the agency reviews it.',
  'the agency gives the editing job to an editor; the editor makes the ads; the agency reviews them and asks for changes.',
  'the agency sends the ads to the client; the client approves them or asks for changes, which go back to the editor.',
  "the agency follows the whole wave on Progress and asks the AI for drafts; the platform admin sets the AI's limits.",
]
const ITERATIONS = 600_000

const red = []
const report = []
function die(message) {
  console.error(`BUILD FAILED: ${message}`)
  process.exit(1)
}

// ---- Reading the committed folders --------------------------------------------------------------------------------------

/** The stages, in the main README's order and words ("## The stages, in the order of one wave"), each with its folder and
 * its own README (empty while a stage has none). */
function stages() {
  const main = readFileSync(join(DOCS, 'README.md'), 'utf8')
  const folders = readdirSync(DOCS, { withFileTypes: true })
    .filter((d) => d.isDirectory())
    .map((d) => d.name)
  const out = []
  for (const line of section(main, 'The stages, in the order of one wave')) {
    const m =
      /^\[(\d\d) (.+?)\]\(([^/]+)\/README\.md\)/.exec(line) ??
      /^(\d\d) (.+?): \d+ of \d+ screens/.exec(line)
    if (!m) {
      red.push(`the main README's stage line is not understood: ${line.slice(0, 80)}`)
      continue
    }
    const folder = m[3] ?? folders.find((f) => f.startsWith(`${m[1]}-`)) ?? null
    const readme = folder ? join(DOCS, folder, 'README.md') : null
    out.push({
      nn: m[1],
      folder,
      title: m[2],
      readme: readme && existsSync(readme) ? readFileSync(readme, 'utf8') : '',
    })
  }
  if (out.length !== 11 || out.some((st, i) => st.nn !== String(i).padStart(2, '0')))
    red.push(
      `the main README does not list the stages 00 to 10 in order (${out.map((st) => st.nn).join(' ')})`,
    )
  return out
}

/** A README's section by its "## " heading, as its list lines. */
function section(text, heading) {
  const lines = text.split('\n')
  const at = lines.findIndex((l) => l.trim() === `## ${heading}`)
  if (at < 0) return []
  const out = []
  for (const line of lines.slice(at + 1)) {
    if (/^#{1,3} /.test(line)) break
    if (line.startsWith('- ')) out.push(line.slice(2))
    else if (/^\s+\S/.test(line) && out.length) out[out.length - 1] += ` ${line.trim()}`
  }
  return out
}

/** The reading lists of the main README: for each reader, its screens in order (id, built or not, file). */
function readingLists() {
  const text = readFileSync(join(DOCS, 'README.md'), 'utf8')
  const lists = {}
  let reader = null
  for (const line of text.split('\n')) {
    const h = /^### (.+)$/.exec(line)
    if (h) {
      reader = READERS.find((r) => r.heading === h[1])?.key ?? `other:${h[1]}`
      lists[reader] = []
      continue
    }
    if (/^## /.test(line)) reader = null
    if (!reader || !line.startsWith('- ')) continue
    const built = /^- \[(\d\d-\d\d) [^\]]*\]\(([^)]+\.md)\)/.exec(line)
    const todo = /^- (\d\d-\d\d) /.exec(line)
    if (built) lists[reader].push({ id: built[1], file: built[2] })
    else if (todo) lists[reader].push({ id: todo[1], file: null })
  }
  return lists
}

// ---- A small Markdown reader (the forms the guide's files use: headings, paragraphs, lists, bold, pictures) -------------

function blocks(text) {
  const out = []
  let open = null
  for (const raw of text.split('\n')) {
    const line = raw.replace(/\s+$/, '')
    if (line === '') {
      open = null
      continue
    }
    let m
    if ((m = /^(#{1,4}) (.+)$/.exec(line))) {
      out.push({ kind: 'h', level: m[1].length, text: m[2] })
      open = null
    } else if ((m = /^!\[([^\]]*)\]\(([^)]+)\)$/.exec(line))) {
      out.push({ kind: 'img', alt: m[1], src: m[2] })
      open = null
    } else if ((m = /^- (.*)$/.exec(line))) {
      if (!open || open.kind !== 'ul') out.push((open = { kind: 'ul', items: [] }))
      open.items.push(m[1])
    } else if ((m = /^(\d+)\. (.*)$/.exec(line))) {
      if (!open || open.kind !== 'ol')
        out.push((open = { kind: 'ol', start: Number(m[1]), items: [] }))
      open.items.push(m[2])
    } else if (/^\s+\S/.test(line) && open && (open.kind === 'ul' || open.kind === 'ol')) {
      open.items[open.items.length - 1] += ` ${line.trim()}`
    } else if (open && open.kind === 'p') {
      open.text += ` ${line.trim()}`
    } else {
      out.push((open = { kind: 'p', text: line }))
    }
  }
  return out
}

const esc = (s) =>
  s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;')

/** Inline text: bold, and a screen's number "(07-02)" linked when that screen is in this guide. */
function inline(text, present) {
  let h = esc(text)
  h = h.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
  h = h.replace(/`([^`]+)`/g, '<code>$1</code>')
  // A Markdown link: its words only (the reader's text names no file and no code host).
  h = h.replace(/\[([^\]]+)\]\(([^)]+)\)/g, '$1')
  h = h.replace(/\b(\d\d-\d\d)\b/g, (id) => (present.has(id) ? `<a href="#s-${id}">${id}</a>` : id))
  return h
}

// ---- One screen, one stage, one guide ----------------------------------------------------------------------------------

/** One screen's HTML: its title, its words, each picture with the start of its list kept with it, Also, Not shown. */
function screenHtml(id, folder, file, present, pictures) {
  const path = join(DOCS, folder, file)
  const text = readFileSync(path, 'utf8')
  const bs = blocks(text)
  const phone = /phone width/.test(text)
  const parts = []
  let title = id
  for (let i = 0; i < bs.length; i++) {
    const b = bs[i]
    if (b.kind === 'h' && b.level === 1) {
      title = b.text
      continue
    }
    // Tooling, not the reader's (ruling 1a of batch D): which controls the run opened to check them stays in the .md files only.
    if (b.kind === 'p' && /^(Reader: |Read from: |Opened in the run, )/.test(b.text)) continue
    if (b.kind === 'img') {
      // The picture, with the heading above it ("Picture a: …") and the first two lines of its numbers, kept on one page.
      const keep = []
      const prev = parts.length && parts[parts.length - 1]
      if (prev && prev.startsWith('<h4 class="pic">')) keep.unshift(parts.pop())
      const png = join(DOCS, folder, b.src)
      if (!existsSync(png)) red.push(`${id}: the picture ${b.src} is not in the folder`)
      else pictures.push(png)
      const data = existsSync(png) ? readFileSync(png).toString('base64') : ''
      keep.push(
        `<img class="${phone ? 'phone' : 'wide'}" alt="${esc(b.alt)}" src="data:image/png;base64,${data}">`,
      )
      let j = i + 1
      if (bs[j]?.kind === 'h' && bs[j].text === 'The numbers') {
        keep.push(`<h4>The numbers</h4>`)
        j++
      }
      if (bs[j]?.kind === 'ol') {
        const ol = bs[j]
        const head = ol.items.slice(0, 2)
        const rest = ol.items.slice(2)
        keep.push(
          `<ol class="head" start="${ol.start}">${head.map((t) => `<li>${inline(t, present)}</li>`).join('')}</ol>`,
        )
        parts.push(`<div class="keep">${keep.join('')}</div>`)
        if (rest.length)
          parts.push(
            `<ol class="rest" start="${ol.start + 2}">${rest.map((t) => `<li>${inline(t, present)}</li>`).join('')}</ol>`,
          )
        i = j
      } else {
        parts.push(`<div class="keep">${keep.join('')}</div>`)
        i = j - 1
      }
      continue
    }
    if (b.kind === 'h') {
      const pic = /^Picture [a-z]: /.test(b.text)
      parts.push(`<h4${pic ? ' class="pic"' : ''}>${inline(b.text, present)}</h4>`)
    } else if (b.kind === 'p') parts.push(`<p>${inline(b.text, present)}</p>`)
    else if (b.kind === 'ul')
      parts.push(`<ul>${b.items.map((t) => `<li>${inline(t, present)}</li>`).join('')}</ul>`)
    else if (b.kind === 'ol')
      parts.push(
        `<ol start="${b.start}">${b.items.map((t) => `<li>${inline(t, present)}</li>`).join('')}</ol>`,
      )
  }
  return {
    title,
    html: `<section class="screen" id="s-${id}"><h3><span class="id">${id}</span> ${inline(title, present)}</h3>${parts.join('\n')}</section>`,
  }
}

const CSS = `
:root { color-scheme: light; }
* { box-sizing: border-box; }
body { margin: 0; background: #fbfbf8; color: #1d1d1b; font: 17px/1.55 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; }
main { max-width: 1180px; margin: 0 auto; padding: 32px 28px 80px; }
h1 { font-size: 40px; line-height: 1.15; margin: 0 0 12px; }
h2 { font-size: 28px; margin: 56px 0 12px; padding-top: 12px; border-top: 2px solid #d9d9d2; }
h3 { font-size: 22px; margin: 40px 0 10px; }
h4 { font-size: 17px; margin: 22px 0 8px; }
h3 .id { color: #6b6b63; font-weight: 600; margin-right: 6px; }
p, li { max-width: 860px; }
a { color: #1f5fbf; }
img { display: block; max-width: 100%; height: auto; margin: 10px 0 14px; border: 1px solid #d0d0c8; border-radius: 6px; background: #111; }
img.phone { max-width: 390px; }
.cover { min-height: 70vh; display: flex; flex-direction: column; justify-content: center; }
.cover .product { font-size: 20px; color: #6b6b63; letter-spacing: .02em; }
.cover .reader { font-size: 26px; margin-top: 18px; }
.cover .date { color: #6b6b63; margin-top: 8px; }
.cover .invented { color: #6b6b63; margin-top: 40px; font-size: 15px; }
/* List numbers in a face whose "1" has a foot: in the system face a "10" can read as "I0" (ruling 1b of batch D). Drawn by the
   list's own counter (it keeps a list's start), as Chrome prints a list's own marker in the text's face whatever ::marker says. */
ol > li { list-style: none; position: relative; }
ol > li::before { content: counter(list-item) "."; position: absolute; right: 100%; padding-right: .45em; white-space: nowrap; font-family: Verdana, "DejaVu Sans", sans-serif; font-size: .92em; font-weight: normal; font-variant-numeric: lining-nums tabular-nums; }
#steps li { margin: 6px 0; }
#steps .yours { margin-top: 14px; }
nav.toc ol { padding-left: 36px; } /* room for "10." and up: a number wider than its list's room is cut at the page's edge */
nav.toc li { margin: 2px 0; }
nav.toc ul { margin: 2px 0 8px; padding-left: 20px; font-size: 15px; }
ol.head { margin-bottom: 0; }
ol.rest { margin-top: 0; }
.nothing { font-style: italic; color: #4a4a44; }
.screen { border-top: 1px solid #e4e4dc; }
footer { margin-top: 60px; color: #6b6b63; font-size: 14px; }
@page { size: A4; margin: 16mm 14mm 18mm; }
@media print {
  body { background: #fff; font-size: 11pt; }
  main { max-width: none; padding: 0; }
  .cover { min-height: 240mm; break-after: page; }
  nav.toc { break-after: page; }
  h2 { break-before: page; border-top: none; margin-top: 0; }
  h2.empty { break-before: auto; margin-top: 28px; font-size: 20px; }
  h2, h3, h4 { break-after: avoid; }
  .keep { break-inside: avoid; }
  img { max-height: 200mm; width: auto; max-width: 100%; break-inside: avoid; }
  img.phone { max-width: 70mm; }
  a { color: inherit; text-decoration: none; }
  .home { display: none; }
}
`

/** One reader's guide, as a whole HTML document (the plaintext the PDF is made from, and the site page before its lock). */
function guide(reader, all, lists, date) {
  const list = lists[reader.key] ?? []
  const present = new Set(list.filter((s) => s.file).map((s) => s.id))
  present.add(reader.frame)
  const pictures = []
  const toc = []
  const body = []
  // The frame picture of stage 00 for this reader.
  const frame = (lists[reader.key] ?? []).find((s) => s.id === reader.frame)
  if (!frame?.file)
    red.push(`${reader.key}: the frame picture ${reader.frame} is not in its reading list`)
  for (const s of list)
    if (!s.file) {
      if (DRAFT) report.push(`${reader.key}: ${s.id} has no picture yet (draft build)`)
      else red.push(`${reader.key}: ${s.id} of the reading list has no picture`)
    }
  const read = readFileSync(join(DOCS, 'README.md'), 'utf8')
  const howTo = section(read, 'How to read a picture')
  body.push(
    `<section id="how"><h2>How to read a picture</h2><ul>${howTo.map((t) => `<li>${inline(t, present)}</li>`).join('')}</ul></section>`,
  )
  toc.push(`<li><a href="#how">How to read a picture</a></li>`)
  // The ten steps, this reader's own in bold, and where its part starts (ruling 1d of batch D).
  const own = (nn) => list.some((s) => s.file && s.id.startsWith(`${nn}-`))
  const steps = all.filter((st) => st.nn !== '00')
  const first = steps.find((st) => own(st.nn))
  if (steps.length !== STEPS.length)
    red.push(`the ten steps have ${STEPS.length} lines for ${steps.length} stages`)
  body.push(
    `<section id="steps"><h2>The Production Line in ten steps</h2><ol>${steps
      .map((st, i) => {
        const line = `${esc(st.title)}: ${esc(STEPS[i] ?? '')}`
        return `<li>${own(st.nn) ? `<b>${line}</b>` : line}</li>`
      })
      .join('')}</ol><p class="yours">${
      first ? `Your part starts at step ${Number(first.nn)}.` : 'None of the steps is yours.'
    }</p></section>`,
  )
  toc.push(`<li><a href="#steps">The Production Line in ten steps</a></li>`)
  if (frame?.file) {
    const [folder, file] = frame.file.split('/')
    const f = screenHtml(frame.id, folder, file, present, pictures)
    body.push(`<section id="frame"><h2>Around every page</h2>${f.html}</section>`)
    toc.push(`<li><a href="#frame">Around every page</a></li>`)
  }
  // Who works in some stages, in words ("the agency, the client and the creator").
  const whoIn = (nns) => {
    const who = new Set()
    for (const [k, l] of Object.entries(lists))
      if (l.some((s) => nns.some((nn) => s.id.startsWith(`${nn}-`))))
        who.add(k.replace(/^other:.*/, 'admin'))
    const names = [...who]
      .sort((a, b) => WHO_ORDER.indexOf(a) - WHO_ORDER.indexOf(b))
      .map((k) => WHO[k] ?? k)
    return {
      said: names.length > 1 ? `${names.slice(0, -1).join(', ')} and ${names.at(-1)}` : names[0],
      many: names.length > 1,
    }
  }
  const later = steps.filter((st) => own(st.nn))
  for (let at = 0; at < steps.length; at++) {
    const st = steps[at]
    // Several stages in a row with nothing for this reader: ONE short block (ruling 1c of batch D), not a heading for each.
    let end = at
    while (!own(st.nn) && end + 1 < steps.length && !own(steps[end + 1].nn)) end++
    if (end > at) {
      const run = steps.slice(at, end + 1).map((x) => x.nn)
      const name = `Stages ${run[0]} ${run.length === 2 ? 'and' : 'to'} ${run.at(-1)}`
      const { said, many } = whoIn(run)
      const before = later.some((x) => x.nn < run[0])
      const next = later.find((x) => x.nn > run.at(-1))
      const yours = next
        ? `your work starts${before ? ' again' : ''} in stage ${next.nn}`
        : `your part ends with stage ${later.at(-1)?.nn ?? '00'}`
      toc.push(`<li><a href="#st-${run[0]}">${name}: the work of others</a></li>`)
      body.push(
        `<section class="run"><h2 id="st-${run[0]}" class="empty">${name}</h2><p class="nothing">${name}: ${said ?? 'others'} ${
          many ? 'work' : 'works'
        } here; ${yours}.</p></section>`,
      )
      at = end
      continue
    }
    const mine = list.filter((s) => s.file && s.id.startsWith(`${st.nn}-`))
    const anchor = `st-${st.nn}`
    toc.push(
      `<li><a href="#${anchor}">Stage ${st.nn}: ${esc(st.title)}</a>${
        mine.length
          ? `<ul>${mine.map((s) => `<li><a href="#s-${s.id}">${s.id}</a> <span data-title="${s.id}"></span></li>`).join('')}</ul>`
          : ''
      }</li>`,
    )
    const parts = [
      `<h2 id="${anchor}"${mine.length ? '' : ' class="empty"'}>Stage ${st.nn}: ${esc(st.title)}</h2>`,
    ]
    if (!st.readme && mine.length)
      (DRAFT ? report : red).push(`stage ${st.nn}: no README.md in ${st.folder}`)
    if (mine.length === 0) {
      const { said, many } = whoIn([st.nn])
      parts.push(
        `<p class="nothing">Nothing for ${WHO[reader.key]} in this stage: ${said ?? 'others'} ${many ? 'work' : 'works'} here.</p>`,
      )
    } else {
      const before = section(st.readme, 'Before you start')
      const next = section(st.readme, 'What happens next')
      parts.push(
        `<h3>Before you start</h3><ul>${before.map((t) => `<li>${inline(t, present)}</li>`).join('')}</ul>`,
      )
      for (const s of mine) {
        const [folder, file] = s.file.split('/')
        const one = screenHtml(s.id, folder, file, present, pictures)
        parts.push(one.html)
        toc[toc.length - 1] = toc[toc.length - 1].replace(
          `<span data-title="${s.id}"></span>`,
          esc(one.title),
        )
      }
      parts.push(
        `<h3>What happens next</h3><ul>${next.map((t) => `<li>${inline(t, present)}</li>`).join('')}</ul>`,
      )
    }
    body.push(`<section>${parts.join('\n')}</section>`)
  }
  const html = `<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="robots" content="noindex, nofollow">
<meta name="viewport" content="width=device-width, initial-scale=1"><title>Catalyst Production Line: ${esc(reader.title.toLowerCase())}</title>
<style>${CSS}</style></head><body><main>
<section class="cover"><div class="product">Catalyst Production Line</div><h1>The user guide</h1>
<div class="reader">${esc(reader.title)}</div><div class="date">${esc(date)}</div>
<p class="invented">Every person, brand and wave in this guide is invented.</p></section>
<nav class="toc"><h2>Contents</h2><ol>${toc.join('')}</ol></nav>
${body.join('\n')}
<footer class="home"><a href="../index.html">All guides</a></footer>
</main></body></html>`
  // No file path and no code host in the reader's text (the pictures' data aside); every screen of the list is in the guide;
  // every line that says "not verified", "not proven" or "not read" is listed in the report.
  const words = html.replace(/data:image\/png;base64,[A-Za-z0-9+/=]+/g, '')
  for (const s of list)
    if (s.file && !html.includes(`id="s-${s.id}"`))
      red.push(`${reader.key}: ${s.id} is not in the guide`)
  const sentences = words
    .replace(/<[^>]+>/g, ' ')
    .replace(/&quot;/g, '"')
    .replace(/&amp;/g, '&')
    .split(/(?<=[.:])\s+/)
  for (const t of sentences)
    if (/\bnot (verified|proven)\b/i.test(t))
      report.push(`${reader.key}: "${t.trim().slice(0, 160)}"`)
  for (const bad of [
    /github\.com/i,
    /\bapps\/(main|api|portal|admin)\b/,
    /\.(vue|php|mjs|ts)\b/,
    /\bdocs\/user-guide\b/,
  ])
    if (bad.test(words)) red.push(`${reader.key}: the text names a file or a code host (${bad})`)
  // Ruling 1a of batch D: the run's own line is not the reader's.
  if (/Opened in the run/.test(words))
    red.push(`${reader.key}: the line "Opened in the run" is in the guide`)
  // Ruling 1c of batch D: no two empty stages in a row each with a heading of its own.
  const empties = [...html.matchAll(/<h2 id="st-(\d\d)" class="empty">Stage \d\d:/g)].map((m) =>
    Number(m[1]),
  )
  for (let i = 1; i < empties.length; i++)
    if (empties[i] === empties[i - 1] + 1)
      red.push(
        `${reader.key}: stages ${empties[i - 1]} and ${empties[i]} have nothing for this reader, each with its own heading`,
      )
  return { html, pictures: new Set(pictures).size, screens: list.filter((s) => s.file).length }
}

// ---- The lock ----------------------------------------------------------------------------------------------------------

const b64 = (u8) => Buffer.from(u8).toString('base64')

/** In the page: every picture that does not load whole, with why. One at a time (decoding them all at once can make the
 * browser give up on some). A picture loads when the browser decodes it and draws it with no hole: drawn small, every pixel
 * of a screenshot is opaque; a picture cut short draws transparent. */
const BROKEN_PICTURES = async () => {
  const out = []
  const c = document.createElement('canvas')
  c.width = 48
  c.height = 48
  const g = c.getContext('2d', { willReadFrequently: true })
  for (const img of document.images) {
    try {
      await img.decode()
    } catch (e) {
      out.push(`${img.alt} (it does not decode: ${e?.name ?? e})`)
      continue
    }
    if (img.naturalWidth === 0) {
      out.push(`${img.alt} (no size)`)
      continue
    }
    g.clearRect(0, 0, 48, 48)
    g.drawImage(img, 0, 0, 48, 48)
    const px = g.getImageData(0, 0, 48, 48).data
    let holes = 0
    for (let i = 3; i < px.length; i += 4) if (px[i] < 250) holes++
    if (holes) out.push(`${img.alt} (${holes} of 2304 sample points are empty)`)
  }
  return out
}

async function keyOf(password, salt) {
  const base = await webcrypto.subtle.importKey(
    'raw',
    new TextEncoder().encode(password),
    'PBKDF2',
    false,
    ['deriveKey'],
  )
  return webcrypto.subtle.deriveKey(
    { name: 'PBKDF2', salt, iterations: ITERATIONS, hash: 'SHA-256' },
    base,
    { name: 'AES-GCM', length: 256 },
    false,
    ['encrypt'],
  )
}

/** A locked page: the guide's whole document, encrypted, with one password field. Nothing of the guide is readable in it. */
async function locked(html, key, salt) {
  const iv = randomBytes(12)
  const sealed = new Uint8Array(
    await webcrypto.subtle.encrypt(
      { name: 'AES-GCM', iv },
      key,
      gzipSync(Buffer.from(html, 'utf8'), { level: 9 }),
    ),
  )
  return `<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="robots" content="noindex, nofollow">
<meta name="viewport" content="width=device-width, initial-scale=1"><title>Guide</title>
<style>
body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #fbfbf8; color: #1d1d1b; font: 17px/1.5 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; }
form { width: min(360px, 90vw); display: grid; gap: 12px; }
input[type=password] { font: inherit; padding: 10px 12px; border: 1px solid #9a9a92; border-radius: 6px; }
button { font: inherit; padding: 10px 12px; border: 0; border-radius: 6px; background: #1d1d1b; color: #fff; cursor: pointer; }
.keep { font-size: 15px; display: flex; gap: 8px; align-items: center; }
#err { color: #a11; margin: 0; }
</style></head><body>
<form id="lock" autocomplete="off"><p>This guide is locked. Type the password you were given.</p><label for="pw">Password</label>
<input id="pw" type="password" autocomplete="current-password" autofocus required>
<label class="keep"><input id="keep" type="checkbox"> Remember on this device (until this tab is closed)</label>
<button type="submit">Open</button><p id="err" role="alert" hidden>This password does not open the guide.</p></form>
<script id="sealed" type="application/octet-stream" data-salt="${b64(salt)}" data-iv="${b64(iv)}" data-rounds="${ITERATIONS}">${b64(sealed)}</script>
<script>
(() => {
  const el = document.getElementById('sealed')
  const bytes = (s) => Uint8Array.from(atob(s), (c) => c.charCodeAt(0))
  const salt = bytes(el.dataset.salt)
  const STORE = 'guide-key-' + el.dataset.salt
  async function derive(password) {
    const base = await crypto.subtle.importKey('raw', new TextEncoder().encode(password), 'PBKDF2', false, ['deriveKey'])
    return crypto.subtle.deriveKey({ name: 'PBKDF2', salt, iterations: Number(el.dataset.rounds), hash: 'SHA-256' }, base,
      { name: 'AES-GCM', length: 256 }, true, ['decrypt'])
  }
  async function open(key) {
    const packed = await crypto.subtle.decrypt({ name: 'AES-GCM', iv: bytes(el.dataset.iv) }, key, bytes(el.textContent.trim()))
    const plain = new Blob([packed]).stream().pipeThrough(new DecompressionStream('gzip'))
    return new Response(plain).text()
  }
  function show(html) { document.open(); document.write(html); document.close() }
  const kept = sessionStorage.getItem(STORE)
  if (kept) {
    crypto.subtle.importKey('raw', bytes(kept), 'AES-GCM', true, ['decrypt']).then(open).then(show)
      .catch(() => sessionStorage.removeItem(STORE))
  }
  document.getElementById('lock').addEventListener('submit', async (e) => {
    e.preventDefault()
    const err = document.getElementById('err')
    err.hidden = true
    try {
      const key = await derive(document.getElementById('pw').value)
      const html = await open(key)
      if (document.getElementById('keep').checked) {
        const raw = new Uint8Array(await crypto.subtle.exportKey('raw', key))
        sessionStorage.setItem(STORE, btoa(String.fromCharCode(...raw)))
      }
      show(html)
    } catch {
      err.hidden = false
    }
  })
})()
</script></body></html>`
}

function indexHtml(date, built) {
  return `<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="robots" content="noindex, nofollow">
<meta name="viewport" content="width=device-width, initial-scale=1"><title>Catalyst Production Line: the user guides</title>
<style>${CSS}</style></head><body><main>
<section class="cover" style="min-height:auto"><div class="product">Catalyst Production Line</div><h1>The user guides</h1>
<div class="date">${esc(date)}</div></section>
<ul>${READERS.map((r) => `<li><a href="${r.key}/index.html">${esc(r.title)}</a> (${built[r.key].screens} screens)</li>`).join('')}</ul>
<p>One guide for each kind of reader. Each follows one invented example through a wave, stage by stage, and shows only that reader's screens.</p>
</main></body></html>`
}

// ---- The run -----------------------------------------------------------------------------------------------------------

const all = stages()
const lists = readingLists()
for (const r of READERS)
  if (!lists[r.key]) red.push(`the README has no reading list "${r.heading}"`)
const date = new Date().toLocaleDateString('en-GB', {
  day: 'numeric',
  month: 'long',
  year: 'numeric',
})
const built = {}
for (const r of READERS) built[r.key] = guide(r, all, lists, date)

const browser = await chromium.launch()
try {
  // Every picture loads, in the page the PDF is made from; then the PDF, with no lock.
  const pdfDir = join(OUT, 'pdf')
  rmSync(pdfDir, { recursive: true, force: true })
  mkdirSync(pdfDir, { recursive: true })
  for (const r of READERS) {
    const page = await browser.newPage()
    await page.setContent(built[r.key].html, { waitUntil: 'load', timeout: 120_000 })
    const broken = await page.evaluate(BROKEN_PICTURES)
    for (const why of broken) red.push(`${r.key}: a picture does not load: ${why}`)
    await page.pdf({
      path: join(pdfDir, `${r.key}.pdf`),
      format: 'A4',
      printBackground: true,
      preferCSSPageSize: true,
    })
    // A picture with its heading and the first two lines of its list fits on one printed page (A4 less its margins: 263mm), so the
    // two are never torn apart: measured as printed, at the page's width,
    // after the PDF is made (the page's size and media are changed for the measure).
    await page.emulateMedia({ media: 'print' })
    await page.setViewportSize({ width: Math.round((182 / 25.4) * 96), height: 1000 })
    const tall = await page.evaluate(
      (limit) => {
        const out = []
        for (const k of document.querySelectorAll('.keep, #steps')) {
          const h = k.getBoundingClientRect().height
          if (h > limit)
            out.push(`${k.closest('[id]')?.id ?? '?'} (${Math.round((h * 25.4) / 96)}mm)`)
        }
        return out
      },
      (263 / 25.4) * 96,
    )
    for (const t of tall)
      red.push(
        t.startsWith('steps ')
          ? `${r.key}: "The Production Line in ten steps" is longer than one page: ${t}`
          : `${r.key}: a picture and the start of its list are taller than a page: ${t}`,
      )
    // Every list's highest number fits in the room the list leaves on its left (ruling 1b of batch D): a wider one runs past the
    // page's edge and is cut there ("10." printed as ".0."), which the PDF's text does not show. Measured as printed, in the
    // number's own face and size.
    const cramped = await page.evaluate(() => {
      const out = []
      const probe = document.createElement('span')
      probe.style.cssText = 'position: absolute; visibility: hidden; white-space: nowrap'
      document.body.append(probe)
      for (const ol of document.querySelectorAll('ol')) {
        const items = ol.querySelectorAll(':scope > li')
        if (!items.length) continue
        const last = items[items.length - 1]
        const mark = getComputedStyle(last, '::before')
        for (const p of ['fontFamily', 'fontSize', 'fontWeight', 'fontVariantNumeric'])
          probe.style[p] = mark[p]
        const n = ol.start + items.length - 1
        probe.textContent = `${n}.`
        const need = probe.getBoundingClientRect().width + parseFloat(mark.paddingRight)
        const room = last.getBoundingClientRect().left - ol.getBoundingClientRect().left
        if (need > room + 0.5)
          out.push(
            `${ol.closest('nav.toc') ? 'the contents' : (ol.closest('[id]')?.id ?? '?')}: "${n}." needs ${Math.ceil(need)}px, has ${Math.floor(room)}px`,
          )
      }
      probe.remove()
      return out
    })
    for (const c of cramped) red.push(`${r.key}: a list number is wider than its list's room: ${c}`)
    await page.close()
    console.log(
      `PDF   ${r.key}.pdf: ${built[r.key].screens} screens, ${built[r.key].pictures} pictures`,
    )
  }

  const password = process.env.GUIDE_PASSWORD ?? ''
  if (password === '') {
    for (const line of report) console.log(`LISTED ${line}`)
    for (const line of red) console.log(`RED   ${line}`)
    console.log(
      'SITE NOT BUILT: GUIDE_PASSWORD is not set. The PDFs were built; the site needs the password (build.sh says how).',
    )
    process.exit(red.length ? 1 : 3)
  }
  if (password.length < 12)
    die('GUIDE_PASSWORD is shorter than 12 characters; the site was not built.')

  const site = join(OUT, 'site')
  rmSync(site, { recursive: true, force: true })
  mkdirSync(site, { recursive: true })
  const salt = randomBytes(16)
  const key = await keyOf(password, salt)
  writeFileSync(join(site, 'robots.txt'), 'User-agent: *\nDisallow: /\n')
  writeFileSync(join(site, 'index.html'), await locked(indexHtml(date, built), key, salt))
  for (const r of READERS) {
    mkdirSync(join(site, r.key))
    writeFileSync(join(site, r.key, 'index.html'), await locked(built[r.key].html, key, salt))
  }

  // The lock, tested: nothing of a guide stands in the site's files; a wrong password opens nothing; the right one opens every page
  // and every picture in it loads.
  const files = ['index.html', 'robots.txt', ...READERS.map((r) => `${r.key}/index.html`)]
  for (const f of readdirSync(site, { recursive: true }).map(String))
    if (!files.includes(f) && !READERS.some((r) => r.key === f))
      red.push(`site: a file that is not a page: ${f}`)
  const samples = new Set()
  for (const r of READERS) {
    for (const m of built[r.key].html.matchAll(
      /<h3><span class="id">[^<]+<\/span> ([^<]{12,})<\/h3>/g,
    ))
      samples.add(m[1])
    for (const m of built[r.key].html.matchAll(/<li>([^<]{40,})/g)) samples.add(m[1].slice(0, 40))
  }
  samples.add('Mira Novak')
  samples.add('Oatvane')
  for (const f of files) {
    const text = readFileSync(join(site, f), 'utf8')
    if (/iVBORw0KGgo|data:image\//.test(text))
      red.push(`site ${f}: a picture can be read without the password`)
    const seen = [...samples].filter((w) => text.includes(w))
    if (seen.length)
      red.push(`site ${f}: ${seen.length} sentences of the guide can be read without the password`)
    if (!/<meta name="robots" content="noindex, nofollow">/.test(text) && f.endsWith('.html'))
      red.push(`site ${f}: no robots meta`)
  }
  report.push(
    `lock: ${samples.size} sentences and every picture searched for in the ${files.length} files of the site`,
  )
  const wrong = randomBytes(18).toString('base64')
  const server = createServer((req, res) => {
    const path = decodeURIComponent(new URL(req.url, 'http://x').pathname).replace(
      /\/$/,
      '/index.html',
    )
    const file = join(site, path)
    if (!file.startsWith(site) || !existsSync(file)) return res.writeHead(404).end()
    res.writeHead(200, {
      'content-type': file.endsWith('.txt') ? 'text/plain' : 'text/html; charset=utf-8',
    })
    res.end(readFileSync(file))
  })
  await new Promise((ok) => server.listen(0, '127.0.0.1', ok))
  const at = `http://127.0.0.1:${server.address().port}`
  try {
    for (const f of files.filter((f) => f.endsWith('.html'))) {
      const ctx = await browser.newContext()
      const page = await ctx.newPage()
      await page.goto(`${at}/${f}`)
      await page.fill('#pw', wrong)
      await page.click('button[type=submit]')
      await page.waitForSelector('#err:not([hidden])', { timeout: 60_000 })
      const leaked = await page.evaluate(() => document.querySelectorAll('main, img').length)
      if (leaked) red.push(`site ${f}: a wrong password showed the guide`)
      await page.fill('#pw', password)
      await page.check('#keep')
      await page.click('button[type=submit]')
      await page.waitForSelector('main', { timeout: 120_000 })
      const shown = await page.evaluate(async () => ({
        title: document.querySelector('h1')?.textContent ?? '',
        images: document.images.length,
        robots: document.querySelector('meta[name=robots]')?.getAttribute('content') ?? '',
      }))
      if (!shown.title) red.push(`site ${f}: the right password did not open the guide`)
      shown.broken = (await page.evaluate(BROKEN_PICTURES)).length
      if (shown.broken) red.push(`site ${f}: ${shown.broken} pictures do not load once opened`)
      if (shown.robots !== 'noindex, nofollow')
        red.push(`site ${f}: the opened page has no robots meta`)
      // "Remember on this device": a second page in the same tab opens with no password.
      if (f === 'index.html') {
        const first = READERS[0].key
        await page.goto(`${at}/${first}/index.html`)
        const opened = await page
          .waitForSelector('main', { timeout: 60_000 })
          .then(() => true)
          .catch(() => false)
        if (!opened)
          red.push(
            `site: "Remember on this device" did not open ${first}/index.html in the same tab`,
          )
      }
      console.log(
        `SITE  ${f}: opened with the password (${shown.images} pictures, all loaded: ${shown.broken === 0}); a wrong password opened nothing`,
      )
      await ctx.close()
    }
    // "Remember" is for this tab's session only: a new tab (a new browser session) asks again.
    const fresh = await browser.newContext()
    const p2 = await fresh.newPage()
    await p2.goto(`${at}/${READERS[0].key}/index.html`)
    await p2.waitForSelector('#pw')
    if (await p2.evaluate(() => !!document.querySelector('main')))
      red.push('site: a new session opened a guide with no password')
    await fresh.close()
  } finally {
    server.close()
  }
} finally {
  await browser.close()
}

for (const line of report) console.log(`LISTED ${line}`)
if (red.length) {
  for (const line of red) console.log(`RED   ${line}`)
  process.exit(1)
}
console.log('Guides built.')
