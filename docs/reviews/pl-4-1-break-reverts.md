# PL-4.1 break-reverts

Each row: the gate was broken on purpose, the test run by file, then restored. Vitest rows have no database.

## S0a (row 75), `partialFlagStates.spec.ts`

| Break                                          | Result                 |
| ---------------------------------------------- | ---------------------- |
| `wave-campaign` class applied in every state   | 5 of 7 red             |
| the locked line always takes the PL-3 class    | 4 of 7 red             |
| a template comment put back in the tracker row | the guard red (1 of 7) |
| restored                                       | 7 of 7 green           |

## S0b (row 76), `WaveSelectionsNoWaveTest.php` (sqlite)

| Break                                                  | Result               |
| ------------------------------------------------------ | -------------------- |
| `wave_script_decisions.free_text` ignores `creator_id` | red (count is not 0) |
| `wave_strategy_notes.script_body` ignores `creator_id` | red                  |
| restored                                               | green                |

Not done: the plan's second break ("the writer touches every row"); the first two cover the selections, which decide what the writer touches.

## S1 (mail guard), `PortalMailGuardTest.php` (sqlite)

| Break                                                          | Result  |
| -------------------------------------------------------------- | ------- |
| the listener never cancels                                     | 2 red   |
| the listener accepts any mailer header                         | 3 red   |
| `mailerName()` returns the default mailer in every environment | 2 red   |
| restored                                                       | 8 green |

## S2 (session spike), `PortalSessionSpikeTest.php` (sqlite)

| Break in `UsePortalSession`             | Result  |
| --------------------------------------- | ------- |
| applies to every path                   | 5 red   |
| never puts the config back              | 3 red   |
| keeps the main cookie domain            | 1 red   |
| keeps the 120-minute lifetime           | 1 red   |
| keeps the shared `sessions` table       | 5 red   |
| keeps the main cookie name              | 4 red   |
| no stateful entry for the portal origin | 5 red   |
| restored                                | 9 green |

## S4 (client people), `ClientAccessApiTest.php` and `PortalFlagTest.php` (sqlite)

| Break                                                 | Result   |
| ----------------------------------------------------- | -------- |
| add: the "already listed" check removed               | 1 red    |
| delete allowed to managers                            | 1 red    |
| manage allowed to every role                          | 2 red    |
| person looked up without the brand                    | 1 red    |
| list without the brand filter                         | 1 red    |
| `PortalEnabled` ignores the prerequisites             | 2 red    |
| remove access leaves sessions                         | 1 red    |
| remove access leaves codes live                       | 1 red    |
| audit scrub clears every client row, not the person's | 1 red    |
| delete without "remove access first"                  | 1 red    |
| email accepts several `@`                             | 2 red    |
| restored (ClientAccessApiTest)                        | 26 green |
| `features.portal` ignores the agency-side check       | 1 red    |
| `features.portal` ignores the prerequisites           | 1 red    |
| flag default true                                     | 3 red    |
| restored (PortalFlagTest)                             | 3 green  |

Not testable here: the brand-row lock (sqlite has no row locks); the throw-away Postgres run passed the same tests but does not prove the lock either.

## S5 (address), `BrandPortalAddressTest.php` (sqlite)

| Break                                 | Result  |
| ------------------------------------- | ------- |
| key always the same character         | 2 red   |
| `ensure()` makes a new key every time | 1 red   |
| restored                              | 4 green |

## S6 (sign-in), `PortalSignInTest.php` (sqlite)

| Break                                                       | Result                          |
| ----------------------------------------------------------- | ------------------------------- |
| any code accepted                                           | 7 red                           |
| code stored in plain                                        | 11 red                          |
| code never consumed                                         | 1 red                           |
| a new code does not void the old one                        | 1 red                           |
| attempt cap not read on a live code                         | green, then a test added: 2 red |
| code never dies after 5 wrong                               | 1 red                           |
| expiry ignored                                              | 1 red                           |
| locked person still gets codes                              | 1 red                           |
| locked person can sign in                                   | 1 red                           |
| removed people can sign in                                  | 2 red                           |
| flag ignored at sign-in                                     | 2 red                           |
| person looked up on any brand                               | 1 red                           |
| person never locked                                         | 1 red                           |
| no per-address request limit                                | 1 red                           |
| no per-IP request limit                                     | 1 red                           |
| no per-address check limit                                  | green, then a test added: 1 red |
| no minimum answer time                                      | 1 red                           |
| an unlisted address answers 429 instead of 202              | 6 red                           |
| device row not checked on a request                         | 2 red                           |
| brand and agency not checked on a request                   | 1 red                           |
| person row not checked on a request                         | green, then a test added: 2 red |
| flag not checked on a request                               | 1 red                           |
| code event serialisable                                     | 1 red                           |
| code shown in dumps                                         | 1 red                           |
| session not migrated at sign-in (login replaced by a `put`) | 3 red                           |
| restored                                                    | 25 green                        |

Four breaks were green on the first pass; each is a defence in depth that another line already covered, so a test now pins it alone. Removing only my own `regenerate()` stays green because `SessionGuard::login()` already migrates (and deletes) the old session; the test pins the behaviour, not the call.

## S7 (the wall), `PortalWallTest.php` (sqlite)

| Break                                                             | Result                                                                                                                                  |
| ----------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------- |
| a new open route outside the portal                               | 2 red                                                                                                                                   |
| the portal gate named on a non-portal route                       | 3 red                                                                                                                                   |
| a new portal route without the person gate                        | 1 red                                                                                                                                   |
| the person gate accepts any agency login                          | 3 red                                                                                                                                   |
| the portal door reads the main cookie and table (no session swap) | 3 red                                                                                                                                   |
| the portal guard uses the agency `users` provider                 | 3 red                                                                                                                                   |
| `sanctum.guard` widened with the portal guard                     | 1 red                                                                                                                                   |
| an agency route also accepts `web_portal` (`auth:web,web_portal`) | green: `tenancy.agency` refuses a person with 401 (second layer); the control test shows the session itself would get through the first |
| restored                                                          | 8 green                                                                                                                                 |

## S8 — emails (`PortalMailTest`)

| Break                                                                                                                                                             | Result                  |
| ----------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------- |
| Code mail subject built from the code                                                                                                                             | 2 failed                |
| Invitation link gets `?token=abc`                                                                                                                                 | 1 failed                |
| Invitation sent to a removed person (first run stayed green: the test had no portal address row, so the listener stopped early; test fixed to create the address) | after the fix: 1 failed |
| Flag check dropped in the invitation listener                                                                                                                     | 1 failed                |
| Locale not validated against the 24                                                                                                                               | 1 failed                |

## S9 — Sentry (`SentryScrubberTest`, `PortalSentryTest`)

| Break                                                      | Result                                                                                                                                                                              |
| ---------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Portal class prefix removed from the exception-class check | 1 failed (`ClientAccessViolation` message with a name and code leaks)                                                                                                               |
| Portal address replacement made a no-op (`$0`)             | 1 failed                                                                                                                                                                            |
| `web_portal` added to `SentryUserContext::GUARDS`          | NOT run: it would stay green, because `authenticatedUser()` also requires a `User` model and a `ClientPerson` is not one; the test pins the outcome (no user, no tag), not the list |

## S10 — walk seeder (`Pl41WalkSeederTest`)

| Break                                           | Result                                                                                                                                                                          |
| ----------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `catalyst` database guard changed               | 1 failed                                                                                                                                                                        |
| Real-looking domain instead of the reserved one | 1 failed                                                                                                                                                                        |
| Seeder switches `portal_enabled` on             | 1 failed                                                                                                                                                                        |
| Clean-up skips `client_people`                  | 1 failed                                                                                                                                                                        |
| Environment guard of `Pl41WalkSeeder` removed   | stays green: `Pl32WalkSeeder`, which it runs first, has the same guard and the same wording; the guard is doubled, not untested (the clean-up guard is pinned by the same test) |

## S11 — threat gates (`PortalThreatGatesTest`)

| Break                                                              | Result                                                                                                                                    |
| ------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------- |
| Unicode NFKC step removed from the address normaliser              | 1 failed                                                                                                                                  |
| `+tag` stripped from the local part                                | 1 failed                                                                                                                                  |
| Code mail sent to the normalised address instead of the stored one | 1 failed (the first version of the test used a lower-case stored address and stayed green; fixed to a mixed-case stored address)          |
| Sanctum's CSRF check replaced by a pass-through                    | 1 failed                                                                                                                                  |
| Canary test (name/code in jobs, failed_jobs, audit)                | NOT break-reverted: no single honest break exists without adding a leak by hand; it pins the S4/S6 behaviour already break-reverted there |

Where each row of the plan's threat table is pinned (the earlier steps hold their own break-reverts): guessing codes, flooding, same answer for everyone, timing floor, limits = S6; invitation spam, roles, tenancy, cross-agency = S4; session theft, removal, devices, 30 days = S6; same email on two brands, email of a staff user = S6 and S11; the wall = S7; hostile text, no name in mail = S4, S8 and S11. Rows about invitation tokens and link previews do not exist any more (ruling 2: no token). "Rate limits seeing the wrong IP": not tested, still on the must-confirm list.

## Stage 2, Part 0

| Gate                                                                                          | Break                                                                     | Result                                                      |
| --------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------- | ----------------------------------------------------------- |
| 0.1 `PortalGuessRaceTest` (Postgres `pl41_test`, 10 processes)                                | `PortalCodes.php` put back to the Stage 1 read-then-write                 | red (attempts not 5); restored: green                       |
| 0.5 second S0b (`WaveSelectionsNoWaveTest`, sqlite): the writer touches every row             | `Steps.php` unfiltered selection updates the whole table                  | 1 failed; restored: 2 green                                 |
| 0.5 S11 canary (`PortalThreatGatesTest`, sqlite): name in the audit payload of "person added" | `ClientPeopleService` adds `'name' => $person->name` to the audit `after` | 1 failed (CANARY found in `audit_logs`); restored: 4 green  |
| 0.5 S0c spec (Playwright)                                                                     | cannot be break-reverted before it has run once                           | NOT run yet: runs with the Part 4 serial pass on `pl41_e2e` |

## Stage 2, Parts 3 and 4 (Playwright)

| Gate                                                                         | Break                                                                                                                | Result                                                                                              |
| ---------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------- |
| Portal E2E "removing access ends the session on the next click" (`pl41_e2e`) | `EnsurePortalAccess` no longer checks `revoked_at` or the removed status, and `removeAccess` no longer ends sessions | red (the sign-in page with "signed out" never appears); restored: green                             |
| Same test, only the middleware broken                                        | the two middleware checks removed, the service still ends the person's devices                                       | still green: three layers, each pinned by Pest (that is why all three were broken above)            |
| Portal E2E language select height (`pl41_e2e`)                               | `flex: none` removed from `LanguageSwitch.vue`                                                                       | red (456 px high, limit 80); restored: green                                                        |
| Portal E2E sign-in (found by the real browser)                               | `Referrer-Policy: no-referrer` (the first version)                                                                   | red (the code request answered 419); now `same-origin`, and the isolation pin test names the reason |
| `pl32-scripts.spec.ts:221` (S0c, `pl41_e2e`)                                 | `keepMine()` no longer adopts the other revision                                                                     | red; restored: 3 of 3 green                                                                         |

## Design fixes and close-out

| Gate                                                           | Break                                                        | Result                                                       |
| -------------------------------------------------------------- | ------------------------------------------------------------ | ------------------------------------------------------------ |
| `pl41-client-access` pill alignment (1600 and 390, `pl41_e2e`) | `justify-self: center` on the status pill                    | red (left edges 1 against 2); reverted: green                |
| `look.spec.ts` and portal E2E "platform look"                  | letter-spacing set on the portal buttons                     | 2 unit tests and the E2E red; reverted: green                |
| `pages.spec.ts` "Client portal" label                          | label removed from `PortalFrame.vue`                         | 3 unit tests red; reverted: green                            |
| `BrandDetailPage.portal.spec.ts` four-flag matrix              | the page reads `features.portal` alone (the state before C2) | 3 of 16 states red (found by writing the test); fixed: green |
| Walk harness (`--only dashboard`)                              | `--brand-font-primary` changed in `tokens.css`               | walk reports the difference; reverted: identical             |
