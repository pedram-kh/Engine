# Staging walk build: break-reverts

**Branch:** `pl`. Each gate was broken in the working folder against a committed state, its test was run, the file was restored, and `git diff --quiet` on that file was clean after every single one. At the end `git status` showed no code change.

## Part 1: faults (2026-12-21)

Server tests ran on SQLite in memory; unit tests in Vitest; browser tests (`apps/main/playwright/sw1/sw1-faults.spec.ts`) on `sw1_e2e` in the throwaway container `sw1-pg17`.

| No.  | Gate                                                             | File                                               | Broken to                                 | Red | Test file                                       |
| ---- | ---------------------------------------------------------------- | -------------------------------------------------- | ----------------------------------------- | --- | ----------------------------------------------- |
| B2   | The persona's own code beside "Persona"                          | `strategy/components/ScriptBrief.vue`              | The creator's code again                  | 1   | `ScriptBrief.spec.ts`                           |
| B3a  | A usual date that has passed is not offered                      | `Handoff/HandoffSettings.php`                      | Past dates are offered                    | 5   | `StagingWalkDatesTest`                          |
| B3b  | A past date is marked as soon as it is shown                     | `WaveHandoffPanel.vue`                             | No mark                                   | 2   | `HandoffStep.spec.ts`                           |
| B3c  | A send with no dates is refused in its own words                 | `Handoff/HandoffSendService.php`                   | The general refusal                       | 1   | `StagingWalkDatesTest`                          |
| B4a  | The step bar reads the section's decision                        | `client-view SectionStrip.vue`                     | Only the count is read                    | 2   | `stagingWalk.spec.ts`                           |
| B4b  | The API sends the section's decision                             | `Portal/Services/SharedWaveView.php`               | Always none                               | 3   | `StagingWalkSectionDecisionTest`                |
| B5a  | A blocked video is a failed load, with no test request           | `client-view player/loadFailure.ts`                | The browser's "blocked" event is not read | 1   | `stagingWalk.spec.ts`                           |
| B5b  | A failed load has its own words                                  | `client-view player/ReviewPlayer.vue`              | Always "can't play"                       | 6   | `stagingWalk.spec.ts`                           |
| B5c  | A blocked upload stops at once                                   | portal `questionnaire/upload.ts`                   | The event is not read                     | 1   | `pl6x2.files.spec.ts`                           |
| B5d  | A blocked upload has its own words                               | portal `pages/FilesPage.vue`                       | The general words                         | 1   | `pl6x2.files.spec.ts`                           |
| B5e  | The storage check compares the origins                           | `Portal/Console/CheckStorageOrigin.php`            | Always allowed                            | 5   | `CheckStorageOriginTest`                        |
| B5f  | The storage check prints an origin, never the signed address     | `Portal/Console/CheckStorageOrigin.php`            | The whole signed address                  | 7   | `CheckStorageOriginTest`                        |
| B6a  | Send has the text colour that belongs on the primary colour      | `client-view styles.css`                           | The colour removed                        | 1   | `stagingWalk.spec.ts`                           |
| B6b  | The questionnaire's thread has colours at all                    | `client-view styles.css`                           | The class removed from the colours        | 1   | browser: contrast 1.08 instead of over 4.5      |
| B7a  | Agency viewer: the picture's height is limited to the window     | `ConceptImageViewer.vue`                           | The limit removed                         | 2   | browser: portrait 326 px, tall 1,026 px out     |
| B7b  | Client viewer: the picture stays inside its frame                | `client-view styles.css` (stage and picture rules) | Both removed                              | 2   | browser: 1,834 px and 6,040 px in 900 px        |
| B7c  | Client viewer on a phone: the page itself does not scroll        | `client-view styles.css` (narrow rule)             | The old rule                              | 3   | browser, 390 wide                               |
| B7d  | The page behind does not scroll                                  | `client-view ImageViewer.vue`                      | It scrolls                                | 1   | `stagingWalk.spec.ts`                           |
| B8a  | The last day is the stored day, not the day in the reader's zone | `Handoff/CampaignWorkEntry.php`                    | Read in Madrid                            | 7   | `StagingWalkCalendarDaysTest`                   |
| B8b  | The agency's calendar gets the days                              | `AgencyAvailabilityResource.php`                   | Not sent                                  | 7   | `StagingWalkCalendarDaysTest`                   |
| B8c  | The creator's calendar gets the days                             | `AvailabilityOccurrenceResource.php`               | Not sent                                  | 7   | `StagingWalkCalendarDaysTest`                   |
| B8d  | The app draws the days it was given                              | `creators/availability/datetime.ts`                | It works them out from the instants       | 5   | `AvailabilityCampaignWork.spec.ts` and one more |
| B9   | "Send to client" is off when nothing is ready                    | `SendToClientDialog.vue`                           | Not looked at                             | 1   | `clientReview.spec.ts`                          |
| B10a | The page reads again when a notice arrives                       | `useLiveRefresh.ts`                                | Not listened for                          | 1   | `useLiveRefresh.spec.ts`                        |
| B10b | The page reads again on return to the foreground                 | `useLiveRefresh.ts`                                | Not listened for                          | 1   | `useLiveRefresh.spec.ts`                        |
| B10c | The bell's poll says that a notice arrived                       | `useNotificationPoll.ts`                           | It says nothing                           | 1   | `useNotificationPoll.spec.ts`                   |
| B10d | A silent read never puts older words over a save                 | `useCreatorFootage.ts`                             | Saves are not counted                     | 1   | `CreatorBriefPage.spec.ts`                      |
| B10e | Words typed and not saved stay                                   | `CreatorFootageSlot.vue`                           | They are replaced                         | 1   | `CreatorBriefPage.spec.ts`                      |
| B10f | A pull down reads again                                          | `PullToRefresh.vue`                                | It reads nothing                          | 2   | `CreatorBriefPage.spec.ts`                      |
| B11a | The agency gets a bell                                           | `Handoff/HandoffCreatorService.php`                | None                                      | 3   | `StagingWalkAcknowledgedBellTest`               |
| B11b | One bell only, also after a second acknowledge                   | `Handoff/HandoffCreatorService.php`                | One each time                             | 1   | `StagingWalkAcknowledgedBellTest`               |
| B11c | The bell has its own words                                       | `notifications/templates.ts`                       | "A brief needs your attention"            | 1   | `templates.spec.ts`                             |
| B11d | The bell opens that creator's card                               | `notificationDestination.ts`                       | The general place                         | 2   | `notificationDestination.spec.ts`               |
| B12  | A list item grows                                                | `strategy/components/ListField.vue`                | A one-line field                          | 2   | `ListField.spec.ts`                             |
| B13a | No second pair of quote marks                                    | `api-client/src/quoted.ts`                         | Always added                              | 6   | `quoted.spec.ts`                                |
| B13b | No page types quote marks itself                                 | `editing/components/AdCard.vue`                    | Typed by hand                             | 1   | `quoted-texts.spec.ts`                          |

**What the breaks found.**

- B3c and B10d stayed green the first time: nothing noticed the break. B3c's test now reads the words of the refusal, and B10d got a test of its own (`f5bfb196`). Both are red now.
- B2 stayed green the first time because the break named something that is no longer on the page. The break was written again.
- B7b: removing the stage rule alone, without the picture rule, stays green. The two rules back each other up; removing both is red.

## The Escape in the client share sheet (tech-debt 193, 2026-12-21)

| No. | Gate                                           | File                   | Broken to                                               | Red                                          | Test file                  |
| --- | ---------------------------------------------- | ---------------------- | ------------------------------------------------------- | -------------------------------------------- | -------------------------- |
| E1  | An Escape pressed as the sheet opens closes it | `ClientSharePanel.vue` | The old rule: the sheet takes itself for another dialog | 26 of 60 presses lost (0 of 60 with the fix) | measured in a real browser |
| E2  | The same, as a unit test                       | `ClientSharePanel.vue` | The old rule again                                      | 1                                            | `ClientSharePanel.spec.ts` |

## Part 2: a script names one concept (2026-12-21)

Server tests on SQLite in memory; the same test files are green on PostgreSQL 17 too, but were not broken there.

| No. | Gate                                                        | File                                | Broken to                  | Red | Test file                    |
| --- | ----------------------------------------------------------- | ----------------------------------- | -------------------------- | --- | ---------------------------- |
| C1a | No concept, no script                                       | `Services/ScriptConcept.php`        | Nothing is asked for       | 8   | `ScriptConceptTest`          |
| C1b | A concept of another market is refused                      | `Services/ScriptConcept.php`        | The market is not read     | 1   | `ScriptConceptTest`          |
| C1c | Nothing is sent to the client without a concept             | `Services/ScriptVersionService.php` | The refusal removed        | 5   | `ScriptConceptTest`          |
| C1d | Another concept only while Draft                            | `Services/ScriptService.php`        | Always allowed             | 4   | `ScriptConceptTest`          |
| C1e | The first concept may be picked in any status               | `Services/ScriptService.php`        | Only while Draft           | 8   | `ScriptConceptTest`          |
| C2a | A sent version keeps its concept                            | `Services/ScriptVersionContent.php` | Not kept                   | 2   | `ScriptConceptTest`          |
| C2b | The creator is given three fields only                      | `Services/ScriptConcept.php`        | The id is added            | 1   | `ScriptConceptTest`          |
| C2c | The editor is given no concept                              | `Editing/EditingJobReader.php`      | The whole sent version     | 1   | `EditingPayloadTest`         |
| C3a | The client reads it only while it is put forward            | `Services/ScriptConcept.php`        | A copy is enough           | 1   | `ScriptConceptForClientTest` |
| C3b | ... and only while the Concepts are shared                  | `Services/ScriptConcept.php`        | The share is not read      | 1   | `ScriptConceptForClientTest` |
| C3c | The title is the one of the client's copy                   | `Services/ScriptConcept.php`        | The agency's title         | 1   | `ScriptConceptForClientTest` |
| C3d | The client never reads the frozen concept                   | `Portal/SharedWaveView.php`         | The frozen concept is sent | 4   | `ScriptConceptForClientTest` |
| C4a | A concept that scripts name is not deleted                  | `Services/ConceptService.php`       | The refusal removed        | 1   | `ScriptConceptTest`          |
| C4b | Archived scripts count                                      | `Services/ScriptConcept.php`        | Only live scripts          | 1   | `ScriptConceptTest`          |
| C5a | An AI draft uses the script's own concept                   | `Ai/AiDraftController.php`          | The one that was sent in   | 21  | `ScriptDraftTest`            |
| C5b | Accepting a draft gives an older script its concept         | `Ai/ScriptDrafts.php`               | Nothing is set             | 1   | `ScriptDraftTest`            |
| C6b | "Add" waits for a concept                                   | `ScriptConceptDialog.vue`           | Always on                  | 1   | `ScriptsStep.spec.ts`        |
| C6c | The creator's persona comes first in the picker             | `scriptsLogic.ts`                   | Last                       | 1   | `scriptsLogic.spec.ts`       |
| C6d | "Add a concept first"                                       | `ScriptsStep.vue`                   | No notice                  | 1   | `ScriptsStep.spec.ts`        |
| C7a | "Change" only while Draft                                   | `ScriptBrief.vue`                   | Always                     | 1   | `ScriptBrief.spec.ts`        |
| C7b | Typed text is saved before the concept changes              | `ScriptBrief.vue`                   | Not waited for             | 1   | `ScriptBrief.spec.ts`        |
| C7c | Send is off without a concept                               | `ScriptStatusBar.vue`               | On                         | 1   | `ScriptReview.spec.ts`       |
| C7d | The send step warns about a concept the client has not seen | `ScriptEditor.vue`                  | No warning                 | 1   | `ScriptReview.spec.ts`       |
| C7e | No such warning without the client portal                   | `ScriptEditor.vue`                  | Always                     | 1   | `ScriptReview.spec.ts`       |
| C7f | The link brings the concept into view                       | `ConceptsStep.vue`                  | No focus                   | 1   | `ConceptsStep.spec.ts`       |
| C7g | Another concept counts as a change since sending            | `scriptReviewLogic.ts`              | Not counted                | 1   | `scriptReviewLogic.spec.ts`  |
| C7h | The AI box does not ask for the script's own concept        | `AiAskDialog.vue`                   | It is sent                 | 1   | `AiScripts.spec.ts`          |
| C8a | No concept line when there is none                          | `client-view ScriptView.vue`        | Always a line              | 2   | `scriptConcept.spec.ts`      |
| C8b | The line opens that concept                                 | `client-view ClientWave.vue`        | Opens nothing              | 1   | `scriptConcept.spec.ts`      |
| C8c | ... once                                                    | `client-view ClientWave.vue`        | Every time                 | 1   | `scriptConcept.spec.ts`      |
| C9  | The creator reads "The idea"                                | `CreatorBriefScript.vue`            | No block                   | 1   | `CreatorBriefPage.spec.ts`   |

**What the breaks found.**

- One break stayed green: a second check inside the picker's own "Add" handler. The button is already off without a concept (C6b is red), so the second check could never matter; it was removed, and the picker's tests were run again.
- The browser check "the client sees no concept line" was empty at first: it looked at another script, one that does have a concept line. It now waits for the right script's title before it looks.

## After Part 2: rows 233 and 234 (2026-12-21)

| No. | Gate                                                       | File                          | Broken to                      | Red | Test file                                             |
| --- | ---------------------------------------------------------- | ----------------------------- | ------------------------------ | --- | ----------------------------------------------------- |
| D1  | Check and delete under one lock, pictures after the commit | `Services/ConceptService.php` | The old order                  | 3   | `ScriptsPostgresTest`, PostgreSQL 17, two connections |
| D2  | The pictures wait for the commit                           | `Services/ConceptService.php` | Removed inside the transaction | 1   | `ScriptsPostgresTest`, PostgreSQL 17                  |

The old order also shows that the fault was real: with it, the concept stayed and its pictures were gone.
