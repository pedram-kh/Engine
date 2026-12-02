# PL-6.1 break-reverts

Each gate is shown red by undoing the line it protects, then green again.

| Step | Gate                                   | Undo                                                                        | Result                                                            | Restored |
| ---- | -------------------------------------- | --------------------------------------------------------------------------- | ----------------------------------------------------------------- | -------- |
| S1   | A normal campaign never reads the flag | `WaveWording::applies` asks `HandoffEnabled::active()` before `isForWave()` | `HandoffFlagTest` 1 failed, 4 passed (the "no Pennant read" test) | 5 passed |
