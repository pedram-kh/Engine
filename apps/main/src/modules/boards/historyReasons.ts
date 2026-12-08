/**
 * The plain-words reason an AUTOMATIC board move shows in the card's history, by the event key the server wrote
 * (`WaveCreatorBoardRules`). PL-5.1 mapped four of them; PL-6.1 and PL-6.2 added `not_selected`, `brief_sent` and
 * `declined`, which showed as the raw key until now. `historyReasons.spec.ts` reads the PHP file and fails when a
 * key the server writes has no entry here.
 */
export const WAVE_MOVE_REASON_KEYS: Readonly<Record<string, string>> = {
  'wave_creator.selected': 'app.campaigns.board.drawer.history.whySelected',
  'wave_creator.reverted': 'app.campaigns.board.drawer.history.whyReverted',
  'wave_creator.suggested_another': 'app.campaigns.board.drawer.history.whySuggestedAnother',
  'wave_creator.removed': 'app.campaigns.board.drawer.history.whyRemoved',
  'wave_creator.not_selected': 'app.campaigns.board.drawer.history.whyNotSelected',
  'wave_creator.brief_sent': 'app.campaigns.board.drawer.history.whyBriefSent',
  'wave_creator.declined': 'app.campaigns.board.drawer.history.whyDeclined',
  'wave_creator.footage_submitted': 'app.campaigns.board.drawer.history.whyFootageSubmitted',
  'wave_creator.editing_started': 'app.campaigns.board.drawer.history.whyEditingStarted',
  // PL-7.1 walk fix A7: the job(s) went back to the pool and the card returned to the column it came from.
  'wave_creator.editing_returned': 'app.campaigns.board.drawer.history.whyEditingReturned',
}
