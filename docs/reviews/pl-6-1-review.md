# PL-6.1 Stage 1 (backend): review log

One line per finished S-step. Nothing here is pushed. `pl` on the remote is still 15e742e3.

- **S1 done (local).** `HandoffEnabled` (`handoff_enabled`, off, needs the other four, reads itself first), `WaveWording::applies(Campaign)` (campaign type first, then the flag), registered in `StrategyServiceProvider`, the admin flag list and `docs/feature-flags.md`. `HandoffFlagTest`: 5 tests, 17 assertions, sqlite `:memory:`. A normal campaign makes no Pennant read and no query (pinned). Break-revert recorded.
- **S2 done (local).** (First written without Postgres; now rehearsed on `pl61_test`, see the rehearsal file.)
- ~~S2 written, not rehearsed.~~ Migration `2026_12_02_100005_create_assignment_not_selected_notices_table` (one new table, `SET LOCAL lock_timeout = '5s'`, a 500-character CHECK on Postgres). It runs on sqlite under `RefreshDatabase`. **The Postgres rehearsal and the lock report were NOT run: no Postgres on this machine** (see `pl-6-1-migration-rehearsal.md`).
- **Known red, on purpose, not pushed:** `tests/Feature/Modules/Erasure` (1 failure of 342): the new table is not yet in the Erasure registry. It is registered together with the audit actions in S11; the order of the prompt puts it later.
- **S3 done (local).** Invited creators on a wave campaign with the flag on: mail outcomes `candidate` and `re_offer_candidate` (+ `cta_candidate`), in-app data bag `wave: true` only then, one allow-listed push copy variant (`assignment_invited_candidate`, never in the payload), chat key `assignment.contracted_as_candidate`; 8 strings in 24 locales (real translations, machine-written; native reading is PL-10). `Pl61InviteWordingTest` (31 tests incl. 23 locales). Normal campaign and wave-flag-off: same mail outcome, same bag, same push title (pinned). Three break-reverts. Two existing tests deliberately changed: the push copy-file parity test (adds `VARIANT_COPY_KEYS`) and one German string that tripped LangParityTest (`Kandidat:in` read as a placeholder; now `Kandidat/in`). **Web strings (in-app invitation text, accept toast, chat line in `app.messaging.system`) are Stage 2.** The chat-line fork is covered when accept is built (S4/S10).
- **Next step: S4** (silent application acceptance).

## Stopped at the S3/S4 boundary (2026-12-02)

S4 is not started in code. Reading `CampaignApplicationController::accept` shows why it needs a decision first:

- Accepting an application does not only flip the application. It creates (or re-offers) an assignment in `invited` with an offer, through `CampaignInvitationService::invite` / `reofferAfterDecline`. That assignment is what a creator sees in "Campaign invitations" (list, detail, dashboard card, chat thread, the `assignment.invited` in-app row, mail and push, and the accepted-application notifier). So "tell the creator nothing" cannot be done by skipping the notifier alone: the assignment itself must be hidden from every creator-facing read until PL-6.2 sends the brief.
- Hiding it needs a rule that says "this assignment is a silent applicant's". Two ways: (a) **derived**: a wave campaign with the flag on, an accepted application on the same (campaign, creator) pair and no brief sent; no schema change, but every creator read, the unread counts, the thread list and the jobs-board application resource must apply it, and PL-6.2 must add "brief sent" to the rule; (b) **a column** on `campaign_assignments` (for example `creator_visible_at`), which is simple and fast to filter but is a change to an existing production table (the plan said none, and PL-6.1 promised "no existing table changes").
- The application a creator sees must also keep reading "Applied": the creator-facing application payload must serve `pending` and a null `responded_at` for an application that was accepted on a wave campaign.

Next step: S4, after that decision.
