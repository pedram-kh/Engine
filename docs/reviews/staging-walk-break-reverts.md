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

## Part 3: clearer screens (2026-12-21)

Each was broken alone, its test file run, and the file restored; `git status` was clean after every one. Server tests ran on SQLite.

| No. | Gate                                                          | File                        | Broken to            | Red | Test file                         |
| --- | ------------------------------------------------------------- | --------------------------- | -------------------- | --- | --------------------------------- |
| S1  | Only an agency admin reads the AI amount                      | `AiUsageController`         | Everybody            | 1   | `AiUsageTest`                     |
| S2  | ... and only with the AI flag on                              | `AiUsageController`         | The flag is not read | 1   | `AiUsageTest`                     |
| S3  | The ask box is given no amounts                               | `AiDraftController`         | The amounts are sent | 1   | `AiUsageTest`                     |
| S4  | A reply that was read is not new                              | `QuestionnaireReplies`      | Always new           | 1   | `QuestionnaireRepliesTest`        |
| S5  | Only a reply of that question can be marked                   | `QuestionnaireReplies`      | Any question's       | 1   | `QuestionnaireRepliesTest`        |
| S6  | Only a reply to a comment of the client counts                | `QuestionnaireReplies`      | Any thread's         | 1   | `QuestionnaireRepliesTest`        |
| S7  | A reply whose text was removed does not count                 | `QuestionnaireReplies`      | It counts            | 1   | `QuestionnaireRepliesTest`        |
| S8  | A late mark never takes a newer one back                      | `ReplyReads`                | It overwrites        | 1   | `QuestionnaireRepliesTest`        |
| S9  | Read is per person                                            | `ReplyReads`                | For the whole brand  | 1   | `QuestionnaireRepliesTest`        |
| S10 | A reply on an ad that was read is not new                     | `ClientAdReplies`           | Always new           | 1   | `ClientAdRepliesTest`             |
| S11 | A colleague's reply is not the agency's                       | `ClientAdReplies`           | Anybody's counts     | 1   | `ClientAdRepliesTest`             |
| S12 | Only a reply on that ad can be marked                         | `ClientAdReplies`           | Any ad's             | 1   | `ClientAdRepliesTest`             |
| S13 | A removed reply does not count                                | `ClientAdReplies`           | It counts            | 1   | `ClientAdRepliesTest`             |
| S14 | The green line waits for every ad of the wave                 | `WaveAdsApproved`           | Always               | 1   | `ClientAdRepliesTest`             |
| S15 | Downloads only from a batch that allows them                  | `ClientAdPortalReader`      | Always               | 1   | `ClientAdRepliesTest`             |
| S16 | "Updated" goes when the client answers                        | `SharedWaveView`            | It stays             | 1   | `ConceptUpdatedForClientTest`     |
| S17 | A first copy is not an update                                 | `SharedWaveView`            | It is                | 2   | `ConceptUpdatedForClientTest`     |
| S18 | The format number of a copy is not a field                    | `ConceptVersions`           | It is                | 1   | `ConceptUpdatedForClientTest`     |
| S19 | A clip asked to be re-filmed is kept                          | `FootageCompleter`          | Deleted at once      | 5   | `FootageKeptClipsTest`            |
| S20 | A clip the creator replaced on their own is not               | `FootageCompleter`          | Kept too             | 2   | `FootageKeptClipsTest`            |
| S21 | Approving the new clip lets the earlier one go                | `FootageReviewService`      | It stays             | 1   | `FootageKeptClipsTest`            |
| S22 | Only the newest earlier clip is kept                          | `FootageKeptClips`          | All of them          | 1   | `FootageKeptClipsTest`            |
| S23 | A block that leaves the brief takes its kept clip along       | `FootageSlots`              | It stays             | 1   | `FootageKeptClipsTest`            |
| S25 | A clip that is gone is not offered                            | `FootagePresenter`          | It is                | 1   | `FootageKeptClipsTest`            |
| S26 | The board card says acknowledged                              | `HandoffBriefMarker`        | Always "sent"        | 1   | `StagingWalkBriefStateTest`       |
| S27 | "Not told yet" goes once they were told                       | `HandoffPresenter`          | It stays             | 1   | `StagingWalkBriefStateTest`       |
| S28 | A job in the pool says so                                     | `EditingHandoffState`       | "With an editor"     | 1   | `StagingWalkBriefStateTest`       |
| S29 | No editing state with the editing flag off                    | `EditingHandoffState`       | The flag is not read | 1   | `StagingWalkBriefStateTest`       |
| S30 | Erasing a creator marks the kept clip for deletion            | `Erasure Selections`        | Not found            | 2   | `ErasureEngineTest`               |
| U1  | A manager's Settings asks for no AI amount                    | `SettingsPage.vue`          | It asks              | 2   | `SettingsPage.ai.spec.ts`         |
| U2  | ... nor an admin's with the flag off                          | `SettingsPage.vue`          | It asks              | 2   | `SettingsPage.ai.spec.ts`         |
| U3  | No panel on the script before there is something to say       | `handoffLogic.ts`           | Always               | 1   | `ScriptHandoffPanel.spec.ts`      |
| U4  | "Review footage" only once footage is submitted               | `ScriptHandoffPanel.vue`    | Always               | 1   | `ScriptHandoffPanel.spec.ts`      |
| U5  | No editing line without a job for this script                 | `ScriptHandoffPanel.vue`    | Always               | 1   | `ScriptHandoffPanel.spec.ts`      |
| U6  | ... and only this script's job                                | `ScriptHandoffPanel.vue`    | All jobs             | 6   | `ScriptHandoffPanel.spec.ts`      |
| U7  | One sentence for an applicant who was not told                | `HandoffSendDialog.vue`     | The usual one        | 1   | `HandoffStep.spec.ts`             |
| U8  | The brief's chip on the board card                            | `BoardCard.vue`             | No chip              | 1   | `BoardCard.spec.ts`               |
| U9  | "Ads with the client" in the card's detail                    | `WaveHandoffDetail.vue`     | No part              | 3   | `WaveHandoffDetail.spec.ts`       |
| U10 | ... fed from the card                                         | `BoardCardDrawer.vue`       | Nothing passed       | 1   | `BoardCardDrawer.spec.ts`         |
| U11 | Submit footage asks first                                     | `CreatorFootageSection.vue` | Sends at once        | 3   | `CreatorBriefPage.spec.ts`        |
| U12 | The success screen only after a success                       | `CreatorFootageSection.vue` | Always               | 1   | `CreatorBriefPage.spec.ts`        |
| U13 | After a re-film only the new clips are counted                | `footageLogic.ts`           | All clips            | 1   | `CreatorBriefPage.spec.ts`        |
| U14 | One clip: "replace it"                                        | `CreatorFootageSection.vue` | "replace them"       | 1   | `CreatorBriefPage.spec.ts`        |
| U15 | The tag "Re-filmed"                                           | `FootageReviewDialog.vue`   | No tag               | 2   | `FootageReviewDialog.spec.ts`     |
| U16 | The note and the earlier clip                                 | `FootageReviewDialog.vue`   | Not shown            | 2   | `FootageReviewDialog.spec.ts`     |
| U17 | The wave page asks for the green line only with both flags on | `WaveDetailPage.vue`        | Always asks          | 3   | `WaveDetailPage.spec.ts`          |
| U18 | The green line on Deliverables                                | `DeliverablesView.vue`      | No line              | 1   | `clientReview.spec.ts`            |
| U19 | ... and on Progress                                           | `WaveProgressPage.vue`      | No line              | 1   | `WaveProgressPage.spec.ts`        |
| U20 | Client Home: the card for a questionnaire reply               | `HomePage.vue`              | No card              | 1   | `stagingWalk.part3.spec.ts`       |
| U21 | ... opens that question                                       | `HomePage.vue`              | The section only     | 1   | `stagingWalk.part3.spec.ts`       |
| U22 | The mark on the questionnaire card                            | `HomePage.vue`              | No mark              | 1   | `stagingWalk.part3.spec.ts`       |
| U23 | Client Home: the card for a reply on an ad                    | `HomePage.vue`              | No card              | 1   | `stagingWalk.part3.spec.ts`       |
| U24 | Marked read: a reply to the client's own comment              | `comments.ts`               | Any reply            | 1   | `stagingWalk.part3.spec.ts`       |
| U25 | ... that is still shown                                       | `comments.ts`               | A deleted one too    | 1   | `stagingWalk.part3.spec.ts`       |
| U26 | The dot only while the reply is unread                        | `AdFolderPage.vue`          | Always               | 1   | `stagingWalk.part3.spec.ts`       |
| U27 | Opening the ad marks the reply read                           | `AdItemPage.vue`            | Never                | 1   | `stagingWalk.part3.spec.ts`       |
| U28 | The asked question opens with its comments                    | `QuestionBlock.vue`         | Closed               | 1   | `stagingWalk.part3.spec.ts`       |
| U29 | A mark on each changed field of a concept                     | `ConceptCard.vue`           | No marks             | 2   | `client-view stagingWalk.spec.ts` |
| U30 | The green line sits in the wave's own card                    | `HomePage.vue`              | No line there        | 1   | `stagingWalk.part3.spec.ts`       |

**What the breaks found.** In the first round 13 of 60 stayed green.

- Twelve were real gaps in the tests, not in the product: S6, S7, S8, S11, S13, S18, S23, S27, U10, U14, U19 and U28 (S11 in a second form, below). Each has a test now and is red above.
- S11 was first a second check that the client reads client comments only. The client's view already holds nothing else, so the check could never matter and was removed. Breaking the check beside it (only the agency's replies) then showed that no test covered a colleague's reply; it does now.
- S24 (a decline lets a kept clip go) could never happen: a creator cannot decline once footage is submitted, and a clip is kept only after that. The line was removed, a test pins the refusal, and no record says any more that a decline removes a kept clip.

The new test for S27 was red on PostgreSQL at first: it set the date an applicant was told without its reason, which the database refuses. The test was wrong, not the product.

## Part 4: editing jobs wait for the agency, and row 235 (2026-12-21)

Each line: the rule, where it was broken, what it did then, and the test that went red. Every file was restored and checked with `git diff`.

| #   | Rule                                                  | File                      | Broken to            | Red in                                           |
| --- | ----------------------------------------------------- | ------------------------- | -------------------- | ------------------------------------------------ |
| R1  | A picture's file goes only after its row is deleted   | `ConceptImageService.php` | Deleted at once      | `ConceptImageTest.php`                           |
| R2  | A file a sent version still holds is kept             | `ConceptImageService.php` | Deleted too          | `ConceptImageTest.php`                           |
| R3  | The delete waits behind a send of the concept         | `ConceptImageService.php` | No lock              | `ScriptsPostgresTest.php` (PostgreSQL)           |
| D1  | A new job is held                                     | `EditingJobs.php`         | Never held           | `EditingHoldTest.php`                            |
| D2  | A held job is not in the pool (one job)               | `EditingJobs.php`         | It is                | `EditingHoldTest.php`                            |
| D3  | ... nor in the pool's list and counts                 | `EditingJobs.php`         | It is                | `EditingHoldTest.php`                            |
| D4  | A job that waits for a new clip cannot be released    | `EditingJobs.php`         | It can               | `EditingHoldTest.php`                            |
| D5  | Assigning an editor ends the hold                     | `EditingAssignments.php`  | It does not          | `EditingHoldTest.php`                            |
| D6  | A job is released once                                | `EditingAssignments.php`  | Again and again      | `EditingHoldTest.php`                            |
| D7  | An unknown job refuses "Release all" as a whole       | `EditingAssignments.php`  | Left out silently    | `EditingHoldTest.php`                            |
| D8  | A release leaves an audit row                         | `EditingAssignments.php`  | None                 | `EditingHoldTest.php`                            |
| D9  | The editors are told at the release                   | `EditingAssignments.php`  | Nobody is            | `EditingHoldTest.php`                            |
| D10 | No held job in the numbers an editor sees             | `EditingAdReader.php`     | Counted              | `EditingHoldTest.php`                            |
| D11 | The bell names a job of the pool, never a held one    | `EditingNotifier.php`     | Any job              | `EditingHoldTest.php`                            |
| D12 | The cards say "held"                                  | `EditingHandoffState.php` | No such word         | `EditingHoldTest.php`                            |
| D13 | The held jobs come first                              | `EditingJobReader.php`    | By due day only      | `EditingHoldTest.php`                            |
| D14 | "Release all" waits behind an assignment              | `EditingAssignments.php`  | No lock              | `StagingWalkHoldLockProofsTest.php` (PostgreSQL) |
| D15 | A release with an old page is refused                 | `EditingAssignments.php`  | Not checked          | `EditingHoldTest.php`                            |
| D16 | Progress asks for the release                         | `WaveProgressPicture.php` | No line              | `EditingHoldTest.php`                            |
| D17 | ... and does not call a held job the editor's work    | `WaveProgressPicture.php` | It does              | `EditingHoldTest.php`                            |
| D18 | The release routes are behind the editor's wall       | `EditorWall.php`          | Open to editors      | `tests/Feature/Tenancy/EditorWall`               |
| W1  | A held job is not in the table too                    | `WaveEditingPage.vue`     | In both              | `WaveEditingPage.spec.ts`                        |
| W2  | Empty settings: a warning first                       | `HeldJobs.vue`            | None                 | `WaveEditingPage.spec.ts`                        |
| W3  | "Release all" sends only what can go                  | `HeldJobs.vue`            | All                  | `WaveEditingPage.spec.ts`                        |
| W4  | Staff cannot press Release                            | `HeldJobs.vue`            | They can             | `WaveEditingPage.spec.ts`                        |
| W5  | The page knows the settings, also after a save        | `WaveEditingSpecCard.vue` | It does not          | `WaveEditingPage.spec.ts`                        |
| W6  | What "empty" means: any text fills them in            | `jobView.ts`              | Texts ignored        | `jobView.spec.ts`                                |
| W7  | "Waiting for release" on card and script              | `handoffLogic.ts`         | "In the open pool"   | `ScriptHandoffPanel.spec.ts`                     |
| W8  | Own words when somebody was faster                    | `editingErrors.ts`        | The general sentence | `WaveEditingPage.spec.ts`                        |
| W9  | The job window says it is held, only then             | `EditingJobPanel.vue`     | Always               | `WaveEditingPage.spec.ts`                        |
| B1  | "Fill in the settings" scrolls there                  | `HeldJobs.vue`            | Scrolls too early    | `sw1-release.spec.ts` (browser)                  |
| B2  | The job window's close button is inside it on a phone | `EditingJobPanel.vue`     | Outside              | `sw1-release.spec.ts` (browser)                  |
| B3  | One colour behind the client's "Language" label       | `LanguageSwitch.vue`      | Two                  | `sw1-release.spec.ts` (browser)                  |

**What the breaks found.**

- R3 stayed green in its first form: the tracker takes the wave's lock already, so taking it a second time changes nothing. The line above is the real break.
- D17 and D18 were run three times. The first time the test files were named wrongly, so nothing was tested. The second time both stayed green: D17 was aimed at a test that does not look at it (another does), and D18 only renamed a route, which the wall refuses anyway. The lines above are the right ones.
- **Two older tests were red since Part 3 and that was missed then:** `EditingFlagOffTest` and `EditingAdAccessTest`. Both compare the answer with editing on and off, and C10 added a word to the "on" answer. Only a part of the Editing folder was run for Part 3. They now allow that one word and nothing else.

## Row 236, 2026-12-21: a script picture's file goes only after its record

| #   | Broken on purpose                                                 | What went red                                                                             |
| --- | ----------------------------------------------------------------- | ----------------------------------------------------------------------------------------- |
| E1  | the files removed at once, not by the clean-up                    | `ScriptImagesTest` 4 (picture, line, hook, script), `ScriptsChildrenTest` 1, PostgreSQL 1 |
| E2  | the clean-up asked for before the commit                          | `ScriptImagesTest` 4                                                                      |
| E3  | the files of a sent version not left out                          | `ScriptVersionsTest` 1, PostgreSQL 1 (send first, delete waits)                           |
| E4  | a second "finish upload" in the same instant discards the picture | `ScriptImagesTest` 1                                                                      |
| E5  | a whole script deleted, its files left                            | `ScriptImagesTest` 1, `ScriptsChildrenTest` 3, `ScriptVersionsTest` 1                     |

All restored (compared with the kept copies).
