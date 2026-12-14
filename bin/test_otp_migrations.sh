#!/usr/bin/env bash
# Ubuntu WSL. This script never loads the application's connection settings.
set -euo pipefail
cd "$(dirname "$0")/.."
cfg="$HOME/.helpdesk-otp-test.cnf"
schema=helpdesk_otp_test_4823575
if [[ ! -f "$cfg" || -L "$cfg" || "$(stat -c %a "$cfg")" != 600 || ! -O "$cfg" ]]; then
    echo "Missing private test connection file or wrong permissions." >&2
    exit 1
fi
unset MYSQL_PWD MYSQL_HOST MYSQL_TCP_PORT
db=(mysql --defaults-file="$cfg" --no-login-paths --protocol=TCP --ssl-mode=REQUIRED --user=hd_otp_lab --batch --skip-column-names --database="$schema")
[[ "$("${db[@]}" -e 'SELECT CURRENT_USER()')" == 'hd_otp_lab@192.168.56.1' ]] || {
    echo "The authenticated MySQL account does not match the lab grant." >&2
    exit 1
}
[[ "$("${db[@]}" -e 'SELECT DATABASE()')" == "$schema" ]]
[[ "$("${db[@]}" -e "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name='it_helpdesk'")" == 0 ]] || {
    echo "Refusing an account with access to the operational schema." >&2
    exit 1
}
[[ "$("${db[@]}" -e 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')" == 0 ]] || {
    echo "The isolated schema must be empty." >&2
    exit 1
}
# Extract only the unqualified CREATE TABLE statements from the structure dump.
awk '/^CREATE TABLE / {copy=1} copy {print} /^\);/ {copy=0}' erp_helpdesk.sql | "${db[@]}"
for migration in migrations/{002_login_verification,004_temporary_passwords,007_login_throttling}.sql; do
    "${db[@]}" < "$migration"
    echo "Applied $migration"
done
count=$("${db[@]}" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()
    AND table_name IN ('login_verification','user_temporary_passwords','login_rate_limits')")
[[ "$count" == 3 ]]
echo "All three historical authentication tables present in $schema."
"${db[@]}" -e "SELECT table_name, engine FROM information_schema.tables
    WHERE table_schema=DATABASE() AND table_name IN ('login_verification','user_temporary_passwords','login_rate_limits');
    SELECT table_name, index_name, column_name FROM information_schema.statistics
    WHERE table_schema=DATABASE() AND table_name IN ('login_verification','user_temporary_passwords','login_rate_limits');
    SELECT table_name, column_name, referenced_table_name FROM information_schema.key_column_usage
    WHERE table_schema=DATABASE() AND referenced_table_name='users'
    AND table_name IN ('login_verification','user_temporary_passwords');"
