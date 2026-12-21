/**
 * Staging walk B5: tells a request the page's own security header blocked apart from one that failed for another reason. The browser fires
 * `securitypolicyviolation` on the document for a blocked request; a blocked video or upload otherwise looks like any network error.
 *
 * The event carries the blocked address, and here that address may be a signed one. Only the NAME of the rule is read
 * (`effectiveDirective`); the address is never read, kept, shown or logged.
 */
export interface BlockWatch {
  /** True once this rule has blocked something since the watch began. */
  seen(): boolean
  stop(): void
}

export function watchBlocked(rule: 'media-src' | 'connect-src'): BlockWatch {
  let seen = false
  const on = (e: Event): void => {
    if ((e as SecurityPolicyViolationEvent).effectiveDirective === rule) seen = true
  }
  document.addEventListener('securitypolicyviolation', on)
  return {
    seen: () => seen,
    stop: () => document.removeEventListener('securitypolicyviolation', on),
  }
}

/** The violation is told in a task of its own, which may come after the error it explains: give it time to arrive. */
export function settle(): Promise<void> {
  return new Promise((resolve) => setTimeout(resolve, 50))
}
