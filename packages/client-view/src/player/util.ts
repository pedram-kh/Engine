/**
 * PL-8 Session A — two small browser helpers the player parts used from the agency app (its editing module's `jobView.ts`),
 * copied here unchanged so the package names nothing of an app. The agency app keeps its own copies for its other pages.
 */

/** A request id for a write that may be retried (12 random bytes as hex). */
export function newRequestId(): string {
  const bytes = new Uint8Array(12)
  crypto.getRandomValues(bytes)
  return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('')
}

/** Follow a link made on the spot, once, and let it go (the footage pattern). */
export function followLink(url: string): void {
  const a = document.createElement('a')
  a.href = url
  a.rel = 'noopener'
  a.download = ''
  document.body.appendChild(a)
  a.click()
  a.remove()
}
