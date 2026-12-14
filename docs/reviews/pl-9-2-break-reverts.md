# PL-9.2 Stage 1: break-reverts (the backend for AI drafts of concepts, scripts and translations)

**Date:** 2026-12-14. **Branch:** `pl`. Each gate was broken in the working folder against a committed state, the named test files were run, the file was restored with `git checkout -- <file>`, and `git status --short` was
empty after every single one. One script made and undid the breaks, not the file tools (a deviation, listed in `pl-9-2-review.md`). B1 to B61 ran on SQLite in memory, L1 on PostgreSQL 16.

**62 gates, 62 red.** Test names are cut where the test runner cuts them.

## Three stayed green in the first round

- **B18** (a number the English says twice must be there twice) had no test. **B26** (each point of a concept's list has a length, when a person edits it) had none either. Both were added in `1ba4b1df`; the product was right before.
- **B35** was first broken at "the same text twice". That is also caught by the next check (a text is missing then), so nothing could go red. The same line is now broken at "a text that was not asked for". Two checks hold
  "twice"; no test tells them apart.

## Errors counted as red

B41 and B60 break every test that asks for a script or a translation (34 and 58 red, with errors). They show that the rule is needed, not which test guards it; the tests written for them are "two languages of one script are asked
for at the same time" and "three creators are drafted for at the same time".

## Not broken one by one

The refusal sentences (a test per code), the database's own rules (`AiSchemaTest` tries a wrong row against each), and lock proof L10: with the wave lock gone it stays green, because the draft's own row is locked as well.

## The switches

| No. | Gate                                                 | File                                        | Broken to                             | Red | One test that went red |
| --- | ---------------------------------------------------- | ------------------------------------------- | ------------------------------------- | --- | ---------------------- |
| B1  | Scripts and translations need the scripts switch too | `Ai/Enums/AiKind.php`                       | The second switch is ignored          | 7   | PL-9.2, one test per…  |
| B2  | Every new route is closed with ai_enabled off        | `Ai/Http/Controllers/AiDraftController.php` | The check at the door removed         | 11  | flag off: every AI ro… |
| B3  | A waiting run whose switch went off sends nothing    | `Ai/Services/AiWriter.php`                  | The job does not look at the switch   | 2   | with the scripts swit… |
| B4  | A draft of a kind that is off is not there           | `Ai/Services/AiDecisions.php`               | The switch is not asked when deciding | 1   | with the scripts swit… |

## What is sent out

| No. | Gate                                                                   | File                            | Broken to                                   | Red | One test that went red |
| --- | ---------------------------------------------------------------------- | ------------------------------- | ------------------------------------------- | --- | ---------------------- |
| B5  | A script never sends the matrix or the concept's internal reason (Q11) | `Ai/Drafting/SentFields.php`    | The hypothesis is put on the list           | 2   | the lists of fields…   |
| B6  | Concepts never send the internal reason of a cell                      | `Ai/Drafting/ConceptDrafts.php` | The rationale is glued to the message       | 1   | a concept draft: USP…  |
| B7  | A field outside the list stops the run before sending                  | `Ai/Drafting/SentFields.php`    | The list is not checked                     | 1   | a field that is not…   |
| B8  | Nothing of the creator goes into a script draft                        | `Ai/Drafting/ScriptDrafts.php`  | The creator's name is added to what is sent | 1   | a script draft: the…   |

## Who speaks and what the product is (T1, T2)

| No. | Gate                                                           | File                                        | Broken to                                      | Red | One test that went red |
| --- | -------------------------------------------------------------- | ------------------------------------------- | ---------------------------------------------- | --- | ---------------------- |
| B9  | T1: the person who asks must say who speaks                    | `Ai/Http/Controllers/AiDraftController.php` | The choice is not needed                       | 3   | T1: who speaks…        |
| B10 | T1: "not said" tells the model not to guess                    | `Ai/Drafting/Instructions.php`              | "not said" becomes a man                       | 1   | T1: who speaks…        |
| B11 | T1: the draft says that the speaker was not given              | `Ai/Drafting/TranslationDrafts.php`         | The mark is never set                          | 1   | T1: who speaks…        |
| B12 | T1 and T2: what the person said is not readable in the queue   | `Ai/Jobs/WriteAiDrafts.php`                 | The job is not encrypted                       | 1   | T1 and T2: wha…        |
| B13 | T2: without a product line nothing is asked                    | `Ai/Drafting/ProductLine.php`               | An empty product line is sent                  | 2   | T2: the produc…        |
| B14 | T2: what the person typed comes first                          | `Ai/Drafting/ProductLine.php`               | The concept's product wins over what was typed | 1   | ruling T2: the prod…   |
| B15 | T2: the product line goes out with a script                    | `Ai/Drafting/ScriptDrafts.php`              | An empty line in its place                     | 3   | ruling T2: the prod…   |
| B16 | T2: the product line goes out with a translation               | `Ai/Drafting/TranslationDrafts.php`         | An empty line in its place                     | 1   | T2: the produc…        |
| B61 | T1: the log does not tell who speaks by the length of the word | `Ai/Drafting/TranslationDrafts.php`         | The length of the word is kept                 | 3   | T1: who speaks…        |

## Numbers and on-screen lines (T3, T4)

| No. | Gate                                                        | File                              | Broken to                           | Red | One test that went red |
| --- | ----------------------------------------------------------- | --------------------------------- | ----------------------------------- | --- | ---------------------- |
| B17 | T4: a number that is missing is marked                      | `Ai/Drafting/AgainstOriginal.php` | Missing numbers are not noticed     | 8   | T4: a number o…        |
| B18 | T4: a number must be there as often as in the English       | `Ai/Drafting/AgainstOriginal.php` | Once is enough                      | 1   | T4: a number t…        |
| B19 | T4: 2.5 and 2,5 are the same number                         | `Ai/Drafting/AgainstOriginal.php` | The signs count                     | 15  | every English…         |
| B20 | T3: an on-screen line that lost its number is marked        | `Ai/Drafting/AgainstOriginal.php` | Numbers do not count for the screen | 1   | T3: an on-scre…        |
| B21 | T3: an on-screen line with at most half the words is marked | `Ai/Drafting/AgainstOriginal.php` | The length in words is not judged   | 2   | T3: an on-scre…        |
| B22 | T3: a short line cannot be "much shorter"                   | `Ai/Drafting/AgainstOriginal.php` | Two words count as enough           | 1   | T3: a short on…        |
| B23 | T3: a spoken line that became short is not marked           | `Ai/Drafting/AgainstOriginal.php` | Every text is judged as on-screen   | 2   | T3: an on-scre…        |

## The marks that stop a draft, for every kind

| No. | Gate                                              | File                            | Broken to                 | Red | One test that went red |
| --- | ------------------------------------------------- | ------------------------------- | ------------------------- | --- | ---------------------- |
| B24 | Too long blocks accepting, for every kind         | `Ai/Services/AiDecisions.php`   | Too long is accepted      | 2   | a list is judged p…    |
| B25 | An internal code blocks accepting, for every kind | `Ai/Services/AiDecisions.php`   | A code is accepted        | 2   | a list is judged p…    |
| B26 | Every point of a list is judged                   | `Ai/Drafting/ConceptDrafts.php` | The points have no length | 1   | a draft is edited…     |

## What a person wrote stays

| No. | Gate                                                          | File                                | Broken to                          | Red | One test that went red |
| --- | ------------------------------------------------------------- | ----------------------------------- | ---------------------------------- | --- | ---------------------- |
| B27 | What a person wrote meanwhile is not overwritten              | `Ai/Services/AiDecisions.php`       | A taken place is not refused       | 2   | a place somebody wr…   |
| B28 | A written hook is not asked for                               | `Ai/Drafting/ScriptDrafts.php`      | Every hook counts as empty         | 3   | a script that exist…   |
| B29 | Lines are only asked for when no line has a word              | `Ai/Drafting/ScriptDrafts.php`      | The lines always count as empty    | 3   | with lines in the s…   |
| B30 | Lines that were not asked for are refused                     | `Ai/Drafting/ScriptDrafts.php`      | They are let through               | 1   | lines that were not…   |
| B31 | A shot or a picture that a person set stays                   | `Ai/Drafting/ScriptDrafts.php`      | The picture is written over        | 1   | a script that exist…   |
| B32 | A text that is there in that language is not translated again | `Ai/Drafting/TranslationDrafts.php` | All texts are asked for            | 2   | every English…         |
| B33 | A text whose line is gone is named                            | `Ai/Drafting/TranslationDrafts.php` | A line that is gone does not count | 1   | a text that a…         |
| B34 | Every text comes back once                                    | `Ai/Drafting/TranslationDrafts.php` | A missing text is let through      | 1   | a wrong answer…        |
| B35 | A text that was not asked for is refused                      | `Ai/Drafting/TranslationDrafts.php` | An unknown number is not refused   | 2   | a wrong answer…        |

## The state of the script, and one run per place

| No. | Gate                                                    | File                           | Broken to                              | Red | One test that went red |
| --- | ------------------------------------------------------- | ------------------------------ | -------------------------------------- | --- | ---------------------- |
| B36 | Only a script that is Draft takes a draft               | `Ai/Services/AiSections.php`   | The state is not looked at             | 5   | only a script that…    |
| B37 | The script is read again before the answer is saved     | `Ai/Services/AiWriter.php`     | The script as it stood before the call | 6   | only a script that…    |
| B38 | A run for a script that is gone does not make a new one | `Ai/Services/AiWriter.php`     | The kept place is not compared         | 1   | a script archived o…   |
| B39 | An archived script takes no draft                       | `Ai/Services/AiSections.php`   | Archived does not count                | 2   | a script archived o…   |
| B40 | A creator with three live scripts gets no fourth        | `Ai/Drafting/ScriptDrafts.php` | The number of scripts is not looked at | 1   | a creator with thre…   |
| B41 | A run per place: two languages do not touch each other  | `Ai/Drafting/Place.php`        | The language is not part of the place  | 34  | every English…         |

## Concepts

| No. | Gate                                          | File                                        | Broken to                    | Red | One test that went red |
| --- | --------------------------------------------- | ------------------------------------------- | ---------------------------- | --- | ---------------------- |
| B42 | A concept of another market is not found      | `Ai/Http/Controllers/AiDraftController.php` | Any concept of the wave      | 1   | the concept must be…   |
| B43 | No more concepts than the market has room for | `Ai/Drafting/ConceptDrafts.php`             | The room is not counted      | 1   | no more are asked…     |
| B44 | Never more than six at once                   | `Ai/Drafting/ConceptDrafts.php`             | Sixty                        | 1   | one idea per perso…    |
| B45 | An invented product is left out               | `Ai/Drafting/ConceptDrafts.php`             | The model's word is taken    | 1   | a product that is…     |
| B46 | An unknown persona or USP refuses the answer  | `Ai/Drafting/ConceptDrafts.php`             | The first one is taken       | 4   | a wrong answer is…     |
| B47 | The USPs of a draft are not changed by hand   | `Ai/Services/AiDecisions.php`               | They can be sent             | 2   | a draft is edited…     |
| B48 | A concept says that it came from the AI       | `Ai/Drafting/ConceptDrafts.php`             | It counts as written by hand | 2   | asks for at least…     |

## The mark of the AI

| No. | Gate                                    | File                                      | Broken to                    | Red | One test that went red |
| --- | --------------------------------------- | ----------------------------------------- | ---------------------------- | --- | ---------------------- |
| B49 | A hook from a draft carries the mark    | `Ai/Drafting/ScriptDrafts.php`            | It counts as written by hand | 3   | a new script: the d…   |
| B50 | A line from a draft carries the mark    | `Ai/Drafting/ScriptDrafts.php`            | It counts as written by hand | 3   | a new script: the d…   |
| B51 | A hook a person changes is theirs again | `Strategy/Services/ScriptHookService.php` | The mark stays               | 1   | a hook or a line th…   |
| B52 | A line a person changes is theirs again | `Strategy/Services/ScriptLineService.php` | The mark stays               | 1   | a hook or a line th…   |

## What changed since, and the languages

| No. | Gate                                         | File                                | Broken to                     | Red | One test that went red |
| --- | -------------------------------------------- | ----------------------------------- | ----------------------------- | --- | ---------------------- |
| B53 | The page says that the matrix changed since  | `Ai/Drafting/ConceptDrafts.php`     | The matrix is left out        | 1   | the page says when…    |
| B54 | The page says that the English changed since | `Ai/Drafting/TranslationDrafts.php` | Always the same               | 1   | the page says…         |
| B55 | A language the AI does not offer is refused  | `Ai/Drafting/Languages.php`         | Every language is offered     | 1   | the languages…         |
| B56 | A language taken off the market ends the run | `Ai/Drafting/TranslationDrafts.php` | The market is not asked again | 1   | a language tak…        |

## Erasure, walls, one place at a time

| No. | Gate                                                                | File                                                 | Broken to                             | Red | One test that went red  |
| --- | ------------------------------------------------------------------- | ---------------------------------------------------- | ------------------------------------- | --- | ----------------------- |
| B57 | Erasing a creator deletes the drafts made for them                  | `Erasure/Selection/Selections.php`                   | Only the place counts, not the script | 3   | counts each…            |
| B58 | An editor and a removed member are refused at the new routes        | `tests/Feature/Tenancy/EditorWall/route-classes.php` | One new route has no line             | 2   | every route has a class |
| B59 | Only drafts of one place are accepted together                      | `Ai/Services/AiDecisions.php`                        | The place is not compared             | 1   | two languages…          |
| B60 | One run per place: a second creator can be asked for while one goes | `Ai/Services/AiRuns.php`                             | The place is not written down         | 58  | a new script: the d…    |

## The lock, on PostgreSQL 16

| No. | Gate                                                         | File                          | Broken to                         | Red | One test that went red |
| --- | ------------------------------------------------------------ | ----------------------------- | --------------------------------- | --- | ---------------------- |
| L1  | Accepting waits for a person who is writing in the same wave | `Ai/Services/AiDecisions.php` | The wave is read without its lock | 2   | L8 HOLD, L9 HOLD       |
