#!/usr/bin/env bash
# Full backup of the liquiditybuddy database: schema, data, triggers, routines and events.
# Runs mysqldump INSIDE a MySQL container and copies the file out (no local MySQL client needed).
#
#   scripts/backup-db.sh                          # container mysql-container, password root
#   scripts/backup-db.sh liquiditybuddy-mysql     # the docker-compose database
#   DB_PASS=secret scripts/backup-db.sh mysql-container
#
# Output: DBBackup/Full/liquiditybuddy_full_YYYY-MM-DD.sql (git-ignored: it holds real data).
set -euo pipefail

CONTAINER="${1:-mysql-container}"
DB_NAME="${DB_NAME:-liquiditybuddy}"
DB_PASS="${DB_PASS:-root}"
OUT_DIR="$(cd "$(dirname "$0")/.." && pwd)/DBBackup/Full"
OUT="$OUT_DIR/${DB_NAME}_full_$(date +%Y-%m-%d).sql"
TMP="/tmp/${DB_NAME}_full.sql"

mkdir -p "$OUT_DIR"

docker exec -e MYSQL_PWD="$DB_PASS" "$CONTAINER" sh -c \
  "mysqldump -uroot --single-transaction --routines --triggers --events --hex-blob \
     --default-character-set=utf8mb4 --set-gtid-purged=OFF --no-tablespaces \
     --databases '$DB_NAME' > '$TMP'"

docker cp "$CONTAINER:$TMP" "$OUT"
docker exec "$CONTAINER" rm -f "$TMP"

if ! tail -n 1 "$OUT" | grep -q "Dump completed"; then
  echo "Backup looks incomplete: $OUT" >&2
  exit 1
fi

echo "Backup written: $OUT ($(wc -c < "$OUT") bytes)"
echo "Tables: $(grep -c '^CREATE TABLE' "$OUT")  Triggers: $(grep -c 'TRIGGER `' "$OUT")"
