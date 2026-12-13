# IT Helpdesk Ticketing System

PHP, PDO MySQL, Apache, and vanilla JavaScript. The application has separate Employee (`user`), IT Staff (`it_staff`), and Admin (`admin`) portals. The existing CSS and routing conventions apply under both a named Apache directory and the web root.

## Demonstration

- Sign in as Admin to create an Employee with a temporary password. The Employee verifies the Gmail code, replaces the temporary password and signs in normally on subsequent visits.
- Submit a text ticket as Employee, assign it as Admin, then reply and resolve it as IT Staff. The Employee can confirm resolution or reopen it.
- As IT Staff, save a draft or submit an article for review. Admin can reject it with feedback or approve and publish it. Employees can search and read published articles only.

See [role permissions](ROLE_PERMISSIONS.md), [verification results](TEST_REPORT.md) and [OTP setup](OTP_SETUP.md).

## Start the existing WSL checkout

1. Keep the Apache symlink at `/var/www/html/IT_Helpdesk_ticketing_system` pointing to the Windows checkout under `/mnt/c/Users/Rhaiza/Documents/GitHub/IT_Helpdesk_ticketing_system`. Keep the existing Apache site and PHP configuration.
2. Use PHP 8.1 or later with PDO MySQL, sessions, and Fileinfo. Keep the installed local `config/database.php` untracked. It must expose `db(): PDO` and point at the MySQL VM. Use the account and schema assigned to this application.
3. From the project directory, run `php test_connection.php` to verify database access. The web diagnostic requires an Administrator session.
4. Open [the local sign-in page](http://localhost/IT_Helpdesk_ticketing_system/login.php). Existing installations use their existing Administrator account. For a fresh empty database only, load the base schema according to [DATABASE_MIGRATIONS.md](DATABASE_MIGRATIONS.md) and use `setup_admin.php` to initialize the roles and first administrator. Restrict both setup URLs after initialization.

## Enable the audited features

Use the execution order and backup procedure in [DATABASE_MIGRATIONS.md](DATABASE_MIGRATIONS.md). Apply and verify the migrations in an isolated database before enabling flags. Set these variables for Apache PHP, and separately for any CLI jobs. Under mod_php, scoped Apache `SetEnv` directives can supply them. Under PHP-FPM, use the corresponding pool environment settings.

| Variable | Value and requirement |
| --- | --- |
| `HELPDESK_REQUIRE_OTP` | `0` for first-time and reset verification only. Setting this to `1` also requires OTP for permanent passwords. See [OTP setup](OTP_SETUP.md). |
| `HELPDESK_MAIL_FROM` | Notification jobs only. A valid sender address authorized by the configured PHP `mail()` transport. Configure SMTP through the host mail relay. |
| `HELPDESK_KB_APPROVAL` | `1` after migrations 003 and 008. The repository schema check still expects the historical file metadata table. Imported legacy articles enter the Admin review queue. |
| `HELPDESK_TEMP_PASSWORDS` | `1` after migrations 002, 004 and 007 and verified Gmail SMTP configuration. Temporary passwords always require OTP. Administrators see new temporary passwords on a one-time response and deliver them through an approved private channel. |
| `HELPDESK_TICKET_CONFIGURATION` | `1` after migration 005. Open **Admin → Settings** to configure categories and SLA targets. |
| `HELPDESK_LOGIN_RATE_LIMIT` | `1` after migration 007. Enables account-and-IP and IP-only login throttling. |
| `HELPDESK_SLA_WARNING_MINUTES` | Optional warning lead time for the SLA job. Defaults to 15 minutes. |
| `HELPDESK_EMAIL_NOTIFICATIONS` | `1` after migration 010 to enable the scheduled notification mail job. Requires a verified mail transport. |
| `HELPDESK_PUBLIC_URL` | Absolute HTTPS base URL used in email, including the app mount and without `login.php`. A local HTTP URL can be used with the QA mail collector. |

Migrations 001 and 006 activate internal notes and canned responses when their tables exist. After migration 009, schedule `php bin/check_sla.php` with the application configuration at an interval shorter than the warning window. It creates in-app alerts and records one event per ticket, target, and severity.

After migration 010, schedule `php bin/send_notification_email.php` if email notifications are enabled. Use the migration's initial baseline to decide when to start generating email on a shared deployment. Messages contain only a sign-in link, and the job rechecks recipient permissions before sending. Configure and test the host mail relay before enabling live delivery.

Knowledge Base articles and tickets accept text only. Preserve historical files and metadata in backups and keep legacy upload directories blocked from HTTP access.

Install the scoped [Apache access rules](deploy/apache/it-helpdesk-private.conf) using the WSL commands in [DEPLOYMENT.md](DEPLOYMENT.md). Operational rollout uses the existing `it_helpdesk` schema on VirtualBox. The runbook separates the backup and isolated restore rehearsal from the approval gate for live migrations.

## Documentation

- [Deployment checklist](DEPLOYMENT.md)
- [Feature audit](FEATURE_AUDIT.md)
- [Implementation report](IMPLEMENTATION_REPORT.md)
- [Test report](TEST_REPORT.md)
- [Database migrations](DATABASE_MIGRATIONS.md)
- [Role permissions](ROLE_PERMISSIONS.md)
