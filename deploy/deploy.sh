#!/usr/bin/env bash
# ============================================================
# Hydro Pacifique - deployment helper
# ============================================================
# Usage:  ./deploy.sh <command> [args]
#
#   start            Back up the database (if it exists), then build and
#                    start all containers, and wait until the app answers.
#   stop             Stop and remove the containers. Data is KEPT
#                    (the database volume is never deleted by this script).
#   restart          stop + start (so it also takes a backup).
#   status           Containers, DB health, web check, latest backups.
#   backup           Take a database backup now.
#   restore <file>   Restore a backup (.sql.gz). Takes a safety backup
#                    first and asks for confirmation (or pass --yes).
#   logs [service]   Follow logs (service: web or db; default both).
#
# Settings (optional environment variables):
#   BACKUP_DIR   where backups go      (default: deploy/backups)
#   BACKUP_KEEP  how many to keep      (default: 30)
#   WEB_URL      URL checked by start/status
#                (default: http://localhost:<WEB_PORT from .env>/login.php)
#   SKIP_BACKUP=1  start without taking a backup (not recommended)
# ============================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
PROJECT_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"          # folder with docker-compose.yml
COMPOSE_FILE="$PROJECT_DIR/docker-compose.yml"
BACKUP_DIR="${BACKUP_DIR:-$SCRIPT_DIR/backups}"
BACKUP_KEEP="${BACKUP_KEEP:-30}"
# Web port: WEB_PORT from the environment or ../.env (default 8080)
if [ -z "${WEB_PORT:-}" ] && [ -f "$PROJECT_DIR/.env" ]; then
    WEB_PORT="$(sed -n 's/^WEB_PORT=//p' "$PROJECT_DIR/.env" | tail -n 1 | tr -dc '0-9')"
fi
WEB_PORT="${WEB_PORT:-8080}"
WEB_URL="${WEB_URL:-http://localhost:${WEB_PORT}/login.php}"
# Compose project name (prefix of the DB volume): COMPOSE_PROJECT_NAME or the folder name
PROJECT_NAME="${COMPOSE_PROJECT_NAME:-$(basename "$PROJECT_DIR" | tr '[:upper:]' '[:lower:]' | tr -cd 'a-z0-9_-')}"
DB_SERVICE="db"
WEB_SERVICE="web"

# ---------- helpers ----------
c_ok()   { printf '\033[32m%s\033[0m\n' "$*"; }
c_warn() { printf '\033[33m%s\033[0m\n' "$*"; }
c_err()  { printf '\033[31m%s\033[0m\n' "$*" >&2; }
info()   { printf '[%s] %s\n' "$(date '+%H:%M:%S')" "$*"; }
die()    { c_err "ERROR: $*"; exit 1; }

[ -f "$COMPOSE_FILE" ] || die "docker-compose.yml not found in $PROJECT_DIR"
command -v docker >/dev/null 2>&1 || die "docker is not installed"

# Docker Compose v2 ("docker compose") or v1 ("docker-compose")
if docker compose version >/dev/null 2>&1; then
    COMPOSE=(docker compose)
elif command -v docker-compose >/dev/null 2>&1; then
    COMPOSE=(docker-compose)
else
    die "Docker Compose is not installed"
fi

dc() { (cd "$PROJECT_DIR" && "${COMPOSE[@]}" -f "$COMPOSE_FILE" "$@"); }

# Container id of a service ("" if not created)
cid() { dc ps -q "$1" 2>/dev/null || true; }

running() {
    local id; id="$(cid "$1")"
    [ -n "$id" ] && [ "$(docker inspect -f '{{.State.Running}}' "$id" 2>/dev/null)" = "true" ]
}

db_health() {
    local id; id="$(cid "$DB_SERVICE")"
    [ -n "$id" ] || { echo "absent"; return; }
    docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' "$id" 2>/dev/null || echo "unknown"
}

wait_db_healthy() {
    local timeout="${1:-900}" waited=0 h
    info "Waiting for the database to be healthy (first start loads the seed, this can take minutes)..."
    while :; do
        h="$(db_health)"
        [ "$h" = "healthy" ] && { c_ok "Database is healthy."; return 0; }
        [ "$h" = "unhealthy" ] && die "Database is unhealthy - check: $0 logs db"
        [ "$waited" -ge "$timeout" ] && die "Database not healthy after ${timeout}s - check: $0 logs db"
        sleep 5; waited=$((waited + 5))
    done
}

# HTTP code of WEB_URL; reports "PHP-ERROR" when the page answers but shows a PHP fatal error
http_code() {
    local body code
    body="$(curl -s --max-time 10 -w '\n%{http_code}' "$WEB_URL" 2>/dev/null || true)"
    code="$(printf '%s' "$body" | tail -n 1)"
    if printf '%s' "$body" | grep -qiE 'Fatal error|Uncaught (Error|Exception)'; then
        echo "PHP-ERROR"
    else
        echo "$code"
    fi
}

wait_web() {
    local timeout="${1:-600}" waited=0 code
    info "Waiting for the web app at $WEB_URL (first start runs composer install)..."
    while :; do
        code="$(http_code)"
        case "$code" in 200|301|302) c_ok "Web app is answering (HTTP $code)."; return 0 ;; esac
        [ "$code" = "PHP-ERROR" ] && die "Web app shows a PHP fatal error at $WEB_URL - is hydropacifique/include/config_plateform.php present? Check: $0 logs web"
        [ "$waited" -ge "$timeout" ] && die "Web app not answering after ${timeout}s (last HTTP '$code') - check: $0 logs web"
        sleep 5; waited=$((waited + 5))
    done
}

# ---------- backup ----------
do_backup() {
    local label="${1:-manual}"
    running "$DB_SERVICE" || die "Database container is not running - nothing to back up"
    [ "$(db_health)" = "healthy" ] || wait_db_healthy

    mkdir -p "$BACKUP_DIR"
    local ts file tmp
    ts="$(date '+%Y%m%d_%H%M%S')"
    file="$BACKUP_DIR/hydropacifique_${ts}_${label}.sql.gz"
    tmp="$file.part"

    info "Backing up database -> $file"
    # Mixed InnoDB/MyISAM schema: use mysqldump's default table locking
    # (not --single-transaction, which is only consistent for InnoDB).
    if ! dc exec -T "$DB_SERVICE" sh -c \
        'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysqldump -uroot --default-character-set=utf8mb4 \
            --routines --triggers --events --hex-blob --add-drop-table "$MYSQL_DATABASE"' \
        | gzip -c > "$tmp"; then
        rm -f "$tmp"; die "mysqldump failed - backup NOT written"
    fi

    # Verify: gzip is intact and the dump finished
    if ! gzip -t "$tmp" 2>/dev/null || ! gzip -dc "$tmp" | tail -n 1 | grep -q "Dump completed"; then
        rm -f "$tmp"; die "Backup verification failed - backup NOT written"
    fi
    mv "$tmp" "$file"
    c_ok "Backup OK: $file ($(du -h "$file" | cut -f1))"

    # Retention: keep the newest $BACKUP_KEEP backups
    local old
    old="$(ls -1t "$BACKUP_DIR"/hydropacifique_*.sql.gz 2>/dev/null | tail -n +"$((BACKUP_KEEP + 1))" || true)"
    if [ -n "$old" ]; then
        info "Removing backups older than the newest $BACKUP_KEEP:"
        echo "$old" | while IFS= read -r f; do echo "  - $(basename "$f")"; rm -f "$f"; done
    fi
}

# ---------- commands ----------
cmd_start() {
    if [ "${SKIP_BACKUP:-0}" = "1" ]; then
        c_warn "SKIP_BACKUP=1 - starting without a backup."
    elif running "$DB_SERVICE"; then
        do_backup "pre-start"
    elif docker volume ls -q | grep -qx "${PROJECT_NAME}_hp_mysql_data"; then
        info "Database is stopped but has data - starting it to take a backup first."
        dc up -d "$DB_SERVICE"
        wait_db_healthy
        do_backup "pre-start"
    else
        info "No existing database found - first deployment, nothing to back up."
    fi

    info "Building and starting containers..."
    dc up -d --build
    wait_db_healthy
    wait_web
    echo
    cmd_status
}

cmd_stop() {
    info "Stopping containers (database data is kept)..."
    dc down
    c_ok "Stopped."
}

cmd_status() {
    echo "== Containers =="
    dc ps
    echo
    echo "== Checks =="
    printf '  Database : %s\n' "$(db_health)"
    local code; code="$(http_code)"
    case "$code" in
        200|301|302) printf '  Web app  : \033[32mup\033[0m (HTTP %s) %s\n' "$code" "$WEB_URL" ;;
        *)           printf '  Web app  : \033[31mdown\033[0m (HTTP %s) %s\n' "${code:-none}" "$WEB_URL" ;;
    esac
    echo
    echo "== Latest backups ($BACKUP_DIR) =="
    if ls "$BACKUP_DIR"/hydropacifique_*.sql.gz >/dev/null 2>&1; then
        ls -1t "$BACKUP_DIR"/hydropacifique_*.sql.gz | head -n 5 | while IFS= read -r f; do
            printf '  %-60s %s\n' "$(basename "$f")" "$(du -h "$f" | cut -f1)"
        done
        printf '  (%s backup(s), %s total)\n' \
            "$(ls -1 "$BACKUP_DIR"/hydropacifique_*.sql.gz | wc -l | tr -d ' ')" \
            "$(du -sh "$BACKUP_DIR" | cut -f1)"
    else
        echo "  none yet"
    fi
}

cmd_restore() {
    local file="${1:-}" yes="${2:-}"
    [ -n "$file" ] || die "Usage: $0 restore <backup.sql.gz> [--yes]"
    [ -f "$file" ] || die "File not found: $file"
    gzip -t "$file" 2>/dev/null || die "Not a valid .gz file: $file"
    running "$DB_SERVICE" || die "Database container is not running - run: $0 start"

    c_warn "This REPLACES the current database with: $file"
    if [ "$yes" != "--yes" ]; then
        printf 'Type YES to continue: '
        read -r answer
        [ "$answer" = "YES" ] || die "Restore cancelled."
    fi

    do_backup "pre-restore"
    info "Restoring $file ..."
    gzip -dc "$file" | dc exec -T "$DB_SERVICE" sh -c \
        'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -uroot --default-character-set=utf8mb4 "$MYSQL_DATABASE"' \
        || die "Restore failed - the pre-restore backup is in $BACKUP_DIR"
    c_ok "Restore complete."
}

cmd_logs() {
    if [ -n "${1:-}" ]; then dc logs -f --tail=200 "$1"; else dc logs -f --tail=200; fi
}

usage() { sed -n '2,26p' "$0" | sed 's/^# \{0,1\}//'; }

case "${1:-}" in
    start)   cmd_start ;;
    stop)    cmd_stop ;;
    restart) cmd_stop; cmd_start ;;
    status)  cmd_status ;;
    backup)  do_backup "manual" ;;
    restore) shift; cmd_restore "${1:-}" "${2:-}" ;;
    logs)    shift; cmd_logs "${1:-}" ;;
    -h|--help|help|"") usage ;;
    *) c_err "Unknown command: $1"; usage; exit 1 ;;
esac
