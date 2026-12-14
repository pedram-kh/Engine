# PL-9.2 Stage 2: break-reverts (rulings D1 and D2, then the screens)

**Date:** 2026-12-14. **Branch:** `pl`. Each gate was broken with the edit tool in the working folder against a committed state, the named test files were run, the file was restored with `git checkout -- <file>`, and
`git status --short` was empty after every single one.

## The backend: rulings D1 and D2

Each one ran on SQLite in memory AND on PostgreSQL 16 (`pl92_test` in the throwaway container `pl92-pg16`), with the same number of red tests on both.

| No. | Gate                                                                       | File                                | Broken to                                | Red | One test that went red |
| --- | -------------------------------------------------------------------------- | ----------------------------------- | ---------------------------------------- | --- | ---------------------- |
| S1  | D1: the script's own texts go along                                        | `Ai/Drafting/ScriptDrafts.php`      | Nothing of the script is sent            | 4   | a script that exist…   |
| S2  | D1: each empty line between written ones is asked for                      | `Ai/Drafting/ScriptDrafts.php`      | No gap is found                          | 3   | ruling D1: with som…   |
| S3  | D1: as many lines in the answer as there are gaps                          | `Ai/Drafting/ScriptDrafts.php`      | The number is not checked                | 1   | ruling D1: the wron…   |
| S4  | D1: a gap somebody filled since is named and refused                       | `Ai/Drafting/ScriptDrafts.php`      | Every line is taken as free              | 1   | ruling D1: a gap so…   |
| S5  | D1: a text goes to its own line, also when the order changed               | `Ai/Drafting/ScriptDrafts.php`      | The last line takes it                   | 1   | ruling D1: with som…   |
| S6  | D1: the call-to-action mark a person set on an empty line stays            | `Ai/Drafting/ScriptDrafts.php`      | The draft's own answer wins              | 1   | ruling D1: with som…   |
| S7  | D1: the page says when a text that was sent changed since                  | `Ai/Drafting/ScriptDrafts.php`      | The script's texts are not compared      | 1   | the page says that…    |
| S8  | A LINE a person changed in the draft is theirs when it is accepted         | `Ai/Drafting/ScriptDrafts.php`      | It keeps the mark of the AI              | 2   | a draft is edited w…   |
| S9  | A HOOK a person changed in the draft is theirs when it is accepted         | `Ai/Drafting/ScriptDrafts.php`      | It keeps the mark of the AI              | 1   | a text a person cha…   |
| S10 | D1: a text with no English is sent in the market's language                | `Ai/Drafting/ScriptDrafts.php`      | Only English is looked at                | 1   | ruling D1: English…    |
| S11 | An edited field keeps its place in the draft (a fault of Stage 1)          | `Ai/Services/AiDecisions.php`       | It moves to the front                    | 1   | a text a person cha…   |
| S12 | The draft remembers which fields a person changed                          | `Ai/Services/AiDecisions.php`       | It remembers none                        | 3   | a draft is edited w…   |
| T1  | D2: AI text is translated again only when the person asks for it           | `Ai/Drafting/TranslationDrafts.php` | It is always asked for                   | 2   | every English…         |
| T2  | D2: a text a person wrote or edited is never offered                       | `Ai/Drafting/TranslationDrafts.php` | Every text is offered                    | 6   | ruling D2: "tr…        |
| T3  | D2: a text a person edited meanwhile is not replaced                       | `Ai/Drafting/TranslationDrafts.php` | The mark is not looked at when accepting | 2   | ruling D2: a t…        |
| T4  | D2: a draft replaces only the AI text it was asked for                     | `Ai/Drafting/TranslationDrafts.php` | Any AI text may be replaced              | 1   | ruling D2: wit…        |
| T5  | D2: a translated LINE a person changed in the draft is never offered again | `Ai/Drafting/TranslationDrafts.php` | It keeps the mark of the AI              | 1   | ruling D2: a t…        |
| T6  | D2: a translated HOOK a person changed in the draft is never offered again | `Ai/Drafting/TranslationDrafts.php` | It keeps the mark of the AI              | 1   | ruling D2: a t…        |
| P1  | The mark on a script's text is not given with `ai_enabled` off             | `Strategy/.../ScriptPresenter.php`  | The switch is not asked                  | 1   | the agency reads wh…   |
| P2  | The mark on a concept is not given with `ai_enabled` off                   | `Strategy/.../ConceptPresenter.php` | The switch is not asked                  | 1   | the agency is told…    |
| P3  | D2: the job knows that it translates again                                 | `Ai/Services/AiRuns.php`            | The word is not passed on                | 4   | (by an error)          |
| P4  | D1: B-roll is not sent                                                     | `Ai/Drafting/ScriptDrafts.php`      | The first B-roll is glued to the picture | 1   | a script draft: the…   |
| P5  | What may be sent is a list that a test keeps a second time by hand         | `Ai/Drafting/SentFields.php`        | One more field on the list               | 1   | the lists of fields…   |

**S10 stayed green in the first round**: no test had a text without English. The test was added in `69fc4567`; the product was right before.
