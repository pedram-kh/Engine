/**
 * PL-6.2 (H8): routes that are NEW since the recorded walk baselines and are not in them yet.
 *
 * The baselines are not re-recorded in this stage (they are recorded on the Linux runner with `walk-record.yml`, a separate step), so
 * `walk.mjs --compare` would report each of these as "not in baseline". A route may be listed here only with a reason and the spec that
 * proves it is CLOSED with its feature flag off. `tests/unit/architecture/walk-new-routes.spec.ts` checks that every entry names a real
 * route, has a reason, points at a spec that still holds the flag-off proof, and is removed once a baseline contains it.
 */
export const NEW_ROUTES = {
  'creator.assignment.brief': {
    reason:
      'PL-6.2: the creator brief page. New route; the Linux baselines are re-recorded separately with walk-record.yml (H8), not in this stage.',
    closedWithFlagOff: 'src/modules/creators/pages/CreatorBriefPage.spec.ts',
    flagOffTest: 'flag off: the brief page is closed',
  },
}

/** A walk target id is `<route name>.<theme>.<viewport>`. */
export function isAllowedNew(id) {
  return Object.keys(NEW_ROUTES).some((name) => id === name || id.startsWith(`${name}.`))
}
