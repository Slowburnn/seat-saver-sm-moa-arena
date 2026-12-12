#!/usr/bin/env bash
# Runs the full automated suite against a throw-away database and a PHP built-in server.
# Requirements: php (pdo_mysql, curl, mbstring), a running MariaDB/MySQL, mysql client.
set -u
cd "$(dirname "$0")/.."
export SEAT_SAVER_DB_NAME=seat_saver_test SEAT_SAVER_DB_HOST=${SEAT_SAVER_DB_HOST:-127.0.0.1} SEAT_SAVER_DB_USER=${SEAT_SAVER_DB_USER:-root} SEAT_SAVER_DB_PASSWORD=${SEAT_SAVER_DB_PASSWORD:-}
export TEST_ADMIN_PASSWORD='AdminPass-12345' SEAT_SAVER_ADMIN_PASSWORD='AdminPass-12345'
MYSQL="mysql -h $SEAT_SAVER_DB_HOST -u $SEAT_SAVER_DB_USER ${SEAT_SAVER_DB_PASSWORD:+-p$SEAT_SAVER_DB_PASSWORD}"
$MYSQL -e "DROP DATABASE IF EXISTS seat_saver_test"
sed 's/seat_saver\b/seat_saver_test/g' database.sql | $MYSQL || { echo "schema import failed"; exit 2; }
php tools/create_admin.php --username=admin --full-name="Test Admin" || exit 2
PHP_CLI_SERVER_WORKERS=16 php -S 127.0.0.1:8099 -t . >/tmp/seat_saver_server.log 2>&1 &
SERVER=$!
trap 'kill $SERVER 2>/dev/null' EXIT
sleep 1
php tests/api_test.php; A=$?
php tests/concurrency_test.php; B=$?
SEAT_SAVER_IDLE_TIMEOUT=2 php -S 127.0.0.1:8098 -t . >/tmp/seat_saver_server2.log 2>&1 &
SERVER2=$!; trap 'kill $SERVER $SERVER2 2>/dev/null' EXIT; sleep 1
php tests/session_test.php; C=$?
exit $((A || B || C))
