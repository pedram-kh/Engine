# PL-5.1 break-reverts

Each gate is shown red by undoing the line it protects, then green again. Method: a mutation script edits one line, runs the gate file on sqlite `:memory:`, restores the file (checked with `git status`).

| Gate                                  | Mutation                                                                                                        | Result with the mutation | Result restored |
| ------------------------------------- | --------------------------------------------------------------------------------------------------------------- | ------------------------ | --------------- |
| S2 reader seam (`Pl51ReaderSeamTest`) | `WaveCreatorBoardRules` reads `WaveCreatorDecision::query()` directly instead of `ClientAnswers::creatorNewest` | 2 failed, 1 passed       | 3 passed        |
