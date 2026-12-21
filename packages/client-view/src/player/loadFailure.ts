/**
 * Staging walk B5: why a video did not play. "This browser can't play this clip" is said only for a file that arrives and cannot be shown;
 * a file that never arrives (blocked by the page's security header, a dead address, no network) is a failed load.
 *
 * The media error says it by itself for a decode error (3) and a broken download (2). Code 4 covers both cases, so the same address is asked
 * for once with a small request that is dropped as soon as the store answers. The address is signed: it is passed to `fetch` and nowhere else
 * (no log, no thrown error, no text on the page).
 */
import { settle, watchBlocked, type BlockWatch } from '../blocked'

export type LoadFailure = 'format' | 'load'

const PROBE_MS = 8000

type Answer = 'here' | 'refused' | 'unknown' | 'unreachable'

async function ask(url: string, mode: 'cors' | 'no-cors'): Promise<Answer> {
  const stop = new AbortController()
  const timer = setTimeout(() => stop.abort(), PROBE_MS)
  try {
    const got = await fetch(url, {
      mode,
      credentials: 'omit',
      cache: 'no-store',
      referrerPolicy: 'no-referrer',
      signal: stop.signal,
      ...(mode === 'cors' ? { headers: { Range: 'bytes=0-0' } } : {}),
    })
    if (got.type === 'opaque') return 'unknown'
    return got.ok ? 'here' : 'refused'
  } catch {
    return 'unreachable'
  } finally {
    clearTimeout(timer)
    // Only the store's answer is wanted, never the file.
    stop.abort()
  }
}

/** `media`: a watch on `media-src` begun before the video was given its address. */
export async function whyNotPlayed(
  url: string,
  code: number | null,
  media: BlockWatch,
): Promise<LoadFailure> {
  if (code === 3) return 'format'
  if (code === 2) return 'load'
  await settle()
  if (media.seen()) return 'load'

  const connect = watchBlocked('connect-src')
  try {
    let answer = await ask(url, 'cors')
    // A store that does not name this site in its own rules refuses the first form even for a file that is there.
    if (answer === 'unreachable') answer = await ask(url, 'no-cors')
    if (answer === 'here' || answer === 'unknown') return 'format'
    if (answer === 'refused') return 'load'
    await settle()
    // The test request itself was blocked, the video was not: nothing was learnt, so the older sentence stands.
    return connect.seen() && !media.seen() ? 'format' : 'load'
  } finally {
    connect.stop()
  }
}
