# First-time sign-in and administrator resets

Use Ubuntu WSL 2, Apache with mod_php and the VirtualBox MySQL server. Keep the operational mount unchanged until isolated testing passes and the owner approves migration. Do not enable flags on a mount missing the three tables. The bootstrap checks enabled features on web requests.

## Start Ubuntu and Apache

From PowerShell run `wsl -d Ubuntu`. Start the Ubuntu VirtualBox VM and its MySQL service. In WSL run

```bash
cd /mnt/c/Users/Rhaiza/Documents/GitHub/IT_Helpdesk_ticketing_system
git status -sb
sudo service apache2 start
sudo service apache2 status
php -m | grep -E 'pdo_mysql|openssl'
```

Use Linux PHP and Composer. On this machine the Composer archive is available at `/mnt/c/ProgramData/ComposerSetup/bin/composer.phar`. From each checkout run `php /mnt/c/ProgramData/ComposerSetup/bin/composer.phar install --no-dev --no-interaction` with unzip or PHP zip installed. Do not use the Windows PHP server. Keep server and VM clocks synchronized.

## Isolated database and mount

### VirtualBox administrator terminal

For this VM, MySQL reported the WSL client as 192.168.56.1. Use the following interactive block once. First generate a unique 32-character password in a password manager using mixed case, digits and symbols from !@%+-. Use a private terminal. Each statement runs separately. Stop if any statement fails and inspect the partial setup before retrying.

```bash
sudo python3 - <<'PY'
import getpass,re,subprocess,sys
def sql(q):
    r=subprocess.run(['mysql','-N','-B'],input=q,text=True,capture_output=True)
    if r.returncode:
        sys.exit('Stopped. MySQL error '+str(re.findall(r'ERROR [0-9]+',r.stderr)))
    return r.stdout.strip()
p=getpass.getpass('New test password (hidden): ')
if not re.fullmatch(r'[A-Za-z0-9!@%+\-]{24,64}',p) or p!=getpass.getpass('Repeat: '):
    sys.exit('Check password format or match')
d='helpdesk_otp_test_4823575'
a="'hd_otp_lab'@'192.168.56.1'"
g=d if sql('SELECT @@partial_revokes')=='1' else d.replace('_',r'\_')
sql('CREATE DATABASE `'+d+'` CHARACTER SET utf8mb4')
sql("CREATE USER "+a+" IDENTIFIED BY '"+p+"' REQUIRE SSL")
sql('GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, REFERENCES ON `'+g+'`.* TO '+a)
print(sql('SHOW GRANTS FOR '+a))
PY
```

This uses Ubuntu's local MySQL administrator socket and sends SQL over standard input. Underscores in the grant are escaped when the server treats them as wildcards. See [MySQL GRANT](https://dev.mysql.com/doc/refman/8.0/en/grant.html).

### Windows PowerShell and Ubuntu WSL

Run `wsl -d Ubuntu` in Windows PowerShell. In the WSL repository directory run `python3 bin/configure_otp_lab.py db` as the normal user. The prompt is hidden. Then run `python3 bin/configure_otp_lab.py mail` after creating the Google App Password described below. This writes a separate owner-only ~/.helpdesk-otp-lab.conf for a dedicated lab Apache instance. Never include this file globally in the operational service. Both helpers refuse to overwrite existing configuration. Check modes only with `stat -c '%a %n' ~/.helpdesk-otp-test.cnf ~/.helpdesk-otp-lab.conf`.

### Lab checklist

1. Ask the VM administrator for an empty database named `helpdesk_otp_test_4823575` and a dedicated user limited to that schema from the WSL host. Grant CREATE, REFERENCES, SELECT, INSERT, UPDATE and DELETE there only. Never reuse the application's database user. A grant with access to the operational schema fails the script check.
2. Use the private WSL configuration helper above. The guard requires hd_otp_lab@192.168.56.1 and TLS. Keep the file outside the checkout.
3. Run `bash bin/test_otp_migrations.sh`. It checks for the dedicated empty schema, skips the dump's unrelated USE directive, creates the base structure without user data, applies only 002, 004 and 007 and checks for the three tables. Stop on any error. MySQL DDL can commit independently. Inspect partial state before retrying. Never point this script at production.
4. Use a fresh private Apache directory for the test copy, e.g. `/var/www/html/helpdesk-otp-lab`. Copy only the application PHP entry points, admin, it_staff, user, api, includes, assets and Composer files. Do not copy config, uploads, hidden files, private data or symlinks. Install dependencies inside that directory. Bind the lab to local access with Apache `Require local` and deny HTTP access to config, includes and vendor. Use a distinct URL path to separate session cookies.
5. Create a new lab-only `config/database.php` with a `db(): PDO` function. Use only the dedicated test credentials from a protected file outside the document root readable by Apache. Hardcode the lab schema in its MySQL DSN, use native prepares and exception mode and abort unless `SELECT DATABASE()` returns exactly `helpdesk_otp_test_4823575`. Never include the operational configuration or fall back to it. Seed synthetic roles admin, it_staff and user (Employee) and an initial test administrator with a locally generated password hash. Use only approved test mailboxes.

## Gmail SMTP and OTP key

1. Enable Google 2-Step Verification for the sending account and create a [Google App Password](https://support.google.com/accounts/answer/185833?hl=en). Organization policy may prevent this. Use a dedicated sender. Supply its full Gmail address and app password without spaces. PHPMailer uses authenticated [Gmail SMTP](https://support.google.com/a/answer/176600?hl=en) over STARTTLS on port 587. Allow outbound DNS and TCP 587. Keep TLS certificate validation enabled.
2. From the repository run

```bash
sudo install -m 600 -o root -g root deploy/apache/otp.conf.example /etc/apache2/conf-available/helpdesk-otp-lab.conf
sudoedit /etc/apache2/conf-available/helpdesk-otp-lab.conf
```

   Use the exact lab Directory path only. Replace all placeholders privately. Generate the independent HMAC key with `openssl rand -hex 32` in a private terminal and store it only in the protected configuration. Keep secrets out of logs, screenshots, shell arguments and Git. Do not expose phpinfo or environment dumps. The application reads Apache environment variables directly. It does not parse .env files.
3. Keep HELPDESK_TEMP_PASSWORDS=1, HELPDESK_REQUIRE_OTP=0 and HELPDESK_LOGIN_RATE_LIMIT=1. The second flag controls extra OTP for all permanent passwords. Enabling temporary passwords always requires verification on creation and reset. HELPDESK_MAIL_FROM and the scheduled notification relay are separate.
4. Run `sudo a2enconf helpdesk-otp-lab`, then `sudo apache2ctl configtest && sudo service apache2 reload`. Visit `http://localhost/helpdesk-otp-lab/login.php`. Use HTTPS outside localhost. Confirm real receipt before declaring success. If delivery fails check sender, Google policy, key, clock, firewall and Composer installation without enabling SMTP debug output.

## Operational migration and rollback

**Pending separate approval.** Only after isolated testing and approval, schedule a maintenance window, verify the target schema, take an encrypted or access-restricted backup outside the repository and verify restoration on a separate disposable schema. A sample backup command for a preconfigured private MySQL login path is

```bash
set -eu
umask 077
dir=$(mktemp -d "$HOME/helpdesk-backup.XXXXXXXX")
cd "$dir"
mysqldump --login-path=helpdesk-backup --single-transaction --quick \
  --routines --events --triggers --no-tablespaces --set-gtid-purged=OFF \
  it_helpdesk > it_helpdesk.sql
test -s it_helpdesk.sql
sha256sum it_helpdesk.sql > it_helpdesk.sha256
sha256sum -c it_helpdesk.sha256
```

Use the Ubuntu VirtualBox terminal for the backup with a locally configured MySQL login path. Stop writes and scheduled jobs during the window and prevent concurrent schema changes. Verify engine types and backup privileges first. The consistent snapshot applies to transactional tables. See the [MySQL backup reference](https://dev.mysql.com/doc/refman/8.0/en/mysqldump.html). Retain a protected copy outside the VM. Separately preserve the working application, dependencies and Apache configuration in protected storage. The working tree includes uncommitted files, so a Git revision alone cannot reconstruct it.

Rehearse recovery on a disposable, network-isolated MySQL instance with event scheduling and outgoing mail disabled. Use a restore-only account with no live access. Verify the checksum again, create an empty it_helpdesk database on that disposable instance and import with `mysql --login-path=restore-only it_helpdesk < it_helpdesk.sql`. Verify table definitions, counts for users, roles, tickets and history, and check triggers, routines and events against the preflight inventory. Stop if backup or rehearsal fails.

Review the existing tables and foreign keys. Apply migrations/002_login_verification.sql, migrations/004_temporary_passwords.sql and migrations/007_login_throttling.sql in order using the authorized MySQL client connected to it_helpdesk. Check SHOW CREATE TABLE for each table and compare with the migration. Do not import erp_helpdesk.sql into the operational database. No new columns or record backfill are required. Install the locked dependencies and configure a separately scoped Apache file for the production mount only after schema validation. Verify the existing private-path restrictions including vendor and test permanent sign-in before opening account creation.

Activate only the operational Directory scope with TEMP_PASSWORDS and LOGIN_RATE_LIMIT enabled and REQUIRE_OTP disabled (all names prefixed HELPDESK_). Keep lab credentials separate. Validate with `sudo apache2ctl configtest && sudo service apache2 reload` in WSL. Check permanent sign-in and role access, private HTTP paths, and an explicitly authorized pilot account through delivery, setup and subsequent sign-in. Monitor errors and ticket access before reopening issuance. Stop rollout on schema mismatch, unexpected OTP for permanent users, mail failure or access regression.

For rollback, stop new account issuance and resets. MySQL DDL may already have committed. Record which steps succeeded and keep the three additive tables. Check outstanding temporary credentials including expired rows with `SELECT COUNT(*) FROM user_temporary_passwords` if the table exists. Resolve outstanding temporary credentials with the verified flow before disabling it. Temporary issuance replaces the prior hash and disabling the feature cannot restore it. If SMTP is unavailable, keep affected users blocked and arrange authorized recovery. Restore the prior code and Apache configuration together, validate configuration and reload. Recheck role access and ticket visibility. Do not drop tables or overwrite current records. Any data recovery requires a separately approved restore plan accounting for subsequent ticket and account activity.
