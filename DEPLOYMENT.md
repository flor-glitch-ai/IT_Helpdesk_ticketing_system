# VirtualBox MySQL deployment checklist

## Current demonstration deployment

The WSL Apache mount uses VirtualBox MySQL. Migrations 002, 003, 004, 007 and 008 are already applied. Do not rerun them for the demonstration. Keep temporary passwords, login throttling and Knowledge Base approval enabled. Leave global OTP off so permanent-password accounts sign in normally. The repository schema check expects the historical table from 008 even though file access is retired. The examples below cover provisioning and optional features.

## Password setup UI

Deploy `change_temporary_password.php`, `assets/css/password-setup.css` and `assets/js/password-setup.js` together. The page also loads the existing `assets/css/login.css` and `assets/images/login-support.jpg`. This UI update requires no migration, SMTP change or Apache configuration change. See [OTP setup](OTP_SETUP.md) for first-time installation.

Opening the password setup URL without a verified pending session should redirect to login. During the next authorized onboarding, check the centered card, both visibility controls, strength and matching feedback, and the dashboard redirect after replacement. Strength is advisory. The server enforces the password rules.

The existing application uses Apache and PHP in WSL and connects to the `it_helpdesk` schema in the VirtualBox Ubuntu VM. Leave the existing Apache symlink, the old `/it-helpdesk/` mount, and `config/database.php` in place. The checked server version is MySQL `8.0.42-0ubuntu0.20.04.1`. The application probes used existing credentials internally and returned only metadata and aggregate counts.

## A. Windows PowerShell

**Read-only.** Confirm WSL is available and the checkout contains the release files.

```powershell
wsl.exe --list --verbose
Set-Location "$env:USERPROFILE\Documents\GitHub\IT_Helpdesk_ticketing_system"
git status --short --branch
Get-ChildItem .\migrations\*.sql
```

**Modifies a transfer directory on the VM only.** If SSH is available, copy the ten migrations without copying database configuration. Use the existing VM SSH account and host. A private VirtualBox shared folder can also be used to transfer the `migrations` directory into `~/helpdesk-release/migrations`.

```powershell
$VmUser = Read-Host 'VirtualBox Ubuntu SSH user'
$VmHost = Read-Host 'VirtualBox Ubuntu SSH host'
ssh "${VmUser}@${VmHost}" 'umask 077; mkdir -p ~/helpdesk-release'
scp -r .\migrations "${VmUser}@${VmHost}:helpdesk-release/"
```

## B. WSL Ubuntu

### Check the current application

**Read-only.** The preflight exits with status 2 when migration tables or storage are missing. Its flags describe the CLI environment. Apache flags come from the Apache configuration.

```bash
cd /mnt/c/Users/Rhaiza/Documents/GitHub/IT_Helpdesk_ticketing_system
readlink -f /var/www/html/IT_Helpdesk_ticketing_system
php --version
php bin/check_deployment.php
sudo apache2ctl -M | grep -E 'php_module|env_module|authz_core_module'
```

### Restrict Apache access

**Modifies the WSL Apache configuration.** The final review confirmed the rule is active on this instance. For installation on another checkout, install it independently of the database rollout. Run these from the checkout in a WSL terminal with administrator access.

```bash
sudo install -m 0644 deploy/apache/it-helpdesk-private.conf /etc/apache2/conf-available/it-helpdesk-private.conf
sudo a2enconf it-helpdesk-private
sudo apache2ctl configtest && sudo systemctl reload apache2
```

**Read-only verification.** Each sensitive path should return 403 or 404. Valid pages and assets should return 200, including the old login URL.

```bash
base=http://localhost/IT_Helpdesk_ticketing_system
for path in .git/HEAD .env.local config/database.php migrations/001_private_ticket_notes.sql erp_helpdesk.sql FEATURE_AUDIT.md database.sql.gz uploads/tickets/probe.txt; do
  status=$(curl -sS -o /dev/null -w '%{http_code}' "$base/$path")
  printf '%s %s\n' "$status" "$path"
  case "$status" in 403|404) ;; *) exit 1 ;; esac
done
for url in "$base/login.php" "$base/assets/css/login.css" "$base/assets/js/app.js" http://localhost/it-helpdesk/login.php; do
  status=$(curl -sS -o /dev/null -w '%{http_code}' "$url")
  printf '%s %s\n' "$status" "$url"
  [ "$status" = 200 ] || exit 1
done
```

If the new config fails validation, disable only that fragment with `sudo a2disconf it-helpdesk-private` and rerun `sudo apache2ctl configtest`. The previous live configuration stays active until a successful reload.

### Historical files

Preserve existing files and metadata in backups. Keep legacy upload paths blocked. Ticket and Knowledge Base download endpoints return HTTP 410.

### Configure mail and enable features after approval

**Read-only check.** Locate Apache's actual PHP configuration with `ls /etc/php/*/apache2/php.ini` and inspect the relay with `command -v sendmail`. CLI jobs can use `php -r 'echo ini_get("sendmail_path"), PHP_EOL;'` to check their own configuration.

**Modifies WSL and can send real email.** For login OTP follow [OTP setup](OTP_SETUP.md). The relay instructions below apply only to scheduled mail. PHP `mail()` uses the configured sendmail-compatible binary, such as a local Postfix relay or `msmtp`. If using `msmtp`, configure the relay host, port, TLS mode, authentication, authorized sender, and protected secret file through `sudoedit /etc/msmtprc`. Use a provider-supported credential and keep it outside the checkout. Ensure the Apache service user can read the relay configuration and obtain its secret through the provider's supported credential mechanism. The application's settings do not contain SMTP passwords.

For a dedicated `msmtp` relay configured with authenticated STARTTLS on port 587, use the following setup. If the provider requires port 465, use its documented implicit TLS settings instead. Preserve any relay configuration already used by another application.

```bash
sudo apt install msmtp ca-certificates
sudo install -d -o root -g www-data -m 0750 /etc/it-helpdesk
sudoedit /etc/it-helpdesk/smtp-password
sudo chown root:www-data /etc/it-helpdesk/smtp-password
sudo chmod 0640 /etc/it-helpdesk/smtp-password
sudoedit /etc/msmtprc
```

Use these settings in an unused or dedicated relay configuration. Substitute the approved provider's host, sender, and login. Store the password only in the protected password file.

```text
defaults
auth on
tls on
tls_starttls on
tls_trust_file /etc/ssl/certs/ca-certificates.crt
account helpdesk
host smtp.example.org
port 587
from helpdesk@example.org
user helpdesk@example.org
passwordeval "cat /etc/it-helpdesk/smtp-password"
account default : helpdesk
```

After approval to send to a dedicated test mailbox, test the relay as the PHP service account. Acceptance by the local transport only confirms handoff. Check the actual test mailbox.

```bash
read -r -p "Approved test mailbox: " qa_mailbox
read -r -p "Authorized sender: " mail_from
sudo -u www-data php -d 'sendmail_path=/usr/bin/msmtp -t' -r '
if (!filter_var($argv[1], FILTER_VALIDATE_EMAIL) || !filter_var($argv[2], FILTER_VALIDATE_EMAIL)) exit(2);
exit(mail($argv[1], "IT Helpdesk relay test", "Approved test of the IT Helpdesk relay.", ["From" => $argv[2]]) ? 0 : 1);
' "$qa_mailbox" "$mail_from"
```

After the VM steps, create a separate Apache fragment using `sudoedit /etc/apache2/conf-available/it-helpdesk-features.conf`. This example assumes mod_php and uses `msmtp` as the relay. Replace the example addresses and leave flags at `0` until the corresponding prerequisites are verified.

```apache
<Directory "/var/www/html/IT_Helpdesk_ticketing_system">
    php_admin_value post_max_size 8M
    php_admin_value sendmail_path "/usr/bin/msmtp -t"
    SetEnv HELPDESK_MAIL_FROM helpdesk@example.org
    SetEnv HELPDESK_REQUIRE_OTP 0
    SetEnv HELPDESK_TEMP_PASSWORDS 0
    SetEnv HELPDESK_LOGIN_RATE_LIMIT 0
    SetEnv HELPDESK_KB_APPROVAL 0
    SetEnv HELPDESK_TICKET_CONFIGURATION 0
</Directory>
```

```bash
sudo a2enmod env
sudo a2enconf it-helpdesk-features
sudo apache2ctl configtest && sudo systemctl reload apache2
```

Test PHPMailer delivery separately using [OTP setup](OTP_SETUP.md) before rollout. Use HTTPS for non-local deployments. After migrations 009 and 010, schedule `php bin/check_sla.php` and optionally `php bin/send_notification_email.php` with their environment variables under the service account. The mail job requires `HELPDESK_EMAIL_NOTIFICATIONS=1`, `HELPDESK_MAIL_FROM`, and `HELPDESK_PUBLIC_URL` set to the reachable application base URL. Pass `-d 'sendmail_path=/usr/bin/msmtp -t'` to the CLI job if its php.ini uses a different relay. Start scheduled jobs only after approval.

## C. VirtualBox Ubuntu VM

### Inspect and back up the operational schema

**Read-only database queries.** Run these in the VM terminal. The Ubuntu installation typically authorizes the local MySQL root account through the system socket. If your server uses a named backup account, use `mysql -u BACKUP_USER -p` and `mysqldump -u BACKUP_USER -p` in place of the `sudo` commands so MySQL prompts privately.

```bash
sudo mysql --protocol=socket it_helpdesk -e "SELECT VERSION(), DATABASE(), @@sql_mode; SHOW FULL TABLES;"
sudo mysql --protocol=socket it_helpdesk -e "
SELECT 'events' AS object_type, COUNT(*) AS quantity FROM information_schema.EVENTS WHERE EVENT_SCHEMA=DATABASE()
UNION ALL SELECT 'triggers',COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()
UNION ALL SELECT 'routines',COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA=DATABASE();
"
```

No views, events, triggers, or routines were visible in the live metadata. If scheduled events or triggers appear, review them before restoring a real backup to ensure the restored test copy cannot send mail or affect operational data.

**Writes a backup file and leaves database rows unchanged.** Run the backup and rehearsal blocks in the same shell. Avoid concurrent schema changes during the consistent InnoDB dump.

```bash
df -h /var/lib/mysql "$HOME"
umask 077
install -d -m 0700 "$HOME/helpdesk-backups"
stamp=$(date +%Y%m%d_%H%M%S)
backup="$HOME/helpdesk-backups/it_helpdesk-$stamp.sql"
dump_opts=(--protocol=socket --single-transaction --quick --no-tablespaces
  --set-gtid-purged=OFF --default-character-set=utf8mb4 --hex-blob
  --routines --events --triggers --order-by-primary --skip-comments --skip-dump-date)
sudo mysqldump "${dump_opts[@]}" it_helpdesk > "$backup.partial" &&
  test -s "$backup.partial" &&
  mv -- "$backup.partial" "$backup" &&
  sha256sum "$backup" > "$backup.sha256"
sha256sum --check "$backup.sha256"
```

### Verify the prepared backup

**Reads the prepared file and checksum.** Run on the VirtualBox VM. Use the actual path from your completed backup. The examples expect an uncompressed SQL dump that was created without `--databases`.

```bash
read -r -p "Absolute path to the prepared it_helpdesk SQL backup: " backup
test -f "$backup" && test -s "$backup"
test -f "$backup.sha256" && sha256sum --check "$backup.sha256"
```

A checksum verifies file integrity. The separate restore and comparison below verify recoverability. If the prepared backup has a different format, confirm its format before importing. For a gzip archive, first verify it with `gzip -t -- "$backup"` and extract it into a protected file with `umask 077` and `gzip -dc -- "$backup" > "$backup.restore.sql"`. Use that SQL file for the restore. If the original checksum is absent, record a new checksum for repeatability and rely on the restore to validate the database contents. Set `stamp=$(date +%Y%m%d_%H%M%S)` and define `dump_opts` from the preceding block if you are using an existing dump from a separate shell. If dump options or client versions differ, compare the restored schema, row counts and application relationships rather than relying on equivalence with the original SQL text.

### Restore and test in a distinct schema

**Creates and modifies only a QA schema.** Read the printed schema name before proceeding. The dump command omits `--databases` so it can be restored into the specified QA schema. Keep the test schema off the operational PHP connection. If testing PHP against a protected production copy, disable jobs and outbound mail before connecting.

```bash
(
  set -euo pipefail
  qa_schema="it_helpdesk_qa_$stamp"
  [[ "$qa_schema" =~ ^it_helpdesk_qa_[0-9]{8}_[0-9]{6}$ ]]
  printf 'Testing schema %s\n' "$qa_schema"
  sha256sum --check "$backup.sha256"
  sudo mysql --protocol=socket -e "CREATE DATABASE \`$qa_schema\` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci"
  sudo mysql --protocol=socket "$qa_schema" < "$backup"
  sudo mysqldump "${dump_opts[@]}" "$qa_schema" > "$backup.qa-restored"
  cmp "$backup" "$backup.qa-restored"

  sql_dir="$HOME/helpdesk-release/migrations"
  mapfile -t original_tables < <(sudo mysql --protocol=socket --batch --skip-column-names "$qa_schema" -e 'SHOW TABLES')
  test "${#original_tables[@]}" -eq 15
  sudo mysqldump "${dump_opts[@]}" "$qa_schema" "${original_tables[@]}" > "$backup.qa-before"

  if sudo mysql --protocol=socket "$qa_schema" < "$sql_dir/008_knowledge_base_attachments.sql" > "$backup.qa-order.log" 2>&1; then
    printf '%s\n' 'Unexpected result for out-of-order migration'
    exit 1
  fi
  grep 'ERROR 1824' "$backup.qa-order.log"

  migrations=("$sql_dir"/0[01][0-9]_*.sql)
  test "${#migrations[@]}" -eq 10
  sha256sum "${migrations[@]}" > "$backup.migrations.sha256"
  for migration in "${migrations[@]}"; do
    sudo mysql --protocol=socket "$qa_schema" < "$migration" || exit 1
    basename "$migration" | tee -a "$backup.qa-applied"
  done

  sudo mysqldump "${dump_opts[@]}" "$qa_schema" "${original_tables[@]}" > "$backup.qa-after"
  cmp "$backup.qa-before" "$backup.qa-after"
  sudo mysqldump "${dump_opts[@]}" "$qa_schema" > "$backup.qa-upgraded"
  sudo mysql --protocol=socket "$qa_schema" -e 'SHOW TABLES;'
)
```

The comparison uses the same explicit table list before and after migration. The isolated MySQL 8.0.42 rehearsal found those dumps byte-identical.

If any migration fails, keep its output and stop at that file. MySQL can commit successful DDL statements before a later one fails. Inspect the resulting schema before retrying. Recreate the rehearsal in a new empty QA schema if an incomplete attempt makes the state ambiguous. Keep the failed schema for inspection.

### Operational migration approval gate

**Stop here for explicit approval.** The upgrade targets `it_helpdesk` on the VirtualBox VM. After approval, pause writes from both applications and stop the scheduled jobs. Take and verify a fresh protected backup and attachment snapshot. Check the reviewed migration hashes, then apply `001` through `010` once, in order, using the operational schema. Log each successful file and stop on the first error. Keep the feature flags disabled until WSL's deployment check confirms the required tables.

A safe rollback starts by pausing writes, email and SLA jobs and disabling rollout flags. Preserve the current database and historical files before restoring. Restore into a distinct schema and reconcile post-deployment activity before changing connections. Avoid a blind restore over the shared schema. See [DATABASE_MIGRATIONS.md](DATABASE_MIGRATIONS.md).

## D. Browser verification after approved rollout

- Open [the new sign-in page](http://localhost/IT_Helpdesk_ticketing_system/login.php) and [the old sign-in page](http://localhost/it-helpdesk/login.php). Verify their styles load.
- Use dedicated test accounts for each role. Check OTP, wrong and expired codes, resend cooldown, first login with a temporary password, and protected routes before completion.
- Submit a text ticket, verify file submissions return 415, and check that direct access to legacy files is blocked.
- Author an article as IT Staff and submit it. Use Admin to approve and publish. Check only published articles appear to Employees. Submit a replacement and check the first published version remains visible until the replacement is published.
- Check role-specific dashboards, notification scope, styling and any changes to the old application. Use the read-only Apache HTTP checks above for sensitive paths.


## E. Git review, staging, commit and push

**Read-only.** Run these in WSL from the checkout. The raw diff reports the checkout's existing CRLF differences. The second diff displays substantive content.

```bash
git status --short --branch
git diff --check
git diff --ignore-space-at-eol
git check-ignore --no-index config/database.php .env .env.local uploads/private.txt backups/production.sql run.log
```

Stage only reviewed paths. Exclude local configuration, credentials, backups, generated dependencies and test fixtures. Check the staged diff before committing and push only to the intended branch.
