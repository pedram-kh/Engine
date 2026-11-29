# PL-4.1 review file

Stage 1 (backend) build, from `pl-4-1-plan.md` and `pl-4-1-inventory.md` (local `40705e42`), rulings 1 to 11 of the build prompt.
One line per S-step.

- S0a done: tech-debt row 75. The campaign cell and its locked line keep the PL-2 class strings unless strategy and creators-and-scripts are both on; the two template comments left in `waves` (`WaveStepsPanel`, `WaveCopyFrom`) moved into the script; `partialFlagStates.spec.ts` pins states A and B, C, and a guard that no wave template holds `<!--` (allow-list empty). Vitest `src/modules/waves`: 130 passed (no database). The literal class strings were read from `4b0f0bad` with `git show`; a worktree comparison of the whole page against `4b0f0bad` was **not run**.
- S0b done: tech-debt row 76. `WaveSelectionsNoWaveTest.php` makes a seeded creator a creator in no wave (children first), then asserts the dry-run counts and the engine's changed-row counts for the three selections are 0 and that every row of the six PL tables is unchanged (B's included); `tableFingerprints()` moved to `tests/Support/TableFingerprints.php`. The engine does issue the guarded UPDATEs (they match no row), so the test counts rows, not statements. Pest, sqlite: 2 passed; Postgres run is part of the Erasure folder run before the push.
