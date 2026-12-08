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
  // PL-7.1 (Pedram's ruling 2026-12-08, option b): the editor's pages. Behind `editing_enabled`; the job pages are closed with the
  // flag off. The personal pages stay open for an editor who already exists (by design, EditorLayout `PERSONAL`); with the flag off
  // nobody can be made an editor, which is their proof.
  ...Object.fromEntries(
    ['editor.jobs', 'editor.pool', 'editor.job'].map((name) => [
      name,
      {
        reason:
          'PL-7.1: an editor job page, new since the baselines (ruling of 2026-12-08, option b). With the flag off the editor shell shows one sentence instead of the page and makes no editing request.',
        closedWithFlagOff: 'tests/unit/modules/agency/EditorLayout.spec.ts',
        flagOffTest: 'flag off: one sentence instead of the page, no job menu, no editing request',
      },
    ]),
  ),
  ...Object.fromEntries(
    [
      'editor.settings',
      'editor.notifications',
      'editor.notifications.preferences',
      'editor.not-available',
    ].map((name) => [
      name,
      {
        reason:
          'PL-7.1: an editor personal page, new since the baselines (ruling of 2026-12-08, option b). Only an editor reaches it (requireEditor); it stays open for an existing editor with the flag off, and with the flag off nobody can be made an editor.',
        closedWithFlagOff: '../api/tests/Feature/Modules/Agencies/EditorInvitationTest.php',
        flagOffTest: 'refuses the editor role while editing_enabled is off, and writes nothing',
      },
    ]),
  ),
}

/** A walk target id is `<route name>.<theme>.<viewport>`. */
export function isAllowedNew(id) {
  return Object.keys(NEW_ROUTES).some((name) => id === name || id.startsWith(`${name}.`))
}
