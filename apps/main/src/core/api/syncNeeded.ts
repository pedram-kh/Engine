/**
 * PL-3.3 (ruling 7): reads write nothing. The tracker and the strategy summary say `sync.needed` when the wave's step rows
 * must be provisioned or brought in line; the page then calls `POST .../tracker/sync` itself.
 */
export function syncNeeded(envelope: unknown): boolean {
  const attrs = (envelope as { data?: { attributes?: { sync?: { needed?: boolean } } } } | null)
    ?.data?.attributes
  return attrs?.sync?.needed === true
}
