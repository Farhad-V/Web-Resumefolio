#!/bin/bash
# MySQL may source this file; keep strict options and temporary variables local.
(
set -eu
# Fresh-volume initialization and safe retries use the same local test targets.
root_password="$(cat /run/secrets/root_password)"
test_password="$(cat /run/secrets/test_password)"
case "$TEST_DB_DATABASE:$TEST_DB_USERNAME" in
  resumefolio_core_test:rf_core_test|projectforge_test:rf_forge_test) ;;
  *) echo 'Unexpected test target.' >&2; exit 1 ;;
esac
[[ "$test_password" =~ ^[A-F0-9]{64}$ ]] || exit 1
MYSQL_PWD="$root_password" mysql --protocol=socket -uroot <<SQL
CREATE DATABASE IF NOT EXISTS \`$TEST_DB_DATABASE\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$TEST_DB_USERNAME'@'%' IDENTIFIED BY '$test_password';
GRANT ALL PRIVILEGES ON \`$TEST_DB_DATABASE\`.* TO '$TEST_DB_USERNAME'@'%';
SQL
unset root_password test_password
)
