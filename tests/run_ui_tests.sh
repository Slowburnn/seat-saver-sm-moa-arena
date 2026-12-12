#!/usr/bin/env bash
# Optional: browser-code smoke test in jsdom against a live PHP + MariaDB server. Needs Node 18+ (cd tests/ui && npm install).
set -u
cd "$(dirname "$0")/.."
export SEAT_SAVER_DB_NAME=seat_saver_test SEAT_SAVER_DB_HOST=${SEAT_SAVER_DB_HOST:-127.0.0.1} SEAT_SAVER_DB_USER=${SEAT_SAVER_DB_USER:-root} SEAT_SAVER_DB_PASSWORD=${SEAT_SAVER_DB_PASSWORD:-}
export TEST_ADMIN_PASSWORD='AdminPass-12345' SEAT_SAVER_ADMIN_PASSWORD='AdminPass-12345'
MYSQL="mysql -h $SEAT_SAVER_DB_HOST -u $SEAT_SAVER_DB_USER ${SEAT_SAVER_DB_PASSWORD:+-p$SEAT_SAVER_DB_PASSWORD}"
$MYSQL -e "DROP DATABASE IF EXISTS seat_saver_test"
sed 's/seat_saver\b/seat_saver_test/g' database.sql | $MYSQL || exit 2
php tools/create_admin.php --username=admin --full-name="Test Admin" >/dev/null || exit 2
PHP_CLI_SERVER_WORKERS=8 php -S 127.0.0.1:8099 -t . >/tmp/seat_saver_ui_server.log 2>&1 &
SERVER=$!; trap 'kill $SERVER 2>/dev/null' EXIT; sleep 1
(cd tests/ui && node eventbus.test.mjs && node ui_smoke.test.mjs)
