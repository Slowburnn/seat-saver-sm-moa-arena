#!/usr/bin/env bash
# Verifies the v1 -> v2 migration on a throw-away database built from the ORIGINAL v1 schema + demo account.
set -u
cd "$(dirname "$0")/.."
export SEAT_SAVER_DB_NAME=seat_saver_mig SEAT_SAVER_DB_HOST=${SEAT_SAVER_DB_HOST:-127.0.0.1} SEAT_SAVER_DB_USER=${SEAT_SAVER_DB_USER:-root} SEAT_SAVER_DB_PASSWORD=${SEAT_SAVER_DB_PASSWORD:-}
MYSQL="mysql -h $SEAT_SAVER_DB_HOST -u $SEAT_SAVER_DB_USER ${SEAT_SAVER_DB_PASSWORD:+-p$SEAT_SAVER_DB_PASSWORD}"
fail=0; chk() { if [ "$2" = "$3" ]; then echo "  PASS  $1"; else echo "  FAIL  $1 (expected '$3', got '$2')"; fail=1; fi; }
echo "== v1 -> v2 migration"
$MYSQL -e "DROP DATABASE IF EXISTS seat_saver_mig"
sed 's/seat_saver\b/seat_saver_mig/g' tests/fixtures/v1_schema.sql | $MYSQL || exit 2
php tests/fixtures/make_v1_state.php > /tmp/v1_state.json
$MYSQL seat_saver_mig -e "INSERT INTO seat_saver_state (state_id, state_json) VALUES (1, LOAD_FILE('/tmp/v1_state.json'))" 2>/dev/null
if [ "$($MYSQL -N seat_saver_mig -e 'SELECT LENGTH(state_json) FROM seat_saver_state')" = "" ]; then   # LOAD_FILE may be disallowed: insert via PHP instead
  php -r '$p=new PDO("mysql:host=".getenv("SEAT_SAVER_DB_HOST").";dbname=seat_saver_mig",getenv("SEAT_SAVER_DB_USER"),getenv("SEAT_SAVER_DB_PASSWORD"));$p->prepare("INSERT INTO seat_saver_state (state_id,state_json) VALUES (1,?)")->execute([file_get_contents("/tmp/v1_state.json")]);'
fi
sed 's/seat_saver\b/seat_saver_mig/g' database.sql | $MYSQL || { echo "new schema import over v1 failed"; exit 2; }
chk "v1 demo account present before migration" "$($MYSQL -N seat_saver_mig -e "SELECT COUNT(*) FROM staff_users WHERE username='housemanager'")" "1"
php tools/migrate_v1.php --dry-run | tail -2
chk "dry run changed nothing" "$($MYSQL -N seat_saver_mig -e 'SELECT COUNT(*) FROM tickets')" "0"
php tools/migrate_v1.php | tail -4
Q() { $MYSQL -N seat_saver_mig -e "$1"; }
chk "event migrated (live, same name)" "$(Q "SELECT CONCAT(status,'|',event_name) FROM events")" "live|December Avenue: Live at SM MOA Arena"
chk "4 sold + 2 checked-in = 6 tickets" "$(Q 'SELECT COUNT(*) FROM tickets')" "6"
chk "sold count" "$(Q "SELECT COUNT(*) FROM tickets WHERE status='sold'")" "4"
chk "checked-in count" "$(Q "SELECT COUNT(*) FROM tickets WHERE status='checked_in'")" "2"
chk "attendance rows for checked-in" "$(Q 'SELECT COUNT(*) FROM attendance')" "2"
chk "revenue preserved at v1 prices (4100*3 + 2690 + 600 + 1350 = 16940)" "$(Q "SELECT SUM(price_at_sale) FROM tickets")" "16940.00"
chk "v1 seat LOWER_A-0100 -> LOWER-A row 2 seat 50" "$(Q "SELECT s.seat_identifier FROM tickets t JOIN seats s ON s.id=t.seat_id WHERE t.price_at_sale=2690")" "LOWERA-R02-S50"
chk "v1 event log copied" "$(Q "SELECT COUNT(*) FROM activity_logs WHERE action LIKE 'v1:%'")" "2"
chk "demo account deactivated" "$(Q "SELECT status FROM staff_users WHERE username='housemanager'")" "inactive"
chk "v1 role mapped (no administrator auto-granted)" "$(Q "SELECT role FROM staff_users WHERE username='housemanager'")" "event_manager"
chk "old state table preserved" "$(Q 'SELECT COUNT(*) FROM seat_saver_state')" "1"
php tools/migrate_v1.php | tail -1
chk "second run is a no-op" "$(Q 'SELECT COUNT(*) FROM tickets')" "6"
export SEAT_SAVER_ADMIN_PASSWORD='MigratedAdmin-12345'; php tools/create_admin.php --username=boss --full-name="Boss" >/dev/null
chk "admin can be created after migration" "$(Q "SELECT role FROM staff_users WHERE username='boss'")" "administrator"
$MYSQL -e "DROP DATABASE seat_saver_mig"
[ $fail = 0 ] && echo "MIGRATION: all checks passed" || echo "MIGRATION: FAILURES"
exit $fail
