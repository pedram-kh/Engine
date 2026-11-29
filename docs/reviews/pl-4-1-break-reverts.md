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
