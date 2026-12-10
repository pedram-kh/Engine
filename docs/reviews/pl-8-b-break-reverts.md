# PL-8 Session B — break-reverts

Each gate was broken in the product (or test-support) code, the named test was run and seen red, the file was restored and compared
byte for byte with its copy (`cmp`), and `git status` was read. Source: the session's log (`br-log.txt` in the session scratchpad,
not in the repository). Backend runs on SQLite in memory unless said; frontend with Vitest.

Where the log line names only the test, the break is described from that test's subject; the exact edit was not kept in the log.

| #      | Gate (what was broken)                                               | Test seen red                                                                  | Result                                 |
| ------ | -------------------------------------------------------------------- | ------------------------------------------------------------------------------ | -------------------------------------- |
| R514-1 | R.5.14: the client's live items keep a retired ad                    | `ClientAdRetiredAdTest` (3 of 4)                                               | red, restored                          |
| R514-2 | R.5.14: the current sending keeps a retired ad                       | `ClientAdRetiredAdTest` ("retired before the brand decided": 422)              | red, restored                          |
| R514-3 | R.5.14: the item page resolves a retired ad                          | `ClientAdRetiredAdTest` (200 instead of 404)                                   | red, restored                          |
| R514-4 | R.5.14: "client approved" counted over every item                    | `ClientAdRetiredAdTest` ("changes asked before")                               | red, restored                          |
| R514-5 | R.5.14: Send to editor keeps a retired ad                            | `ClientAdRetiredAdTest` (409 instead of 200)                                   | red, restored                          |
| R514-6 | R.5.14: the board marker counts a retired ad                         | `ClientAdRetiredAdTest`                                                        | red, restored                          |
| R514-7 | R.5.14: the agency's item count keeps a retired ad                   | `ClientAdRetiredAdTest` (3 instead of 2)                                       | red, restored                          |
| R514-8 | R.5.14: the portal's batch list count keeps a retired ad             | `ClientAdRetiredAdTest` (3 instead of 2)                                       | red, restored                          |
| R514-9 | R.5.14: the agency's `retired` flag always false                     | `ClientAdRetiredAdTest` (2 of 4)                                               | red, restored                          |
| R513-1 | R.5.13: `hook_changed` always false                                  | `ClientAdHookChangeTest` (2)                                                   | red, restored                          |
| R513-2 | R.5.13: the script read from the live script, not the job's version  | `ClientAdHookChangeTest` (2)                                                   | red, restored                          |
| R516-1 | R.5.16 (agency): the locale is set without awaiting the loaders      | the agency R.5.16 test                                                         | red seen; the log line keeps no detail |
| R517-1 | R.5.17: `client_ad_review_enabled` taken off the browser-test switch | `SetFeatureFlagTest`                                                           | red, restored                          |
| B2-1   | Deliverables page: the flag gate always on                           | agency flag-off test, Deliverables page                                        | red, restored                          |
| B2-2   | Batch page: the flag gate always on                                  | agency flag-off test, batch page                                               | red, restored                          |
| B2-3   | R.5.14 on the agency batch page: retired items counted               | batch page states and counts; batch rules                                      | red, restored                          |
| B2-4   | R.5.13 mark always shown                                             | batch page states and marks                                                    | red, restored                          |
| B2-5   | Withdraw offered after a Submit                                      | batch page Withdraw (R.5.9); batch rules                                       | red, restored                          |
| B2-6   | Brand page tabs: the flag gate always on                             | `BrandDetailPage` Ad library tab, flag false and undefined                     | red, restored                          |
| B2-7   | Editor's round: the client block always drawn                        | `EditorRevisionPage` client comments                                           | red, restored                          |
| B2-8   | The bell sends to the old wave page (no `batch` key)                 | registry ⇄ contract parity (2)                                                 | red, restored                          |
| B2-9   | R.5.15 (2): the market dropped from the client's view                | `ClientAdPortalMarketTest`                                                     | red, restored                          |
| P-1    | Portal, flag off: the Ads tab drawn                                  | portal flag-off test (home, team, files)                                       | red, restored                          |
| P-2    | Portal, flag off: Home asks for batches                              | portal flag-off test (home: a request)                                         | red, restored                          |
| P-3    | Portal, flag off: the ad pages open                                  | portal guard test ("not available")                                            | red, restored                          |
| P-4    | Folder: Download offered on every card                               | `pl8.ads.spec` i. folder                                                       | red, restored                          |
| P-5    | Submit retry with a new request id                                   | `pl8.ads.spec` h./k. refused Submit                                            | red, restored                          |
| P-6    | R.5.16 (portal), first attempt                                       | none: **GREEN**, the break did not reach the code path                         | not a valid break                      |
| P-6b   | R.5.16 (portal): the locale changes before the loaders finish        | portal R.5.16 test                                                             | red, restored                          |
| P-7    | Home: a submitted batch still an item                                | `pl8.ads.spec` l. Home                                                         | red, restored                          |
| P-8    | Script tab: hook words read from the wrong shape                     | `pl8.ads.spec` hook words                                                      | red, restored                          |
| P-9    | Home's to-do count back to the whole batch (R.5.21)                  | `pl8.ads.spec` "after Send again Home asks for the current sending only"       | red, restored                          |
| M-1    | Agency count plurals: the English line back to raw numbers           | `clientReview.spec` plurals                                                    | red, restored                          |
| M-2    | Agency total over every item (superseded by R.5.21, see M-2b)        | `clientReview.spec`                                                            | red, restored                          |
| M-2b   | R.5.21: the agency counts back to the current sending only           | `clientReview.spec` "R.5.21: the counts are of the whole batch"                | red, restored                          |
| A-1    | R.5.21: the portal's `items` back to the current sending             | `ClientAdCountsTest` (the first try did not apply its edit and is not counted) | red, restored                          |
| M-3    | The new route renamed (the pinned route list)                        | `agency-routes-agency-user-guard.spec`                                         | red, restored                          |
| M-4    | Slovak count line back to `{total}` (placeholder parity)             | `i18n-locale-parity.spec`                                                      | red, restored                          |
| M-5    | A colour literal back in `BrandAdLibrary`                            | `no-hard-coded-colors.spec`                                                    | red, restored                          |
| A-2    | `batch` taken off the backend's route keys                           | `NotificationRouteKeysFixtureTest`                                             | red, restored                          |
| A-3    | The type assertion taken out of `ClientAdHookChangeTest`             | Larastan on that file (2 errors)                                               | red, restored                          |

## Not break-reverted

- The media fix (`media.ts`, `b29462a5`): its unit tests in `packages/client-view/tests/unit/media.spec.ts` were written with it;
  their red before the fix is not logged. The Playwright portal and agency specs play the video (readyState 2 or more).
- The ReviewPlayer `ghost: null` default (a lint warning only).
- The EditorWall comparison (`65c1d36e`, tightened in `c64b2742`): proven by a probe instead (same time and signature parts only →
  equal; a different host, path, object key, credential, signed headers or byte after the link → caught). Not by breaking the API.
- The Playwright specs themselves were not break-reverted; the unit and feature gates above cover the same code.
