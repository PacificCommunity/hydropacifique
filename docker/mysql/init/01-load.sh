#!/bin/bash
# Runs once, on an empty data volume.
#  1. Load the new (2026-11) structure into the app DB
#  2. Load the old demo structure + data into a staging schema
#  3. Copy REFERENCE tables only (no demo stations / data / users) into the new DB
#  4. Apply seed.sql (service, modules, page permissions, admin user)
set -euo pipefail

M="mysql --default-character-set=utf8mb4 -uroot -p${MYSQL_ROOT_PASSWORD}"
DB="${MYSQL_DATABASE}"
ST="hp_staging"

echo "[hp] 1/4 new structure"
$M "$DB" < /seed/new_structure.sql

echo "[hp] 2/4 old demo structure + data -> $ST"
$M -e "DROP DATABASE IF EXISTS \`$ST\`; CREATE DATABASE \`$ST\`;"
$M "$ST" < /seed/old_structure.sql
$M "$ST" < /seed/old_data.sql

# Reference / configuration tables taken from the demo dump. Everything else
# (stations, measurements, gaugings, users, sessions...) starts empty.
REF_TABLES="'ad_autorisation','ad_module','ad_service','ad_service_module','data_type_axe','eq_type','geo_region','geo_territoire','import_files','station_piezo_schema','telem_pilote'"

echo "[hp] 3/4 copying reference tables"
$M -N -e "
SET SESSION group_concat_max_len = 1000000;
SELECT CONCAT('INSERT IGNORE INTO \`$DB\`.\`', n.TABLE_NAME, '\` (',
              GROUP_CONCAT(CONCAT('\`', n.COLUMN_NAME, '\`') ORDER BY n.ORDINAL_POSITION), ') SELECT ',
              GROUP_CONCAT(CONCAT('\`', n.COLUMN_NAME, '\`') ORDER BY n.ORDINAL_POSITION),
              ' FROM \`$ST\`.\`', n.TABLE_NAME, '\`;')
FROM information_schema.COLUMNS n
JOIN information_schema.COLUMNS o
  ON o.TABLE_SCHEMA = '$ST' AND o.TABLE_NAME = n.TABLE_NAME AND o.COLUMN_NAME = n.COLUMN_NAME
WHERE n.TABLE_SCHEMA = '$DB' AND n.TABLE_NAME IN ($REF_TABLES)
GROUP BY n.TABLE_NAME;" > /tmp/hp_copy.sql
$M "$DB" < /tmp/hp_copy.sql

echo "[hp] 4/4 seed"
$M "$DB" < /seed/seed.sql

$M -e "DROP DATABASE \`$ST\`;
       GRANT ALL PRIVILEGES ON \`$DB\`.* TO '${MYSQL_USER}'@'%'; FLUSH PRIVILEGES;"

touch /var/lib/mysql/.hp_seeded
echo "[hp] database ready"
