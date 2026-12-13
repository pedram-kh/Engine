/**
 * PL-6.2 (H8): routes that are NEW since the recorded walk baselines and are not in them yet.
 *
 * The baselines are not re-recorded in this stage (they are recorded on the Linux runner with `walk-record.yml`, a separate step), so
 * `walk.mjs --compare` would report each of these as "not in baseline". A route may be listed here only with a reason and the spec that
 * proves it is CLOSED with its feature flag off. `tests/unit/architecture/walk-new-routes.spec.ts` checks that every entry names a real
 * route, has a reason, points at a spec that still holds the flag-off proof, and is removed once a baseline contains it.
 *
 * Extended 2026-12-08 (Pedram's ruling): a page may be listed with EITHER proof.
 *   - closedWithFlagOff + flagOffTest: the spec that proves the page is closed with its feature flag off (as before).
 *   - noReach + noReachTest, only for a page that has no flag: the spec that proves no person the recorded walks open pages as can
 *     reach it. Every such person (each one the agency and creator walks sign in as, and a signed-out visitor) who opens the page's
 *     address is sent away to their own home or to sign-in, never shown the page.
 * An entry has exactly one of the two. A single-page record option for walk-record.yml was considered and not built (tech-debt).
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
    [
      'editor.jobs',
      'editor.pool',
      'editor.job',
      'editor.job.upload',
      'editor.deliverables',
      // PL-7.3: the editor's revision rounds (list and one job's round).
      'editor.revisions',
      'editor.job.revisions',
    ].map((name) => [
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
  // PL-7.2: the wave's deliverables for the agency. Behind `editing_enabled`; with the flag off the page leaves for the wave before
  // any editing request and draws nothing. Not in the fixed AGENCY_ROUTES list the agency walk opens, so it has no picture yet.
  'waves.deliverables': {
    reason:
      "PL-7.2: the wave's deliverables page for the agency, new since the baselines. With the flag off it leaves for the wave, draws nothing and makes no editing request.",
    closedWithFlagOff: 'src/modules/editing/pages/WaveDeliverablesPage.spec.ts',
    flagOffTest: 'flag off: leaves for the wave before any editing request and draws nothing',
  },
  // PL-8X: the wave's Progress view. It follows `editing_enabled`; with the flag off the page leaves for the wave before any request
  // and draws nothing.
  'waves.progress': {
    reason:
      "PL-8X: the wave's Progress view for the agency, new since the baselines. With the flag off it leaves for the wave, draws nothing and makes no request.",
    closedWithFlagOff: 'src/modules/editing/pages/WaveProgressPage.spec.ts',
    flagOffTest: 'flag off: leaves for the wave before any request and draws nothing',
  },
  // PL-7.3: the agency's review of one job. Behind `editing_enabled`; with the flag off the page leaves for the wave before any
  // editing request and draws nothing.
  'waves.editing.review': {
    reason:
      "PL-7.3: the agency's review page of one editing job, new since the baselines. With the flag off it leaves for the wave, draws nothing and makes no editing request.",
    closedWithFlagOff: 'src/modules/editing/pages/AgencyReviewPage.spec.ts',
    flagOffTest: 'flag off: leaves for the wave before any editing request and draws nothing',
  },
  // PL-7.1 walk fix A1 (Pedram's ruling 2026-12-08): the plain page for a signed-in person with no workspace. It has no flag; no
  // recorded walk person reaches it, so it has no picture until the pictures are re-recorded for another reason (tech-debt).
  'workspace.none': {
    reason:
      'PL-7.1: the no-workspace page, new since the baselines and with no flag (ruling of 2026-12-08). The agency admin, the creator and the signed-out visitor the walks use are each sent away from it.',
    noReach: 'tests/unit/architecture/walk-no-reach.spec.ts',
    noReachTest: 'is sent to their home or to sign-in, never shown the page',
  },
}

/** A walk target id is `<route name>.<theme>.<viewport>`. */
export function isAllowedNew(id) {
  return Object.keys(NEW_ROUTES).some((name) => id === name || id.startsWith(`${name}.`))
}
