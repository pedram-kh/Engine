# PL-3.3 — break-reverts

Each gate is broken on purpose, the test is seen to fail, and the break is reverted. Database: sqlite `:memory:` unless stated.

## S0 — ruling 7 (no read writes)

| Gate                                                                                                 | Break                                                             | Result                                                                                                                       |
| ---------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| `GetsNeverWriteTest` (no GET under the waves routes writes; unprovisioned wave and out-of-line wave) | `WaveTrackerController::show` calls `provisioner->ensure()` again | FAILED: GET `.../tracker` wrote `insert into "wave_steps"` and `update "waves" set "steps_provisioned_at"`. Reverted; green. |
