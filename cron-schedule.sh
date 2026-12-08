#!/bin/bash
set -euo pipefail
umask 077

# Invoke with /bin/bash: the hosting account filesystem may use noexec.
APP_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
PHP_BIN="${ACTIVEFIT_PHP_BIN:-/usr/local/php84-fpm/bin/php}"
FLOCK_BIN="${ACTIVEFIT_FLOCK_BIN:-/usr/bin/flock}"
TIMEOUT_BIN="${ACTIVEFIT_TIMEOUT_BIN:-/usr/bin/timeout}"

for executable in "$PHP_BIN" "$FLOCK_BIN" "$TIMEOUT_BIN"; do
    if [[ ! -x "$executable" ]]; then
        echo "Required cron executable unavailable: $executable" >&2
        exit 1
    fi
done
cd -- "$APP_DIR"
if [[ ! -f artisan || ! -d storage/framework || ! -w storage/framework || ! -d storage/logs || ! -w storage/logs ]]; then
    echo 'Cron requires the application and writable storage/framework and storage/logs.' >&2
    exit 1
fi

# Refuse a visibility timeout shorter than the external process bound.
"$PHP_BIN" -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if ((int) config("queue.connections.database.retry_after") < 90) {
    fwrite(STDERR, "Cron requires database queue retry_after >= 90 seconds.\n");
    exit(1);
}
'

# Scheduler and worker have separate locks: a running worker cannot skip scheduling.
(
    "$FLOCK_BIN" -n -E 75 9 || { status=$?; [[ $status == 75 ]] && exit 0; exit "$status"; }
    "$PHP_BIN" artisan schedule:run --no-interaction
) 9>storage/framework/lh-scheduler.lock >>storage/logs/scheduler.log 2>&1

(
    "$FLOCK_BIN" -n -E 75 8 || { status=$?; [[ $status == 75 ]] && exit 0; exit "$status"; }
    # One job per invocation. timeout also works when PHP has no pcntl.
    # Termination is bounded below the configured database retry_after (90s).
    "$TIMEOUT_BIN" --signal=TERM --kill-after=5s 70s \
        "$PHP_BIN" artisan queue:work database --queue=default --once \
        --sleep=0 --tries=3 --timeout=60 --memory=256 --no-interaction
) 8>storage/framework/lh-worker.lock >>storage/logs/worker.log 2>&1
