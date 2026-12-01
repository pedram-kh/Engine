# PL-5.1 break-reverts

Each gate is shown red by undoing the line it protects, then green again. Method: a mutation script edits one line, runs the gate file on sqlite `:memory:`, restores the file (checked with `git status`).

| Gate                                                                                                  | Mutation                                                                                                        | Result with the mutation | Result restored |
| ----------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- | ------------------------ | --------------- |
| S2 reader seam (`Pl51ReaderSeamTest`)                                                                 | `WaveCreatorBoardRules` reads `WaveCreatorDecision::query()` directly instead of `ClientAnswers::creatorNewest` | 2 failed, 1 passed       | 3 passed        |
| S3 stale copy (`Pl51AnswersTest` "only an answer on the newest copy counts")                          | the `versionNumber !== latest->number` refusal in `ClientAnswerService::concept` switched off                   | 1 failed                 | 11 passed       |
| S3 ruling 8 (`Pl51AnswersTest` "an agency user can never create a row that reads as a client answer") | `by_kind` always written as `client`                                                                            | 1 failed                 | 11 passed       |
| S5 blank reason (`Pl51OnBehalfTest` "keeps a sent reason, and refuses a blank one")                   | the `reason` validation rule removed from the concept decision controller                                       | 1 failed                 | 4 passed        |
