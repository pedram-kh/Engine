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
