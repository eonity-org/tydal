#!/usr/bin/env bash
# TYDAL — serve a dev instance. Brings the stack up, then runs the application
# tier: on `host` topology `artisan serve` + queue + scheduler + Vite on the
# host; on `docker` topology only Vite (app/queue/scheduler are containers).
# Either way it reminds you that the scheduler daemon must stay running for the
# scheduled maintenance jobs (bootstrap/app.php). Ctrl-C stops the host
# processes (Docker keeps running). Re-running the script reloads already-running
# Docker app/queue containers so they pick up code and .env changes. Does not
# manage Ollama or seed the DB. Names and ports follow the installation (root
# .env, tools/lib/stack.lib.sh): tydal_app/:8000/tydal_vite/:3005 by default; a
# shared-infrastructure installation (configure.sh --infra=shared --name=NAME)
# starts only its own app services and needs the infrastructure stack up.
# See README.md.
set -euo pipefail

usage() {
  cat <<'EOF'
Usage: start.sh [-h|--help]

Serve a dev instance (topology-aware, no config args). Brings the stack up; on
host runs artisan serve + queue + scheduler (schedule:work) + Vite, on docker
runs only Vite (the <stack>_scheduler container runs the scheduler). Ctrl-C stops
host processes but leaves Docker running. Re-running this script reloads an
already-running Docker app + queue so code and .env changes take effect. Run
first_install.sh first to seed. See tools/deploy/README.md.

Names and ports come from the root .env written by configure.sh: by default
tydal_app / tydal_scheduler / tydal_vite, app :8000, Vite :3005. A shared-
infrastructure installation (--infra=shared --name=NAME) uses tydal_NAME_*
and offset ports, and expects the infrastructure stack to be running already.

  -h, --help   show this help and exit
EOF
}

for arg in "$@"; do
  case "$arg" in -h|--help) usage; exit 0 ;; esac
done

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT="$(cd "$SCRIPT_DIR/../.." && pwd)"
COMPOSE="$ROOT/docker-compose.yml"
. "$SCRIPT_DIR/../lib/stack.lib.sh"
stack_load "$ROOT"
VITE_CONTAINER="$(stack_container vite)"
SCHEDULER_CONTAINER="$(stack_container scheduler)"

# --- ensure Docker is running (best effort, portable) ---
if ! docker info >/dev/null 2>&1; then
  if [ "$(uname)" = "Darwin" ] && command -v open >/dev/null 2>&1; then
    echo "Starting Docker Desktop..."
    open -a Docker
    until docker info >/dev/null 2>&1; do sleep 1; done
  else
    echo "Docker does not appear to be running. Start the Docker daemon and re-run." >&2
    exit 1
  fi
fi

# Remember whether the long-running Docker application processes already exist.
# `docker compose up -d` does not restart unchanged containers, so without this
# check a start → Ctrl-C → edit .env → start cycle leaves php-fpm and the
# queue worker holding stale configuration.
RUNNING_SERVICES="$(docker compose -f "$COMPOSE" ps --status running --services 2>/dev/null || true)"
DOCKER_APP_WAS_RUNNING=false
if printf '%s\n' "$RUNNING_SERVICES" | grep -qx 'app' || \
   printf '%s\n' "$RUNNING_SERVICES" | grep -qx 'queue'; then
  DOCKER_APP_WAS_RUNNING=true
fi

if [ "$TYDAL_INFRA_MODE" = "shared" ]; then
  # Shared infrastructure: MySQL/ES/Redis/Tika belong to another stack, which
  # this script doesn't start (that stack's own start.sh / compose does).
  if ! infra_running; then
    echo "Shared infrastructure: $(infra_container mysql) isn't running." >&2
    echo "Start the infrastructure stack first (in its checkout: tools/deploy/start.sh" >&2
    echo "or docker compose up -d), then re-run this script." >&2
    exit 1
  fi
  echo "Shared infrastructure from the '$TYDAL_INFRA_STACK' stack; installation '$TYDAL_INSTALLATION' ($TYDAL_STACK)."
fi
# A shared installation on the host tier has no Compose services of its own.
if [ "$TYDAL_INFRA_MODE" != "shared" ] || \
   [ -n "$(docker compose -f "$COMPOSE" config --services 2>/dev/null)" ]; then
  stack_compose_files "$ROOT"
  docker compose "${COMPOSE_ARGS[@]}" up -d --remove-orphans
fi

# TYDIR, the Eonity account directory: people sign in to TYDAL through it
# (docs/architecture/TYDIR.md). Its database, made once (idempotent); TYDIR's
# container retries until it exists.
if [ -f "$ROOT/tydir.env" ]; then
  "$SCRIPT_DIR/tydir.sh" provision
  echo "TYDIR: $(stack_env_get TYDIR_URL "$ROOT/backend/.env") — sign in there, then Open TYDAL."
else
  echo "⚠ TYDIR isn't configured: nobody can sign in to TYDAL. Run tools/deploy/tydir.sh configure (configure.sh does it)." >&2
fi

# In the `docker` topology the app + queue run in containers, so running artisan
# serve / queue:work on the host would clash on port 8000 and fail to resolve
# DB_HOST=mysql. Detect the tier from backend/.env DB_HOST (see tier.lib.sh) and
# skip the host backend processes — only the Vite dev server stays on the host.
. "$SCRIPT_DIR/../lib/tier.lib.sh"
INFRA="$(detect_infra "$ROOT/backend/.env" "$COMPOSE")"

# --- stop backgrounded host processes on exit (no orphaned workers/serve) ---
pids=()
cleaned=0
cleanup() {
  # trap fires on INT/TERM and then again on the ensuing EXIT — run once.
  [ "$cleaned" -eq 1 ] && return
  cleaned=1
  echo
  echo "Stopping host processes..."
  # Guard the expansion: on the docker tier `pids` stays empty, and bash 3.2
  # (macOS default) treats "${pids[@]}" on an empty array as an unbound variable
  # under `set -u`, which would make the trap itself fail.
  if [ "${#pids[@]}" -gt 0 ]; then
    for pid in "${pids[@]}"; do
      kill "$pid" 2>/dev/null || true
    done
  fi
  # Vite fallback container (Docker-only hosts) — remove if it survived Ctrl-C.
  docker rm -f "$VITE_CONTAINER" >/dev/null 2>&1 || true
}
trap cleanup EXIT INT TERM

if [ "$INFRA" = "docker" ]; then
  if [ "$DOCKER_APP_WAS_RUNNING" = true ]; then
    echo "Reloading app + queue containers so code and .env changes take effect…"
    docker compose -f "$COMPOSE" restart app queue
  fi
  echo "Application tier: docker — backend (app + queue + scheduler) runs in containers at http://localhost:$TYDAL_HTTP_PORT."
  echo "Starting only the Vite dev server on the host (Ctrl-C stops it; containers keep running)."
else
  cd "$ROOT/backend"
  php -d upload_max_filesize=300M -d post_max_size=310M artisan serve --port="$TYDAL_HTTP_PORT" &
  pids+=($!)
  php artisan queue:work --timeout=300 &
  pids+=($!)
  php artisan schedule:work &
  pids+=($!)
fi

# --- scheduler notice ---
# The maintenance jobs in bootstrap/app.php only fire while a scheduler daemon
# runs `schedule:run` every minute. Say where it runs, and warn loudly if it doesn't.
echo
echo "⏱  Scheduler: resource:prune (daily 03:00), files:purge-uncommitted (daily 03:30)"
echo "   and resources:purge-drafts (hourly) run ONLY while the scheduler daemon"
echo "   (php artisan schedule:work) is running."
if [ "$INFRA" = "docker" ]; then
  if [ "$(docker inspect -f '{{.State.Running}}' "$SCHEDULER_CONTAINER" 2>/dev/null)" = "true" ]; then
    echo "   ✓ Running in the $SCHEDULER_CONTAINER container (restarts with Docker)."
  else
    echo "   ⚠ The $SCHEDULER_CONTAINER container is NOT running, so maintenance is not happening." >&2
    echo "     Re-run tools/deploy/configure.sh <ai> docker to enable it in docker-compose.yml," >&2
    echo "     or start it by hand: docker compose -f \"$COMPOSE\" up -d scheduler" >&2
  fi
else
  echo "   ✓ Started here in the background; it stops with Ctrl-C along with serve + queue."
  echo "     Keep this script running (or run 'php artisan schedule:work' yourself)."
fi
echo "   Production: a cron entry '* * * * * php artisan schedule:run' instead (DEPLOYMENT.md)."
echo

# Vite runs in the foreground; Ctrl-C here triggers the cleanup trap above.
# Docker-only host (no npm): run Vite in a disposable node container instead.
# Plain port mapping (works on every Docker install — no host-networking
# feature needed); the dev proxy's backend target moves to host.docker.internal
# because the container's own localhost:8000 is not the backend
# (frontend/vite.config.ts reads TYDAL_BACKEND_URL). Vite's own port and the
# default proxy target follow TYDAL_VITE_PORT / TYDAL_HTTP_PORT.
export TYDAL_VITE_PORT TYDAL_HTTP_PORT
if command -v npm >/dev/null 2>&1; then
  cd "$ROOT/frontend"
  npm run dev
else
  echo "npm not found on host — running Vite in a ${TYDAL_NODE_IMAGE:-node:22} container (Ctrl-C stops it)."
  # Clear any leftover container from a previous run that didn't clean up (e.g. a
  # hard kill) — otherwise `docker run --name <stack>_vite` fails with a name conflict.
  docker rm -f "$VITE_CONTAINER" >/dev/null 2>&1 || true
  docker run --rm --name "$VITE_CONTAINER" -p "$TYDAL_VITE_PORT:$TYDAL_VITE_PORT" \
    -e TYDAL_VITE_PORT="$TYDAL_VITE_PORT" \
    -e TYDAL_BACKEND_URL="${TYDAL_BACKEND_URL:-http://host.docker.internal:$TYDAL_HTTP_PORT}" \
    -v "$ROOT":/app -v tydal_npm_cache:/root/.npm -w /app/frontend \
    "${TYDAL_NODE_IMAGE:-node:22}" npm run dev
fi
