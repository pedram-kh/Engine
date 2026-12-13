# Runbook — Production queue worker

> Operational reference for running the Laravel queue worker in production.
> Written after a live incident (2026-07-09): portfolio image uploads stuck at
> "Processing…" because no worker was consuming the queue. The upload path is
> async by design (AH-004) — **without a running worker, images never become
> visible**, emails/notifications never send, and webhook/saga jobs never run.

---

## 1. What the worker is for

Every job in the app dispatches to the **`default` queue** on the connection
named by `QUEUE_CONNECTION` (no `onQueue()`/`onConnection()` overrides exist
in the codebase). The most user-visible consumers:

| Flow                                  | Job                        | Symptom when the worker is down            |
| ------------------------------------- | -------------------------- | ------------------------------------------ |
| Portfolio image upload (AH-004)       | `ProcessPortfolioImageJob` | Item stuck at "Processing…" forever        |
| Bulk creator invitations              | `BulkCreatorInvitationJob` | "Queued — 0% complete" card never advances |
| Mail (verification, invites, digests) | queued Mailables           | Emails silently never sent                 |
| Webhooks (KYC / e-sign / Stripe)      | `Process*WebhookJob`       | Vendor events accepted but never processed |

The portfolio job is the reason the worker's memory flag is load-bearing: it
decodes full-resolution images up to 50 MP (`PortfolioImageProcessor::MAX_MEGAPIXELS`),
which needs far more than PHP's default 128 MB. The canonical invocation —
identical to the local `dev:queue` script — is:

```bash
php artisan queue:work --memory=768 --tries=3 --max-time=3600
```

- `--memory=768` — the AH-004 matched pair (see `local-dev.md` §7.2): if
  `MAX_MEGAPIXELS` ever rises toward 100, this must rise to ~1 GB+ with it.
  **Note:** `--memory` only recycles the worker _between_ jobs; the hard cap
  _during_ a decode is php.ini `memory_limit`. `ProcessPortfolioImageJob`
  raises its own limit to 768M at runtime (`MEMORY_LIMIT_FLOOR`), so a low
  ini default no longer OOM-kills the worker mid-decode — but the machine
  still needs the RAM to back it.
- `--tries=3` — transient failures (S3 blips) retry; real failures land in
  `failed_jobs` instead of looping forever.
- `--max-time=3600` — the worker exits cleanly every hour and the supervisor
  restarts it, which bounds memory creep and picks up newly deployed code.

The worker **must run with the same `.env` as the API** (same
`QUEUE_CONNECTION`, same DB/Redis, same AWS credentials) — a worker on a
different connection consumes nothing and the queue silently piles up.

---

## 2. supervisord (the standard setup on a plain VPS)

`/etc/supervisor/conf.d/catalyst-worker.conf`:

```ini
[program:catalyst-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/catalyst/apps/api/artisan queue:work --memory=768 --tries=3 --max-time=3600
directory=/var/www/catalyst/apps/api
user=www-data
numprocs=1
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
; queue:work traps SIGTERM and finishes the in-flight job before exiting.
; Give it long enough for a worst-case 50 MP image decode:
stopwaitsecs=120
redirect_stderr=true
stdout_logfile=/var/log/catalyst/worker.log
stdout_logfile_maxbytes=10MB
stdout_logfile_backups=5
```

Adjust `command=`/`directory=` paths and `user=` to the real deploy location
and PHP-FPM user. Then:

```bash
sudo mkdir -p /var/log/catalyst
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start catalyst-worker:*
sudo supervisorctl status          # → catalyst-worker:catalyst-worker_00  RUNNING
```

Raise `numprocs` only when a single worker can't keep up (watch queue depth,
§5) — each process must be budgeted ~768 MB+ of RAM.

### 2a. The erasure worker (AH-104c C3, a second supervisor program)

The admin **Erase** button queues one job, `RunErasureJob`, that can run for up to an hour (the audit scrub reads the whole of `audit_logs`; the objects are deleted one by one). It must **not** share the
default worker: that one has `retry_after` 300 and a 120 s stop budget, so a long job would be released to a second worker mid-run. So the job has its own connection, queue and program.

- **Connection** `database_erasure` (`config/queue.php`): the same `jobs` table and database connection as `database`, queue name `erasure`, **`retry_after` 3700** (above the job's 3600 s timeout, so a
  running job is never handed to another worker), `after_commit` false (the job asks for `afterCommit()` itself, so it is only pushed once the claim has committed).
- **The job**: `tries` 1, `timeout` 3600, `failOnTimeout`. It is never retried by the queue: a retry is the admin clicking again (the page offers it when the run is incomplete or has outlasted a run).
- **No env change.** `QUEUE_CONNECTION` stays `database` for everything else. The job names its own connection.

`/etc/supervisor/conf.d/catalyst-erasure-worker.conf`:

```ini
[program:catalyst-erasure-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/catalyst/apps/api/artisan queue:work database_erasure --queue=erasure --tries=1 --timeout=3600 --max-time=3600 --memory=768
directory=/var/www/catalyst/apps/api
user=www-data
numprocs=1
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
; queue:work finishes the in-flight job before exiting; an erasure can take up to an hour.
stopwaitsecs=3700
redirect_stderr=true
stdout_logfile=/var/log/catalyst/erasure-worker.log
stdout_logfile_maxbytes=10MB
stdout_logfile_backups=5
```

**`numprocs=1` is deliberate**: two erasures never run side by side, and the one rare race (a second click resuming a claim while a worker is between its claim and its run) cannot happen with one worker.
`supervisorctl reread && supervisorctl update && supervisorctl start catalyst-erasure-worker:*`, then `supervisorctl status` must show it `RUNNING` **before** the flag is turned on.

**Rule (Q10): no deploy and no `queue:restart` while an erasure is claimed.** `queue:restart` asks every worker to exit after its current job; `stopwaitsecs=3700` lets a running erasure finish, but a
deploy replaces the code under a job that holds the old classes. Check first: `select count(*) from users where erasure_started_at is not null and erased_at is null;` must be 0.

**Local development** (`composer dev` runs only the default listener): to see an Erase run locally, start `php artisan queue:work database_erasure --queue=erasure --tries=1 --timeout=3600` in a second
terminal. Without it the job waits in the `jobs` table and the page says "Waiting for the erasure worker to pick it up" (after an hour: that the worker may be down).

### 2b. The AI worker (PL-9.1, a third supervisor program; only where `ai_enabled` is used)

One AI draft can take minutes, and the default worker does one job at a time: a draft there would hold up every mail. So the job `WriteAiDrafts` has its own connection, queue and program.

- **Connection** `database_ai` (`config/queue.php`): the same `jobs` table, queue name `ai`, **`retry_after` 700** (above the job's 600 s, or a run would be delivered, and paid, twice).
- **The job**: `tries` 1, `timeout` 600, `failOnTimeout`. It makes its one second attempt itself, inside the money set aside for the run.

`/etc/supervisor/conf.d/catalyst-ai-worker.conf`:

```ini
[program:catalyst-ai-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/catalyst/apps/api/artisan queue:work database_ai --queue=ai --tries=1 --timeout=600 --max-time=3600 --memory=512
directory=/var/www/catalyst/apps/api
user=www-data
numprocs=1
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
; let a draft that is being written finish
stopwaitsecs=650
redirect_stderr=true
stdout_logfile=/var/log/catalyst/ai-worker.log
stdout_logfile_maxbytes=10MB
stdout_logfile_backups=5
```

`supervisorctl status` must show it `RUNNING` before the flag is turned on. Without it a run waits, and `ai:sweep` closes it as "not started" after 15 minutes; it then cost nothing. **The file above was not tried on a
server.** A deploy while a draft is being written: the run may end as `worker_stopped` and then counts with its highest possible cost.

**Local development:** `php artisan queue:work database_ai --queue=ai --tries=1 --timeout=600` in a second terminal.

## 3. systemd (alternative, if supervisord isn't installed)

`/etc/systemd/system/catalyst-worker.service`:

```ini
[Unit]
Description=Catalyst Engine queue worker
After=network.target redis-server.service

[Service]
User=www-data
WorkingDirectory=/var/www/catalyst/apps/api
ExecStart=/usr/bin/php artisan queue:work --memory=768 --tries=3 --max-time=3600
Restart=always
RestartSec=3
# SIGTERM lets the in-flight job finish; allow a worst-case decode:
TimeoutStopSec=120

[Install]
WantedBy=multi-user.target
```

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now catalyst-worker
sudo systemctl status catalyst-worker
```

Pick **one** of §2/§3 — never both (two supervisors fighting over restarts).

---

## 4. Deploy hook (required, every deploy)

Workers resolve Job classes at boot and hold them in memory. After every code
deploy, tell running workers to exit after their current job (the supervisor
restarts them on the new code):

```bash
php artisan queue:restart
```

Skipping this runs **stale job code** until the next `--max-time` recycle —
a classic source of "the fix is deployed but the bug still happens" confusion.

This also restarts `catalyst-erasure-worker` (§2a) once its in-flight job is done. **Never run it while an erasure is claimed** (the check is in §2a).

---

## 5. Troubleshooting

**Symptom: portfolio image stuck at "Processing…" / bulk invite stuck at 0%.**

```bash
# 1. Is a worker alive?
sudo supervisorctl status catalyst-worker:*     # or: systemctl status catalyst-worker
ps aux | grep "queue:work"

# 2. Is work piling up? (QUEUE_CONNECTION=redis, the default)
php artisan tinker --execute="echo Redis::connection()->llen('queues:default');"
#    (QUEUE_CONNECTION=database instead:)
php artisan tinker --execute="echo DB::table('jobs')->count();"

# 3. Did jobs crash out?
php artisan queue:failed
```

- **Worker down, jobs queued** → start the worker; the backlog drains and
  stuck items resolve on their own (a stuck-`processing` portfolio item flips
  to `ready` with no re-upload needed).
- **Worker up, queue empty, item still `processing`** → the job was lost
  (dispatched before the worker existed on a queue that was since flushed,
  dispatched under a different `QUEUE_CONNECTION`, or — pre-July-2026 fix —
  the worker was killed mid-job by an OOM fatal / timeout, which `catch
(Throwable)` cannot see). Recover with:

  ```bash
  php artisan portfolio:retry-stuck --dry-run    # read the list first
  php artisan portfolio:retry-stuck              # re-dispatch the jobs
  # add --include-failed to also retry items already marked `failed`
  # (only after the underlying cause is fixed)
  ```

  The job is idempotent on re-run, so this is always safe. Delete + re-upload
  by the creator remains the fallback of last resort.

- **Jobs in `queue:failed`** → `php artisan queue:failed` shows the exception;
  `php artisan queue:retry <id>` re-runs after fixing the cause. Since the
  July 2026 hardening, `ProcessPortfolioImageJob` declares `$tries = 3` /
  `$timeout = 240` / `backoff = 30`, raises `memory_limit` to 768M at runtime,
  and its `failed()` hook flips the item to `failed` when the queue gives up —
  an uncatchable worker kill can no longer strand an item at `processing`
  forever. Soft decode failures are also logged now
  (`Portfolio image processing failed`, in `laravel.log`).

---

## 6. Related

- [`deploy-log.md`](deploy-log.md) — **the authoritative record of what production
  runs and when.** This file is the _procedure_; that one is the _history_. Every
  deploy run against §8's checklist gets an entry there.
- `local-dev.md` §7 — the local counterpart (why `pnpm dev` spawns a worker,
  sync-queue behaviour in tests, stale-job cleanup after `db:reset`).
- `docs/reviews/ah-004-portfolio-overhaul-plan.md` §6 — the 50 MP cap ↔ worker
  memory matched pair.
- `docs/tech-debt.md` — "Completeness-formula changes need a manual
  `creators:recompute-completeness` run": a **separate** post-deploy artisan
  step (one-shot, idempotent), not a worker concern, listed here so deploy
  checklists find both.

---

## 7. The scheduler (`schedule:run`) — required, separate from the worker

The queue worker (§1–§6) drains jobs that have **already been dispatched**. It
does **not** trigger time-based commands. Those are registered in
`apps/api/bootstrap/app.php` via `withSchedule()` and only fire if Laravel's
scheduler runs once a minute:

| Command                           | Cadence   | What it does when it fires                                                             |
| --------------------------------- | --------- | -------------------------------------------------------------------------------------- |
| `messages:send-digest`            | `daily()` | Queues the daily unread-messages digest (Sprint 11, D-9).                              |
| `boards:scan-overdue`             | `daily()` | Fires overdue board events (Sprint 12 Chunk 3, D-5; class `ScanOverdueAssignments`).   |
| `creators:send-incomplete-nudges` | `daily()` | The incomplete-creator nudge — **a no-op until the flag is enabled** (see below).      |
| `push:prune-deliveries`           | `daily()` | Deletes `push_deliveries` rows older than 90 days (AH-102b); see the manual run below. |

**Without `schedule:run`, none of these ever fire** — the incomplete-creator
nudge will silently never send even after the flag is flipped ON. This is the
scheduler's equivalent of the §1 "no worker → nothing sends" incident.

**`push:prune-deliveries` (AH-102b) — retention for the push delivery log.** The table only grows while pushes are sent, so a
dead scheduler is harmless at first and visible later. It can be run by hand at any time, and a dry-run deletes nothing:

```
php artisan push:prune-deliveries --dry-run          # reports how many rows it would delete
php artisan push:prune-deliveries --days=90          # the default; --days must be 7 to 3650
```

It deletes oldest-first in chunks of 5,000, at most `--limit` rows (default 100,000) per run, so a large backlog drains over
successive daily runs. **The footer is the instrument:** admin → Operations → Push deliveries shows the stored row count and
the oldest row's date. An oldest date well past 90 days means the prune is not running; run `supervisorctl status laravel-schedule` (§7.1) first.

### 7.1 The scheduler process (production: supervisor `schedule:work`)

**Production runs the scheduler as a supervisor program, `laravel-schedule`, which runs `php artisan schedule:work`**
(read back 2026-10-12: RUNNING, uptime 41 days; `queue:work` runs beside it as `laravel-queue`). `schedule:work` is a
long-running command that starts a fresh `schedule:run` **every minute** and lets Laravel decide which commands are due, so a
new `->daily()` entry in `bootstrap/app.php` is picked up by the next minute's run **with no scheduler restart**.

```sh
supervisorctl status laravel-schedule     # expect RUNNING, with an uptime
php artisan schedule:list                 # the registered commands and their next due time
```

Run it with the **same `.env` as the API + worker** (same DB, same `QUEUE_CONNECTION`): the scheduled commands only
_queue_ Mailables, so the §1 worker must also be running for anything to be delivered. The container's `cron` program
is running too, but it is **not** the scheduler: a `schedule:run` line in any crontab would run every daily command
**twice** (see the pre-flight read in `deploy-ah099-ah103.md`, P7).

**Alternative, for a host with no supervisor:** one cron line, every minute (`crontab -e` as `www-data`, or a file in
`/etc/cron.d/`):

```cron
* * * * * cd /var/www/catalyst/apps/api && php artisan schedule:run >> /dev/null 2>&1
```

### 7.2 systemd timer (alternative, for a host with neither supervisor nor cron)

`/etc/systemd/system/catalyst-scheduler.service` + `.timer`:

```ini
# catalyst-scheduler.service
[Unit]
Description=Catalyst Engine scheduler tick

[Service]
Type=oneshot
User=www-data
WorkingDirectory=/var/www/catalyst/apps/api
ExecStart=/usr/bin/php artisan schedule:run
```

```ini
# catalyst-scheduler.timer
[Unit]
Description=Run the Catalyst scheduler every minute

[Timer]
OnCalendar=*-*-* *:*:00
AccuracySec=1s

[Install]
WantedBy=timers.target
```

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now catalyst-scheduler.timer
sudo systemctl list-timers catalyst-scheduler.timer
```

Pick **one** scheduler (supervisor `schedule:work`, cron, or the timer) — never more than one, or every daily command fires twice.

### 7.3 First-enable procedure for the incomplete-creator nudge

The nudge command runs daily but is gated by the `incomplete_creator_nudge_enabled`
Pennant flag (default **OFF** — see `docs/feature-flags.md`). To turn it on
safely:

1. **Preview volume (mutates nothing, ignores the flag):**

   ```bash
   php artisan creators:send-incomplete-nudges --dry-run
   # → [dry-run] would send N nudge(s): verify=X, finish=Y (cap 50). No changes made.
   ```

   The `(cap 50)` is the **per-run limit** — the command sends at most 50
   nudges per run by default, **oldest-first** (by `creators.created_at`), so a
   large backlog drains deterministically over successive daily ticks rather
   than blasting everyone on the first enable. Override with `--limit=N` (e.g.
   `--dry-run --limit=200` to preview a larger drain). `--limit=0` or a
   non-numeric value fails loudly (exit non-zero, nothing sent).

2. **Read the counts.** `verify` = unverified self-serve creators sitting
   incomplete 48h+; `finish` = verified-but-incomplete. If the numbers look
   sane (no surprise backlog spike), proceed. If the total is far above the cap
   and you want a slower drain, leave the default; to drain faster, raise
   `--limit` (the scheduled command uses the default cap — change it there only
   if you deliberately want a bigger daily batch).
3. **Flip the flag ON** from the admin **Feature-flags** page ("Incomplete-creator
   nudge"). A reason is **mandatory** and is written to the audit log
   (`feature_flag.toggled`).
4. The next daily tick sends up to the cap (oldest-first) and stamps
   `creators.incomplete_nudge_sent_at` on **only** the creators it sent to — the
   once-only guard. Anyone over the cap is untouched and picked up by the next
   run. A second run over the same set sends zero. Confirm the worker (§1) is
   draining the mail queue.

To pause it again, flip the flag OFF from the same page (again with a reason).
Already-stamped creators are never re-nudged regardless.

> **Deploy-note territory (template Part 2).** Production needs a running scheduler
> (supervisor `laravel-schedule`, §7.1) alongside the queue worker. The two
> pending one-shot commands (`creators:recompute-completeness` and any future
> backfill) are _manual_ post-deploy steps and are **not** on the scheduler —
> don't conflate them with the scheduler.

### 7.4 First-enable ritual for the two jobs-board mail flags (AH-059)

The Jobs Board arc ships **both** of its mail flags OFF and arms them **together, once**,
as a single deliberate act that is **separable from the deploy** and later than it. The
rationale, the off-state contracts and the disarm semantics live in
[`docs/feature-flags.md`](../feature-flags.md) ("The jobs-board arc's combined first-enable
ritual"). This is the operator's short form.

**Preconditions.** The worker is running **and has been restarted since the deploy** (§4) —
the arc carries new mailable classes and new `lang/**` copy, and a worker caches
translations in memory. **No scheduler dependency**: every trigger is a user action or the
terminal-flip job, so §7's scheduler is irrelevant here.

1. **Preview the one flag that can be previewed** (pure read, ignores the flag):

   ```bash
   php artisan campaigns:preview-job-notifications {campaign-ulid} --dry-run
   # → would notify N, would remain M   (cap 50 per run, oldest-roster-first)
   ```

   `N` is how many of the live creator base (~279) the next listing flip mails. Read it
   before flipping, not after.

2. **`application_notifications_enabled` has no preview** — its volume is human-driven.
   The one shape worth knowing: `campaign_application.submitted` fans to **every admin and
   manager of the agency**, once per application.

3. **Arm both from the admin Feature-flags page**, `job_posted_notifications_enabled`
   first. A reason is mandatory on each; both are written to the audit log as
   `feature_flag.toggled`.

4. **⚠ Read both flags back — do not assume the click landed.** This step exists because of
   a real incident (AH-059 §2): an hour was spent chasing a "broken" mail path when the flag
   had simply never been armed.

   ```bash
   php artisan tinker --execute="\
     dump(Laravel\Pennant\Feature::active('job_posted_notifications_enabled'), \
          Laravel\Pennant\Feature::active('application_notifications_enabled'));"
   ```

   Both must be `true`.

5. **Watch, in this order:** the log (the fan-out reports `enabled/notified/remaining`; the
   applications notifier now logs one line per emission decision naming type, recipient
   count and flag state), the queue depth (§5 — it should drain, not grow), `failed_jobs`
   for `JobPostedMail` / `Application*Mail`, and then one real delivered mail rendering in
   the recipient's locale.

**To pause.** Flip either flag OFF, with a reason. Both go fully inert; in-app notifications
keep writing (by design). Nothing already sent is recalled, and the fan-out's once-per
`(campaign, creator)` stamps are not cleared — a re-arm never re-notifies the same person.

---

### 7.5 First-enable ritual for push notifications (AH-102)

`push_notifications_enabled` ships **OFF** and is armed as a deliberate act, **separable from the deploy** and later than
it. Registration of device tokens works the whole time; only _sending_ waits. The flag's arming conditions are in
[`docs/feature-flags.md`](../feature-flags.md); this is the operator's short form.

**Preconditions.** The worker is running **and was restarted after the AH-102 deploy** (§4 — the deploy adds
`SendPushNotificationJob`, and the job runs on the **default** queue, the only one the production worker consumes).
`CACHE_STORE` is an atomic store (the per-thread throttle uses `Cache::add`). No scheduler dependency.

1. **Credential smoke, on the server:** `php artisan push:test --validate-only` → `Credential OK`. This decodes
   `FCM_SERVICE_ACCOUNT_JSON_B64`, does the OAuth exchange and asks the provider to validate a request for a
   placeholder token. Anything else is a `config_error` / `retryable` / `rejected` line — read the code, do not arm.
2. **One real push to a named test account** that has a registered Android token:
   `php artisan push:test --user=<id> --dry-run` (prints the token ids), then `php artisan push:test --user=<id>`.
   Confirm it displays on the lock screen with neutral copy, in the account's language.
3. **Arm:** admin → Feature flags → `push_notifications_enabled` ON, **before** the first push-capable store build
   ships to users.
4. **Watch:** the log lines `push.delivery` (info) and `push.config_error` / `push.delivery_rejected` /
   `push.delivery_retryable` (error). A burst of `config_error` means the credential or project is wrong — flip the flag
   OFF. Nothing logs a token or message text.

**To pause.** Flip the flag OFF. The dispatcher returns immediately; jobs already queued still run (they re-check token
liveness first). In-app notifications and token registration are unaffected. Nothing already sent is recalled.

---

## 8. Deploy order (the checklist)

> **Why this lives here.** We chose to extend this runbook with the deploy
> checklist rather than spin up a separate `production-deploy.md` — deploy,
> worker, and scheduler ops are one operational surface, and a single file
> means an operator finds every obligation in one place. This section is the
> concrete procedure behind `PROJECT-WORKFLOW.md` §5.40 (Production-data
> safety). **We are live** — treat every deploy carrying a migration, backfill,
> or one-shot command as capable of destroying irreplaceable data.

### 8.0 Where a deploy comes from — GitHub `main` is NOT the deploy source

> **Recorded 2026-10-17 (reported by Pedram; not read from the Bitbucket or Netlify settings by the assistant).**

- **GitHub is the development remote only.** Pushing to `origin/main` on GitHub **never deploys anything**, for the API or for either SPA.
- **The deploy source is a Bitbucket mirror.** Pedram's colleague mirrors GitHub → Bitbucket and **deploys from Bitbucket**: the API
  and both SPAs (main, admin). So a deploy has two human steps after a push: the mirror, then the colleague's deploy.
- **What this means for the log.** A push is not a deploy (as before), and now a **mirrored** commit is not a deploy either. The
  `Range` in a deploy-log entry must name the SHA that was actually deployed from Bitbucket (SHAs are identical across a git mirror),
  and the colleague, not the pusher, decides when that is.
- **What this closes.** The 2026-10-13 note "how the Netlify deploy is triggered, and whether it follows `main` automatically, is not read" is
  **closed**: the SPAs are Netlify-hosted sites, but their deploy follows the Bitbucket deploy path above, not a push to GitHub. Whether
  a Netlify site builds from Bitbucket directly or the colleague publishes the build is the colleague's mechanism and is **not read**; it
  does not change any step below, so it is no longer an open prerequisite.
- **Before asking for a deploy, tell the colleague** the target SHA, the named steps (`queue:restart`, any one-shot command, any
  migration), and whether a native build is needed.

Run these steps **in order**. Do not skip step 1.

1. **Manual DB snapshot — and verify it completed before proceeding.** Take an
   RDS snapshot (or the equivalent for the live DB) and **wait for it to report
   `available`**. A snapshot that is still `creating` is not a safety net. Record
   its identifier — it goes in the deploy record (step 6) and is what you restore
   from if step 2 or 4 goes wrong. **Never** proceed to a migration on the word
   of a snapshot you have not seen finish.
2. **Deploy the code, then `php artisan migrate`.** The code deploy includes
   `composer install --no-dev` — **install hooks verified inert, see the
   2026-08-11 incident** (`post-install-cmd`/`post-update-cmd`/`post-autoload-dump`
   pinned by `tests/Feature/Core/ComposerInstallHooksTest.php` to never call
   `key:generate` or touch `.env`; that install hook rotating the live `APP_KEY`
   on every deploy is exactly what happened before the pin existed). Migrations
   are additive-first (§5.40); a deploy should not carry a destructive migration
   without a separately-reviewed plan. Read the output — confirm the exact
   migration range that ran.
   **Migrations are schema-only by standing rule; any data step is a named
   command in the deploy-log entry** — so if a deploy's stated data change does
   not appear as a command in step 4, something is wrong and this is where to
   stop and find out.
3. **Infra changes** — the scheduler (§7: supervisor `schedule:work`), env
   var changes, worker (re)starts (§4 deploy hook). Apply these before running
   any command that depends on them.
4. **One-shot commands** — each with `--dry-run` first **where supported**: run
   the dry-run, **read the output**, confirm the counts/rows look sane, then run
   for real. One command at a time; do not batch-fire.
5. **Smoke-verify** — `GET /up` returns **200**, and **one authenticated request
   succeeds** (log in / hit an authed endpoint). If either fails, stop and
   assess before considering the deploy done.
6. **Record the deploy in [`deploy-log.md`](deploy-log.md)** — date, migration
   range (from step 2), snapshot ID (from step 1), every command run (from step
   4), the verification results (step 5), and anything unexpected. **That file is
   the single authoritative record of what production runs**; do not record deploy
   state in the resumption template or anywhere else, because a fact kept in two
   places goes stale in one of them. Open the entry **before** you start and fill
   it as you go — the snapshot ID is wanted before the migration runs, not after.

### 8.1 First concrete instance — the current pending-deploy list

> **⚠ Superseded, kept as the worked example (2026-07-29).** This list shipped: prod
> `migrate:status` reports the AH-033–041 range and AH-048's column **Ran**, and both
> one-shot commands are closed. **The next real deploy is [§8.3](#83-the-jobs-board-arc--the-single-deploy-ah-053--ah-059)** — the Jobs Board arc as one
> unit. This section stays because it is the checklist worked through end to end on a
> real deploy, which is worth more than a deleted section.

The pending-deploy obligations carried in `RESUMPTION-TEMPLATE.md` Part 2, mapped
onto the checklist above:

1. **Snapshot** — take it, wait for `available`, record the ID.
2. **`php artisan migrate`** — this range carries the \*\*AH-033–AH-041 migrations
   - the AH-041 board backfill** (default-name-only rename predicate,
     agency-rename-survives test — see §5.40) and **AH-048's additive-nullable
     `creators.incomplete_nudge_sent_at` column\*\* (metadata-only `ADD COLUMN`, no
     backfill, no index).
3. **Infra** — install the **`schedule:run` cron/timer** (§7) if not already
   present, so `messages:send-digest`, `boards:scan-overdue`, and
   `creators:send-incomplete-nudges` actually fire.
4. **One-shot commands** (each `--dry-run` first, read, then real):
   - `php artisan creators:recompute-completeness` (AH-026 D5) — idempotent; a
     second run reports 0 changes.
   - `php artisan campaigns:advance-contractless-accepted` (AH-042 D4) —
     idempotent; scoped to `accepted` + `requires=false`.
   - The incomplete-creator nudge is **NOT** a one-shot here — it is a flag flip
     (§7.3), done from the admin after the dry-run count looks sane. Not on this
     list; noted so it isn't run as a command by mistake.
5. **Smoke-verify** — `/up` 200 + one authenticated request.
6. **Record** — date, the AH-033–041 + AH-048 migration range, the snapshot ID,
   and the two one-shot commands run.

### 8.2 Backup/restore posture — honest audit (standing open item, owned by Pedram)

The checklist above assumes a working snapshot-and-restore path. That assumption
is **currently unverified**:

- **RDS automated snapshots** — assumed enabled; **not confirmed** on this
  deployment.
- **PITR (point-in-time recovery) retention** — retention window **not
  confirmed**.
- **A tested restore** — **never rehearsed.** A snapshot you have never restored
  from is a hope, not a backup.

Until a restore has been rehearsed **once**, end-to-end (snapshot → restore to a
scratch instance → verify data integrity), the §5.40 production-data-safety
standard is **incomplete** and every deploy should lean even more conservatively.
This is a standing open item owned by Pedram, mirrored in
`RESUMPTION-TEMPLATE.md` Part 2 → Open threads.

### 8.3 The Jobs Board arc — the single deploy (AH-053 → AH-059)

**The arc deploys as ONE unit.** Five chunks were built and pushed incrementally with the
deploy held throughout, precisely so this could be one operation: chunk 1/2 (AH-053/AH-054 —
brand floor, brand logo pipeline, campaign listing fields + the Settings toggle), chunk 3
(AH-056 — the creator board, apply, the job-posted fan-out), the eyes-on fix pass (AH-057 —
zero backend diff), chunk 4 (AH-058 — the agency Applications tab, accept, reject, terminal
auto-reject), and chunk 5 (AH-059 — the eyes-on fixes, the board Applications column,
lifecycle reflection, the full-loop E2E, this close-out). **Do not ship a subset.** A partial
deploy produces half-states nobody designed: a listable campaign with no board to list it on,
or a board whose applications no agency can answer.

Run §8's checklist. The arc-specific content of each step:

1. **Snapshot** — take it, wait for `available`, record the ID. Non-negotiable: step 2 carries
   two `CREATE TABLE`s whose `down()` is **lossy** (see below).

2. **`php artisan migrate`** — **four migrations**, all additive, all from chunks 1–3;
   **chunks 4 and 5 add none**:

   | Migration                                                   | Chunk       | What it does                                                        |
   | ----------------------------------------------------------- | ----------- | ------------------------------------------------------------------- |
   | `2026_07_27_100000_add_jobs_board_listing_to_campaigns`     | AH-054 (c2) | Six nullable columns + one boolean defaulting `false`. No backfill. |
   | `2026_07_27_110000_create_campaign_applications_table`      | AH-056 (c3) | New table. **`down()` is lossy.**                                   |
   | `2026_07_27_110001_create_campaign_job_notifications_table` | AH-056 (c3) | New table (the once-per-pair fan-out stamp). **`down()` is lossy.** |
   | `2026_07_27_110002_add_listed_at_to_campaigns`              | AH-056 (c3) | One nullable timestamp. No backfill.                                |

   No existing row is read or rewritten by any of the four. **Rollback honesty:** dropping the
   two new tables destroys every application and every notification stamp — after creators have
   applied, a rollback is a data-loss event, not a revert. Restore from step 1's snapshot
   instead.

3. **Infra — the queue-worker restart is MANDATORY on this deploy**, not optional and not
   "if convenient" (§4). The arc carries four new mailable classes and new `lang/**` copy
   across 24 locales; a long-running worker caches translations in memory and will keep
   sending the old (here: missing-key) bodies until it is bounced. No cron/scheduler change:
   nothing in the arc is scheduled.

4. **One-shot commands — the arc has none.** One **pre-deploy read** applies if it was never
   run: `php artisan brands:audit-floor` (AH-053) — a pure read reporting how many brands each
   completeness floor field blocks, run **before** shipping, because AH-053 makes an incomplete
   brand's next edit 422. Nothing is backfilled either way.

5. **Smoke-verify** — `/up` 200, one authenticated request, plus two arc-specific reads that
   cost nothing and prove the deploy landed intact:
   - A creator's **Jobs** page loads and is **empty** (no campaign is listed yet — see the T+0
     note below). An empty board is the correct result here, not a failure.
   - A campaign's **Settings** tab renders the "List on jobs board" toggle, and the campaigns
     **list** page renders its listing switch (AH-059 D3). Do not flip either during smoke —
     the first real listing is a product decision, and with the flags OFF it would be a silent
     one.

6. **Record it in [`deploy-log.md`](deploy-log.md)** — the entry for this deploy is **already
   open** at the top of that file, pre-filled with the range, the AH entries, the four migrations
   and the obligations above, and marked `PENDING`. Fill the blanks as you go (snapshot ID before
   step 2, the `brands:audit-floor` number, the verification results, the worker restart, and the
   "anything unexpected" field), then flip its status to `DEPLOYED`. That file is the single
   authoritative record of what production runs.

**The flag ritual is NOT part of this deploy.** Both jobs-board mail flags ship and stay OFF.
Arming them is §7.4, done when Pedram chooses, and the deploy is complete and correct without
it.

**Why T+0 is quiet.** At deploy, **zero campaigns are listed** — `listed_on_jobs_board` is a
new column defaulting `false` and no operator has ever flipped it, because the surfaces that
flip it are in this same deploy. So the board is empty, no fan-out has a recipient, no
application exists to answer, and every path the arc adds is inert until an operator lists a
campaign. That is the arc's primary containment, and it is a fact about the data, not a hope.
