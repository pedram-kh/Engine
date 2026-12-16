#!/bin/zsh
# The picture user guide of the Production Line (docs/user-guide/): ONE command makes every picture and every description again.
#
#   apps/main/tools/user-guide/make.sh      every screen built so far; red if a screen of a built stage has no picture (screens.mjs DONE),
#                                           the stages not built yet are named as missing (ruling 8 of 2026-12-15: three batches)
#   UG_ONLY=05-06,07-05 make.sh             only those screens, while building them; not the run that counts (coverage is not stopped)
#   UG_PROBE=1 make.sh                      also lists, per screen, the controls that have no number and no "Also" line
#   make.sh --stage 03                      only the screens of stage 03 built so far (a helper's turn; not the run that counts)
#   make.sh --busy                          says whether a run holds the guide's lock, and returns at once (0 free, 1 busy)
#   UG_TOOLS=<folder> make.sh               runs a copy of these scripts from that folder (a break-revert of a check)
#
# ONE RUN AT A TIME (Pedram's ruling of 2026-12-16, lock.zsh): a run takes the guide's lock first; a second run waits for the first
# to finish (it does not start beside it and does not fail). A helper's test runs take the same lock through lock.sh. The memory
# pressure is printed at the start and the end, with the run's time (go back to fewer helpers when it is yellow or red, or when a
# run takes more than twice its usual time).
#
# What it does, in order, in the foreground (one run at a time):
#   1. refuses unless the walk's AI check says "fake", the walk is down, and the guide's ports and container names are free;
#   2. makes a private folder (mode 700) with a fresh password and fresh secrets, never printed;
#   3. starts THREE THROWAWAY CONTAINERS OF ITS OWN (ug-pg17, ug-mail, ug-minio; ports 55600, 1130/8130, 9230), never the walk's and
#      never a catalyst-* one, from images already on this Mac (--pull=never);
#   4. builds the database guide_e2e (migrate:fresh), starts the API, one queue worker, the main app, the portal and
#      the admin app, pids recorded;
#   5. runs the checks (the marker colour, the coverage), then for each step of the example: brings it there (walk:seed-guide
#      --until=<step>), takes the pictures that need that step; writes the READMEs;
#   6. at the end, ALSO WHEN IT FAILS: stops what it started (by recorded pid and its children), removes the three containers and the
#      private folder. Logs stay in $UG_LOGS (default /tmp/user-guide-logs) for the next look; they hold no password.
# Rulings R1 and R2 of 2026-12-15 (docs/user-guide/PLAN.md). The walk (~/pl8-walk, pl8_walk, its password, its key files) is never touched.
set -u
setopt pipefail
REPO=${0:A:h:h:h:h:h}
TOOLS=$REPO/apps/main/tools/user-guide
WALK=$HOME/pl8-walk
LOGS=${UG_LOGS:-/tmp/user-guide-logs}
DB=guide_e2e
PG_PORT=55600 SMTP_PORT=1130 MAILUI_PORT=8130 S3_PORT=9230
CONTAINERS=(ug-pg17 ug-mail ug-minio)
die() { print -r -- "STOP: $*"; exit 1 }

# ---- 1. The lock, then the refusals --------------------------------------------------------------------------------------
source $TOOLS/lock.zsh
UG_STAGE=
case "${1:-}" in
  '') ;;
  --busy) if [[ -d $UG_LOCK ]] && ug_alive; then print -r -- "BUSY  $(ug_holder)"; exit 1; fi; print FREE; exit 0 ;;
  --stage) [[ ${2:-} == <-> && ${#2} == 2 && $# == 2 ]] || die "usage: make.sh --stage NN"; UG_STAGE=$2 ;;
  *) die "usage: [UG_ONLY=<ids>] [UG_PROBE=1] make.sh [--stage NN | --busy]" ;;
esac
trap ug_release EXIT
trap 'exit 130' INT TERM
ug_acquire "make.sh${UG_STAGE:+ --stage $UG_STAGE}${UG_ONLY:+ UG_ONLY=$UG_ONLY}"
print -r -- "Memory pressure at the start: $(ug_pressure)"
[[ "$($WALK/which-ai.sh 2>/dev/null)" == fake ]] || die "the walk's AI check does not say \"fake\"."
if [[ -r $WALK/logs/pids.txt ]]; then
  while read -r name pid rest; do
    [[ -n "${pid:-}" ]] && kill -0 "$pid" 2>/dev/null && die "the walk is up ($name). Stop it with ~/pl8-walk/stop.sh first."
  done < $WALK/logs/pids.txt
fi
for port in 8000 5173 5174 5175 $PG_PORT $SMTP_PORT $MAILUI_PORT $S3_PORT; do
  lsof -nP -iTCP:$port -sTCP:LISTEN >/dev/null 2>&1 && die "port $port is in use. Nothing was started."
done
for c in $CONTAINERS; do
  docker container inspect $c >/dev/null 2>&1 && die "a container named $c exists already. Nothing was started."
done
ps -axo command | grep -E 'vendor/bin/pest|phpunit|vitest|playwright' | grep -vq grep && die "another test run is alive. One run at a time."

# ---- 2. Private folder, secrets -----------------------------------------------------------------------------------------
PRIV=$(mktemp -d) || die "no private folder"
chmod 700 $PRIV
# The guide's scripts as they are now: a copy, so a helper writing its stage file meanwhile does not change this run (three helpers).
# (`UG_TOOLS`: another copy of them, for a break-revert of a check, so the scripts themselves are never broken.)
cp -R ${UG_TOOLS:-$TOOLS}/. $PRIV/tools || die "the guide's scripts could not be copied"
mkdir -p $LOGS
: > $PRIV/pids
STARTED=0
cleanup() {
  local code=$?
  kids() { for c in $(pgrep -P "$1" 2>/dev/null); do kids "$c"; print "$c"; done }
  while read -r name pid; do
    [[ -n "${pid:-}" ]] || continue
    for d in $(kids "$pid"); do kill -TERM "$d" 2>/dev/null; done
    kill -TERM "$pid" 2>/dev/null
  done < $PRIV/pids
  (( STARTED )) && for c in $CONTAINERS; do docker rm -f $c >/dev/null 2>&1 && print "removed container $c"; done
  rm -rf $PRIV
  print -r -- "Memory pressure at the end: $(ug_pressure). The run took ${SECONDS%.*} s."
  ug_release
  (( code == 0 )) && print "Guide run finished." || print "Guide run FAILED (code $code). Logs: $LOGS"
  exit $code
}
trap cleanup EXIT
trap 'exit 130' INT TERM
rnd() { openssl rand -hex "$1" }
rnd 16 > $PRIV/pw                 # the guide's one password for every account of guide_e2e; read only through the file
DBPW=$(rnd 16) S3USER=ug$(rnd 6) S3PW=$(rnd 16) APPKEY="base64:$(openssl rand -base64 32)" HMAC=$(rnd 32)
# The test-helper token of this run (batch C): it opens the product's own test-only routes (`/api/v1/_test/*`, local only) on the
# guide's own API, from which the script takes the two-step sign-in code of Ada and Pat, as the product's end-to-end tests do. Kept
# in the private folder, given to the script by its path, never printed.
TESTTOKEN=$(rnd 32)
print -r -- $TESTTOKEN > $PRIV/test-token

# ---- 3. The guide's own containers ----------------------------------------------------------------------------------------
STARTED=1
docker run -d --pull=never --name ug-pg17 -e POSTGRES_USER=ug -e POSTGRES_PASSWORD=$DBPW -e POSTGRES_DB=$DB \
  -p 127.0.0.1:$PG_PORT:5432 postgres:17-alpine >/dev/null || die "the database container did not start"
docker run -d --pull=never --name ug-mail -p 127.0.0.1:$SMTP_PORT:1025 -p 127.0.0.1:$MAILUI_PORT:8025 axllent/mailpit:latest >/dev/null \
  || die "the mail container did not start"
docker run -d --pull=never --name ug-minio -e MINIO_ROOT_USER=$S3USER -e MINIO_ROOT_PASSWORD=$S3PW -e MINIO_DEFAULT_BUCKETS=ug-media \
  -p 127.0.0.1:$S3_PORT:9000 bitnamilegacy/minio:latest >/dev/null || die "the store container did not start"
for i in {1..60}; do docker exec ug-pg17 pg_isready -U ug -d $DB >/dev/null 2>&1 && break; sleep 1; done
for i in {1..60}; do curl -sf http://127.0.0.1:$S3_PORT/minio/health/live >/dev/null && break; sleep 1; done
for i in {1..60}; do curl -sf http://127.0.0.1:$MAILUI_PORT/api/v1/info >/dev/null && break; sleep 1; done
sleep 3   # the bucket is made after the store answers

# The API's settings, for the guide's processes only (never exported into a shell): the walk's list, with the guide's values.
API_ENV=(
  APP_ENV=local APP_DEBUG=true APP_URL=http://127.0.0.1:8000 APP_KEY=$APPKEY
  DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=$PG_PORT DB_DATABASE=$DB DB_USERNAME=ug DB_PASSWORD=$DBPW
  REDIS_CLIENT=phpredis CACHE_STORE=database SESSION_DRIVER=database QUEUE_CONNECTION=database PENNANT_STORE=database
  FILESYSTEM_DISK=local MEDIA_DISK_DRIVER=s3
  AWS_ACCESS_KEY_ID=$S3USER AWS_SECRET_ACCESS_KEY=$S3PW AWS_DEFAULT_REGION=us-east-1 AWS_URL=
  AWS_BUCKET=ug-media AWS_BUCKET_MEDIA=ug-media AWS_ENDPOINT=http://127.0.0.1:$S3_PORT AWS_ENDPOINT_URL=http://127.0.0.1:$S3_PORT AWS_USE_PATH_STYLE_ENDPOINT=true
  MAIL_MAILER=smtp MAIL_HOST=127.0.0.1 MAIL_PORT=$SMTP_PORT MAIL_SCHEME= PORTAL_MAIL_CATCHER_HOST=127.0.0.1 PORTAL_MAIL_CATCHER_PORT=$SMTP_PORT
  FRONTEND_MAIN_URL=http://127.0.0.1:5173 FRONTEND_ADMIN_URL=http://127.0.0.1:5174 FRONTEND_PORTAL_URL=http://127.0.0.1:5175 APP_FRONTEND_URL=http://127.0.0.1:5173
  SANCTUM_STATEFUL_DOMAINS=127.0.0.1:5173,127.0.0.1:5174,127.0.0.1:5175,127.0.0.1:8000,localhost:5173
  SESSION_DOMAIN= SESSION_SECURE_COOKIE=false PORTAL_CODE_HMAC_KEY=$HMAC PORTAL_CODE_MIN_RESPONSE_MS=0
  FCM_SERVICE_ACCOUNT_JSON_B64= AI_PROVIDER=fake AI_MODEL= AI_ANTHROPIC_API_KEY=
  PHP_CLI_SERVER_WORKERS=4
  ADMIN_MFA_ENFORCED=false
  SUPPORT_EMAIL=support@guide.example.test
  TEST_HELPERS_TOKEN=$TESTTOKEN
)
# The support address too is the guide's own (the apps' per-environment setting, support.ts; the API's SUPPORT_EMAIL): the product's
# real one would put an address that is not an example one in the pictures (found by the stage 07 helper on 07-10, 2026-12-16).
# ADMIN_MFA_ENFORCED=false: the product's own local-only switch (config/auth.php, EnsureMfaForAdmins: it acts only when APP_ENV is
# local); the server then does not ask Pat for a second step. The admin app asks anyway (its own guard): Pat has two-step sign-in
# from the step "pool" and the script types his code (TEST_HELPERS_TOKEN above; 08-20, 10-12, 10-13; batch C).
WEB_ENV=(CATALYST_PORTAL_PORT=5175 CATALYST_PORTAL_API_PROXY_TARGET=http://127.0.0.1:8000 CATALYST_PORTAL_STORAGE_ORIGIN=http://127.0.0.1:$S3_PORT
  CATALYST_ADMIN_API_PROXY_TARGET=http://127.0.0.1:8000
  VITE_SUPPORT_EMAIL=support@guide.example.test)
artisan() { (cd $REPO/apps/api && env -u DB_URL -u AI_PRODUCTION_ROUTE_RULED "${API_ENV[@]}" php -d memory_limit=1G artisan "$@") }
start() {   # start NAME DIR ENV-ARRAY-NAME CMD...: one process, its pid recorded, its output in $LOGS/NAME.log
  local name=$1 dir=$2 envname=$3; shift 3
  (cd $REPO/$dir && exec env -u DB_URL -u AI_PRODUCTION_ROUTE_RULED "${(P@)envname}" "$@") >> $LOGS/$name.log 2>&1 &
  print "$name $!" >> $PRIV/pids
}

# ---- 4. Database and servers ---------------------------------------------------------------------------------------------
print "Database: $DB (container ug-pg17, port $PG_PORT)"
artisan migrate:fresh --force > $LOGS/migrate.log 2>&1 || die "migrate:fresh failed (see $LOGS/migrate.log)"
: > $LOGS/api.log
# The API's log passes through a filter that hides every query string: the editor's invitation page (08-02) asks the API about its
# private link (`…/invitations/preview?token=…`), and a token is never written down. The filter and the server are both recorded.
mkfifo $PRIV/api.fifo
(exec sed -l -E 's/\?[^ ]*/?(hidden)/g' < $PRIV/api.fifo >> $LOGS/api.log) &
print "api-log $!" >> $PRIV/pids
(cd $REPO/apps/api && exec env -u DB_URL -u AI_PRODUCTION_ROUTE_RULED "${API_ENV[@]}" php artisan serve --host=127.0.0.1 --port=8000 --no-reload) > $PRIV/api.fifo 2>&1 &
print "api $!" >> $PRIV/pids
start worker apps/api API_ENV php artisan queue:work --tries=1 --sleep=1
start main apps/main WEB_ENV pnpm exec vite --port 5173 --strictPort
start portal apps/portal WEB_ENV pnpm exec vite --port 5175 --strictPort
start admin apps/admin WEB_ENV pnpm exec vite --port 5174 --strictPort
for url in http://127.0.0.1:8000/up http://127.0.0.1:5173/ http://127.0.0.1:5175/ http://127.0.0.1:5174/; do
  for i in {1..90}; do curl -s -o /dev/null $url && break; sleep 1; done
  curl -s -o /dev/null $url || die "$url does not answer (see $LOGS)"
done

# ---- 5. Coverage, then each stage: move the example, take the pictures -------------------------------------------------
SHOOT=(env UG_LOGS=$LOGS UG_PROBE=${UG_PROBE:-0} UG_ONLY=${UG_ONLY:-} UG_STAGE=$UG_STAGE UG_PW_FILE=$PRIV/pw UG_TEST_TOKEN_FILE=$PRIV/test-token UG_IDS=$PRIV/ids.json UG_MAIL=http://127.0.0.1:$MAILUI_PORT UG_REPO=$REPO node $PRIV/tools/shoot.mjs)
# The coverage prints the marker colour's line first: without it the script ran nothing (it must never pass by doing nothing).
COVER=$("${SHOOT[@]}" coverage) || { print -r -- "$COVER"; die "the checks before the pictures are red (above)." }
print -r -- "$COVER"
[[ $COVER == *"Marker colour"* ]] || die "the shooting script ran nothing (no marker colour line): this run proves nothing."
STEPS=$("${SHOOT[@]}" seed-steps) || die "the shooting script could not list its steps."
[[ -n $STEPS ]] || die "no step to take pictures of: the shooting script ran nothing, or no screen is selected."
for step in ${=STEPS}; do
  print "Step $step: moving the example (database $DB)"
  artisan walk:seed-guide --until=$step --password-file=$PRIV/pw --ids=$PRIV/ids.json >> $LOGS/seed.log 2>&1 \
    || die "walk:seed-guide --until=$step failed (see $LOGS/seed.log)"
  "${SHOOT[@]}" shoot $step || die "the pictures of the step $step are red (above)."
done
"${SHOOT[@]}" readmes || die "the READMEs could not be written."
# The commit hook formats .md files; formatting them here keeps a second run identical to what is committed.
(cd $REPO && pnpm exec prettier --write --log-level warn 'docs/user-guide/**/*.md') || die "the descriptions could not be formatted."
