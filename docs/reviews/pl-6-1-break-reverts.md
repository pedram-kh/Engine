# PL-6.1 break-reverts

Each gate is shown red by undoing the line it protects, then green again.

| Step | Gate                                          | Undo                                                                        | Result                                                                          | Restored            |
| ---- | --------------------------------------------- | --------------------------------------------------------------------------- | ------------------------------------------------------------------------------- | ------------------- |
| S1   | A normal campaign never reads the flag        | `WaveWording::applies` asks `HandoffEnabled::active()` before `isForWave()` | `HandoffFlagTest` 1 failed, 4 passed (the "no Pennant read" test)               | 5 passed            |
| S3   | Wave wording only when `WaveWording::applies` | listener: `$wave = true`                                                    | 5 failed (wave test and the normal/flag-off tests, plus the old exact-bag test) | restored, 60 passed |
| S3   | Wave campaign gets the candidate outcome      | listener: `$wave = false`                                                   | 1 failed                                                                        | restored            |
| S3   | Push variant only when the bag says `wave`    | factory: variant always                                                     | 2 failed                                                                        | restored            |
