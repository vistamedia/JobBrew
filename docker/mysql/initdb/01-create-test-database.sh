#!/bin/bash
#
# Runs once, when the db_data volume is empty: creates the test database used by
# Pest and by "docs:schema" (decision 0012), and lets the application user use it.
set -euo pipefail

mysql --user=root --password="${MYSQL_ROOT_PASSWORD}" <<SQL
CREATE DATABASE IF NOT EXISTS \`jobbrew_test\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON \`jobbrew_test\`.* TO '${MYSQL_USER}'@'%';
SQL
