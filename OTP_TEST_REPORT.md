# OTP validation and academic demonstration

## Operational rollout on branch rai

The verified backup restored successfully on the VirtualBox server. The 15 table definitions, counts and ordered row digests matched. The guarded live migration rechecked the backup, restore manifest and migration checksums. Migrations 002, 004 and 007 applied to it_helpdesk over TLS. The postflight comparison confirmed all 15 pre-existing tables were unchanged and all three added tables were empty. Both user foreign keys, primary keys and the rate-limit age index were present.

Apache enabled the separately scoped live configuration, passed syntax validation and reloaded successfully. The login page returned HTTP 200. Anonymous Admin dashboard access returned 302. Database configuration, vendor autoloader, Composer lock file and the example Apache OTP configuration returned 403.

**Live smoke test passed.** An existing Admin signed in and created a Demo Employee. The Employee verified the code delivered through Gmail, completed mandatory password replacement and signed in again without OTP. The Employee created ticket 2, the Admin resolved it and the Employee saw the resolution. The pilot account and resolved ticket were retained. The lab results below are separate.

## Password setup UI follow-up

The operational Apache mount resolves to the updated checkout. Anonymous access to the password setup page returned HTTP 302 to login. Both stylesheets, the password setup script and the background image matched their local files byte for byte over HTTP. PHP lint passed. The PHP request handler through the closing PHP tag matched the previously deployed version after line-ending normalization.

The isolated WSL Apache template preview passed Chrome checks at 320, 768 and 1366 CSS pixels for card centering and fit, both visibility controls, strength and match feedback, multibyte length handling and CSRF field presence. The card reached its 440 px maximum on tablet and desktop.

The live Gmail and password replacement results above predate the visual update. No authenticated live rendering of the redesigned card was observed during this follow-up. No additional account, password reset or OTP was requested.

## VirtualBox integration run on branch rai

The private connection and mail files both passed owner, non-symlink and mode 600 checks. The isolated test used a separate Apache process on Ubuntu WSL loopback port 18769 with its own application copy, PHP session directory and database adapter. It excluded operational config. The adapter checked the authenticated account, selected database, TLS cipher and lack of visibility of the operational database. The lab used encrypted MySQL transport without server certificate identity verification. Gmail STARTTLS certificate verification succeeded.

| Check | Observed evidence |
|---|---|
| Database isolation | MySQL 8.0.42, hd_otp_lab@192.168.56.1, helpdesk_otp_test_4823575, TLS_AES_128_GCM_SHA256 |
| Guarded migration script | 002, 004 and 007 applied successfully after the empty-schema and operational visibility checks |
| Schema metadata | All three tables InnoDB. Both user_id primary keys reference users. Rate limits have a bucket primary key and window_started age index |
| Permanent accounts | Admin, IT Staff and Employee sign-ins returned 302 to the appropriate dashboard and 200 on dashboard GET. Every cross-role dashboard request returned 403. Inactive credentials were rejected |
| Account creation | Admin created a new Employee through admin/users.php. The temporary login redirected to verification after SMTP acceptance. Dashboard and password setup returned 302 to login before verification |
| Administrator reset | Admin reset a separate IT Staff account. The existing staff session redirected to login, prior credentials failed and MySQL confirmed one active temporary credential |
| Gmail and first-time verification | The recipient confirmed Gmail inbox delivery and submitted the code privately. Immediate resend was blocked and an invalid submission reduced remaining attempts to four. The emailed code returned 302 to password setup. Revisiting verification and opening the dashboard before setup both redirected to login |
| Permanent password | Reusing the temporary password as the permanent password was rejected. A distinct password redirected to the Employee dashboard (GET 200). The temporary password then failed. A fresh session using the permanent password redirected directly to the dashboard without another OTP. MySQL confirmed no temporary credential, zero remaining guesses, one password change and two login audit entries |
| Employee administrator reset | PASS. A lab administrator reset the same Employee. Gmail accepted the second message and the recipient submitted the new code privately. Verification returned 302 to mandatory password setup. The dashboard remained blocked before replacement. Reusing the temporary password failed. A distinct password led to HTTP 200 on the Employee dashboard. The temporary credential failed afterward and a fresh permanent login redirected directly to the dashboard |
| Final database reconciliation | The Employee had one administrative reset audit event, two temporary-password changes and four login events across both flows. Zero temporary-password rows and zero remaining OTP attempts for that Employee. Ticket 1 remained Resolved. The reset runner reported both checks passed and exited 0 with empty stderr |
| Challenge checks | Real Apache and MySQL with separate synthetic challenge rows passed expiry, mismatched session, correct code, reuse rejection, five incorrect guesses, exhaustion, ten-guess account cap and four-issuance cap. These controlled function tests used synthetic timestamps |
| Ticket lifecycle | Employee created ticket 1. Another Employee received 404. Admin assigned it to IT Staff. Staff changed it to In Progress and Resolved. MySQL confirmed each update and four history rows. Employee saw Resolved. Missing CSRF on ticket creation returned 403 |
| Lab HTTP isolation | vendor/autoload.php, includes/bootstrap.php, config/database.php, .helpdesk-otp-lab.conf, private/ and composer.json returned 403 |

### Scope and limitations

The initial runner stopped after first-time login succeeded because its cooldown query subtracted unsigned timestamps. The external runner resumed with signed arithmetic before the reset. No application change was needed. The second administrator used a fresh lab session. Prior-session revocation and prior permanent password rejection were checked on the separate IT Staff reset. Full mailbox verification was exercised on the Employee account. Admin and IT Staff permanent sign-in and authorization were exercised separately. Real inbox delivery succeeded twice. Transport failure was simulated. Tests did not include simultaneous requests, live deployment or a production backup restore. No production migration, commit or push was performed.

## Earlier Apache hardening on branch rai

Ubuntu WSL Apache was active. A connection without a database selected reported MySQL 8.0.42 and client host 192.168.56.1. No operational records were queried or changed for this check.

On the existing localhost mount, composer.json, composer.lock and vendor/composer/installed.json initially returned HTTP 200. A separate deny-only Apache rule in /etc/apache2/conf-available/helpdesk-package-privacy.conf passed apache2ctl configtest and was enabled with a reload. OTP settings were unchanged.

After reload, all 14 requests below returned HTTP 403. Response bodies were discarded. The public assets/css/otp.css control returned HTTP 200.

- composer.json, composer.lock, vendor/composer/installed.json, vendor/autoload.php
- deploy/apache/otp.conf.example, .git/HEAD, config/database.php, includes/bootstrap.php
- migrations/002_login_verification.sql, private/, backups/, .env, .helpdesk-otp-test.cnf, bin/test_otp_migrations.sh

The lab helper passed Python syntax parsing and the migration guard passed bash syntax validation. The integration results above supersede the preliminary checks below.

## Historical checks with simulated dependencies before VM provisioning

The temporary Apache instance used mod_php 8.5 on 127.0.0.1 with its own session directory and an application copy that excluded operational config. The test fixtures used PDO doubles with synthetic records. A temporary mail transport passed the generated code in memory over a local Unix datagram socket instead of contacting Gmail. The fixtures were external to the project. No test bypass is deployed.

| Check | Observed result |
|---|---|
| PHP syntax | 68 project files passed php -l, excluding vendor |
| Composer | Installed PHPMailer 7.5.0. Composer reported no advisories |
| Anonymous HTTP requests | 302 to /login.php for verification, password setup, all three dashboards, Employee create-ticket and IT Staff tickets |
| Login and verification template | HTTP 200 including OTP CSS and JS |
| Missing login CSRF | Initially rejected as HTTP 500 under Apache. After changing the shared response, HTTP 403 with invalid-token message |
| HTTP flow with doubles | inactive PASS, failure PASS, admin PASS, it_staff PASS, user PASS, temp PASS |
| Temporary flow with doubles | Password rejection, session rotation, masked address, invalid and correct codes, protected dashboard before setup, old password rejection, successful change and later permanent login passed |
| Challenge functions with doubles | Wrong account and session, correct code, reuse, expired timestamp, five wrong attempts, exhausted challenge, account cap, cooldown, issuance cap and missing SMTP settings passed |
| Chrome against Apache fixture | At 320, 390, 500 and 1264 CSS pixels the card fit and cleared the logo. Formatted input normalized to six digits. Cooldown and expiry displayed. No real mobile device tested |
| Database guard | The initial account lacked CREATE DATABASE permission. The script refused missing private credentials before the dedicated account was provisioned |
| Delivery failure | Missing configuration and simulated transport exceptions blocked sign-in |

## Manual demonstration in the isolated lab

1. Follow [OTP setup](OTP_SETUP.md). Verify the selected schema and restricted user from the lab connection before opening the lab URL. Use synthetic names and mailboxes under your control. Keep credentials and OTPs hidden during screen sharing.
2. Sign in with an existing permanent administrator. Verify no OTP. Create an active Employee in Admin user management. Deliver the one-time temporary password privately. Check the receipt appears only once.
3. Use a separate private browser window. Reject an incorrect password. Submit correct credentials and confirm the masked address, timer, inbox arrival, sender, personalized greeting and five-minute notice. Check the OTP database row contains only hashes and metadata.
4. Try the dashboard and password-change URLs before verification. Expect login redirects. A second browser without the pending session must also be redirected. Return to the verification tab without navigating it back to login.
5. Submit an incorrect code and check the remaining attempts in the lab. Test five incorrect codes on a separate account, then submit its correct code and verify rejection. Wait five minutes on another challenge and verify expiry. Use separate sessions and accounts to avoid overlapping limits.
6. Verify immediate resend is blocked. After 60 seconds request another code. Confirm the previous code fails. Test four sends in 15 minutes and rejection of the fifth. Across replacements exhaust ten guesses within 15 minutes and verify HTTP 429 on the next eligible guess.
7. Paste the current correct code. Confirm password setup is mandatory, the dashboard remains inaccessible and reusing the verification URL fails. Reject mismatches, a short password and the temporary password. Submit a new matching password of 12?72 bytes.
8. Confirm Employee dashboard access and removal of the temporary record. Log out. Verify the old temporary password fails and the permanent password works without OTP. Repeat setup for IT Staff and Admin, verifying their respective dashboard paths.
9. From another admin account reset an existing test user's password. Confirm the previous session is invalid, the old password fails and the replacement requires OTP and a new password. Test deactivation and email changes during pending verification.
10. Remove the lab SMTP password temporarily, reload Apache and confirm delivery failure blocks temporary login while permanent login remains available. Restore the protected configuration and reload. Check delivery again after cooldown.
11. Create a synthetic ticket as Employee, assign it as Admin, update and resolve it as IT Staff, then check Employee visibility and permissions. Check another Employee cannot open it.
12. Repeat on a phone-sized viewport and with keyboard alone. Check focus visibility, paste with a leading zero, expiry, resend, loading and back-to-login cancellation. Record only pass/fail outcomes, timestamps and redacted screenshots.
