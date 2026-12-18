#!/usr/bin/env bash
# TYDIR beside this TYDAL (docs/architecture/TYDIR.md): people sign in to TYDAL
# only through TYDIR, the Eonity account directory. The other deploy scripts
# call this one; it can also be run by hand.
#
#   tydir.sh configure   write tydir.env (kept on re-runs: its keys and
#                        password stay), point backend/.env and frontend/.env
#                        at TYDIR. Run by configure.sh.
#   tydir.sh provision   create TYDIR's database and user on this stack's
#                        MySQL (idempotent). Run by start.sh.
#   tydir.sh seed        reset TYDIR's database and move TYDAL's seeded people
#                        and organizations into it (same ids and passwords),
#                        and give TYDAL its service credential. Run by
#                        first_install.sh, after TYDAL's own seeding.
#   tydir.sh image       make sure the TYDIR image exists (builds it from a
#                        TYDIR checkout while TYDIR isn't published).
#
# Settings (root .env, all optional):
#   TYDIR_IMAGE       the image (default tydir:latest)
#   TYDIR_SRC         a TYDIR checkout to build it from (default ../../TYDIR/tydir
#                     beside this checkout, when present)
#   TYDIR_PUBLIC_URL  TYDIR's address as people reach it (default
#                     http://localhost:<TYDAL_TYDIR_PORT>)
#   TYDAL_TYDIR_PORT  its port on this machine (default the app's port + 50)
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT="$(cd "$SCRIPT_DIR/../.." && pwd)"
. "$SCRIPT_DIR/../lib/stack.lib.sh"
. "$SCRIPT_DIR/../lib/tier.lib.sh"
stack_load "$ROOT"

ENV_FILE="$ROOT/backend/.env"
FRONT_ENV="$ROOT/frontend/.env"
TYDIR_ENV="$ROOT/tydir.env"
ROOT_ENV="$ROOT/.env"

die() { echo "tydir.sh: $*" >&2; exit 1; }

root_get() { stack_env_get "$1" "$ROOT_ENV"; }

TYDIR_IMAGE="${TYDIR_IMAGE:-$(root_get TYDIR_IMAGE)}"; TYDIR_IMAGE="${TYDIR_IMAGE:-tydir:latest}"
TYDIR_PORT="${TYDAL_TYDIR_PORT:-$(root_get TYDAL_TYDIR_PORT)}"; TYDIR_PORT="${TYDIR_PORT:-$((TYDAL_HTTP_PORT + 50))}"
TYDIR_URL="${TYDIR_PUBLIC_URL:-$(root_get TYDIR_PUBLIC_URL)}"; TYDIR_URL="${TYDIR_URL:-http://localhost:$TYDIR_PORT}"
TYDIR_URL="${TYDIR_URL%/}"
DB_NAME="${TYDAL_STACK}_tydir"
TYDIR_CONTAINER="$(stack_container tydir)"
APP_CONTAINER="$(stack_container app)"

# set_kv KEY VALUE FILE : set (or add) KEY=VALUE in a dotenv FILE.
set_kv() {
  local key="$1" val="$2" file="$3" tmp
  touch "$file"
  tmp="$(mktemp)"
  awk -v k="$key" -v v="$val" 'BEGIN{done=0}
    index($0, k"=") == 1 { print k"="v; done=1; next } { print }
    END { if (!done) print k"="v }' "$file" > "$tmp"
  cat "$tmp" > "$file"; rm -f "$tmp"
}
# keep_kv KEY VALUE FILE : like set_kv, but an existing non-empty value stays.
keep_kv() {
  [ -n "$(stack_env_get "$1" "$3")" ] || set_kv "$1" "$2" "$3"
}

ensure_image() {
  docker image inspect "$TYDIR_IMAGE" >/dev/null 2>&1 && return 0
  local src="${TYDIR_SRC:-$(root_get TYDIR_SRC)}"
  [ -n "$src" ] || src="$ROOT/../../TYDIR/tydir"
  if [ -f "$src/Dockerfile" ]; then
    echo "Building the TYDIR image $TYDIR_IMAGE from ${src}…"
    docker build -t "$TYDIR_IMAGE" "$src"
    return 0
  fi
  die "no TYDIR image '$TYDIR_IMAGE'. Build it in a TYDIR checkout (docker build -t $TYDIR_IMAGE .),
or set TYDIR_SRC=<that checkout> (or TYDIR_IMAGE=<a published image>) in $ROOT_ENV."
}

# origin_of URL : scheme://host[:port] of a URL.
origin_of() { printf '%s\n' "$1" | sed -E 's#^([a-z]+://[^/]+).*#\1#'; }

# What the TYDIR image's PHP prints for CODE (no database, no settings needed).
tydir_php() { docker run --rm --entrypoint php "$TYDIR_IMAGE" -r "$1"; }

cmd_configure() {
  ensure_image
  local tier db_host app_url front_url events_url internal_url
  tier="$(detect_infra "$ENV_FILE" "$ROOT/docker-compose.yml")"

  # Where TYDIR reaches the database, and TYDAL (both from inside Docker).
  if [ "$TYDAL_INFRA_MODE" = "shared" ]; then db_host="$(infra_container mysql)"; else db_host="mysql"; fi
  if [ "$tier" = "docker" ]; then
    events_url="http://$APP_CONTAINER/api/v1/tydir/events"
    internal_url="http://$TYDIR_CONTAINER"
  else
    events_url="http://host.docker.internal:$TYDAL_HTTP_PORT/api/v1/tydir/events"
    internal_url="http://localhost:$TYDIR_PORT"
  fi
  app_url="$(stack_env_get APP_URL "$ENV_FILE")"; app_url="${app_url:-http://localhost:$TYDAL_HTTP_PORT}"
  front_url="$(stack_env_get TYDAL_PUBLIC_URL "$ENV_FILE")"; front_url="${front_url:-http://localhost:$TYDAL_VITE_PORT}"

  # tydir.env: secrets made once and kept; addresses follow this checkout.
  if [ ! -f "$TYDIR_ENV" ]; then
    echo "# TYDIR beside this TYDAL (tools/deploy/tydir.sh). Secrets: never commit." > "$TYDIR_ENV"
    chmod 600 "$TYDIR_ENV"
  fi
  keep_kv APP_KEY "base64:$(openssl rand -base64 32)" "$TYDIR_ENV"
  keep_kv DB_PASSWORD "$(openssl rand -hex 16)" "$TYDIR_ENV"
  keep_kv TYDIR_ENTRY_KEY "$(tydir_php 'echo base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));')" "$TYDIR_ENV"
  keep_kv MAIL_MAILER "log" "$TYDIR_ENV"
  keep_kv MAIL_FROM_ADDRESS "noreply@example.org" "$TYDIR_ENV"
  keep_kv MAIL_FROM_NAME "Eonity" "$TYDIR_ENV"
  set_kv APP_ENV "production" "$TYDIR_ENV"
  set_kv APP_URL "$TYDIR_URL" "$TYDIR_ENV"
  set_kv TYDIR_URL "$TYDIR_URL" "$TYDIR_ENV"
  set_kv DB_CONNECTION "mysql" "$TYDIR_ENV"
  set_kv DB_HOST "$db_host" "$TYDIR_ENV"
  set_kv DB_PORT "3306" "$TYDIR_ENV"
  set_kv DB_DATABASE "$DB_NAME" "$TYDIR_ENV"
  set_kv DB_USERNAME "$DB_NAME" "$TYDIR_ENV"
  set_kv SESSION_DRIVER "database" "$TYDIR_ENV"
  set_kv CACHE_STORE "database" "$TYDIR_ENV"
  set_kv QUEUE_CONNECTION "database" "$TYDIR_ENV"
  set_kv TYDIR_TYDAL_ENTER_URL "$app_url/enter" "$TYDIR_ENV"
  set_kv TYDIR_TYDAL_EVENTS_URL "$events_url" "$TYDIR_ENV"
  # TYDAL's entry (its API) redirects to its screens; when those are on another
  # address, TYDIR's pages must be allowed to send the browser there.
  if [ "$(origin_of "$front_url")" != "$(origin_of "$app_url")" ]; then
    set_kv TYDIR_FORM_TARGETS "$(origin_of "$front_url")" "$TYDIR_ENV"
  else
    set_kv TYDIR_FORM_TARGETS "" "$TYDIR_ENV"
  fi

  # TYDAL signs in through it.
  set_kv TYDIR_URL "$TYDIR_URL" "$ENV_FILE"
  set_kv TYDIR_INTERNAL_URL "$internal_url" "$ENV_FILE"
  set_kv TYDAL_FRONTEND_URL "$front_url" "$ENV_FILE"
  [ -f "$FRONT_ENV" ] && set_kv VITE_TYDIR_URL "$TYDIR_URL" "$FRONT_ENV"
  # The compose file reads the port from the root .env.
  set_kv TYDAL_TYDIR_PORT "$TYDIR_PORT" "$ROOT_ENV"

  echo "TYDIR: $TYDIR_URL (image $TYDIR_IMAGE, database $DB_NAME on $db_host)."
}

cmd_provision() {
  [ -f "$TYDIR_ENV" ] || die "no tydir.env: run tools/deploy/tydir.sh configure first."
  local pw tries=0
  pw="$(stack_env_get DB_PASSWORD "$TYDIR_ENV")"
  until infra_mysql_ping; do
    tries=$((tries + 1)); [ "$tries" -lt 60 ] || die "MySQL ($(infra_container mysql)) isn't answering."
    sleep 1
  done
  infra_mysql_root <<SQL
CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DB_NAME'@'%' IDENTIFIED BY '$pw';
ALTER USER '$DB_NAME'@'%' IDENTIFIED BY '$pw';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_NAME'@'%';
FLUSH PRIVILEGES;
SQL
  echo "TYDIR's database $DB_NAME is ready."
}

# tydir_artisan ARGS… : artisan in the TYDIR container.
tydir_artisan() { docker exec -i "$TYDIR_CONTAINER" php artisan "$@"; }

# tydal_artisan ARGS… : artisan in TYDAL, on its tier.
tydal_artisan() {
  if [ "$(detect_infra "$ENV_FILE" "$ROOT/docker-compose.yml")" = "docker" ]; then
    docker exec -i -w /var/www/html "$APP_CONTAINER" php artisan "$@"
  else
    ( cd "$ROOT/backend" && php artisan "$@" )
  fi
}

wait_for_tydir() {
  local tries=0
  until [ "$(docker inspect -f '{{.State.Running}}' "$TYDIR_CONTAINER" 2>/dev/null)" = "true" ] \
        && docker exec "$TYDIR_CONTAINER" curl -fsS http://127.0.0.1/up >/dev/null 2>&1; do
    tries=$((tries + 1)); [ "$tries" -lt 90 ] || die "TYDIR ($TYDIR_CONTAINER) isn't answering: docker logs $TYDIR_CONTAINER"
    sleep 2
  done
}

cmd_seed() {
  wait_for_tydir
  local export_file tydir_file credential
  echo "Resetting TYDIR's database…"
  tydir_artisan migrate:fresh --force --no-interaction >/dev/null

  echo "Moving TYDAL's people and organizations into TYDIR (same ids and passwords)…"
  export_file="/tmp/tydal-people-$$.json"; tydir_file="/tmp/tydal-people-$$.json"
  if [ "$(detect_infra "$ENV_FILE" "$ROOT/docker-compose.yml")" = "docker" ]; then
    tydal_artisan tydir:export "$export_file" >/dev/null
    docker cp "$APP_CONTAINER:$export_file" "$ROOT/.tydal-people.json"
    docker exec "$APP_CONTAINER" rm -f "$export_file"
  else
    tydal_artisan tydir:export "$ROOT/.tydal-people.json" >/dev/null
  fi
  docker cp "$ROOT/.tydal-people.json" "$TYDIR_CONTAINER:$tydir_file"
  rm -f "$ROOT/.tydal-people.json"
  # --keep-reserved: TYDAL's own first organization is "TYDAL" (address tydal),
  # which TYDIR reserves only for the SaaS's host names.
  # (Its "delete the export file" reminder is done just below.)
  tydir_artisan tydal:import "$tydir_file" --keep-reserved | grep -v "Delete the export file"
  docker exec "$TYDIR_CONTAINER" rm -f "$tydir_file"

  echo "Giving TYDAL its TYDIR credential…"
  credential="$(tydir_artisan tydir:service-client tydal --name="TYDAL ($TYDAL_STACK)" | grep -o 'tydsvc_[A-Za-z0-9._-]*' | tail -1)"
  [ -n "$credential" ] || die "TYDIR didn't make a credential for TYDAL."
  set_kv TYDIR_SERVICE_CREDENTIAL "$credential" "$ENV_FILE"

  echo "TYDIR is ready: sign in at $TYDIR_URL with the superadmin's email and password, then Open TYDAL."
}

case "${1:-}" in
  configure) cmd_configure ;;
  provision) cmd_provision ;;
  seed)      cmd_seed ;;
  image)     ensure_image ;;
  -h|--help|"") sed -n '2,24p' "$0" | sed 's/^# \{0,1\}//' ;;
  *) die "unknown command '$1' (configure, provision, seed, image)" ;;
esac
