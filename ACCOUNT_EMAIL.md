# Account emails and password setup

## Configuration

Use the existing Composer installation of PHPMailer and the protected Apache SMTP configuration. See [Apache example](deploy/apache/account-email.conf.example). Keep the private configuration outside the web root and repository. Disable PHP error display, exception arguments and SMTP debugging.

- Keep `HELPDESK_TEMP_PASSWORDS=1` and `HELPDESK_LOGIN_RATE_LIMIT=1` after verifying the existing temporary password and throttling tables (004 and 007). This change needs no migration.
- Keep `HELPDESK_SMTP_USER` and `HELPDESK_SMTP_PASSWORD` private. The mailer uses Gmail STARTTLS on port 587.
- Set `HELPDESK_PUBLIC_URL` to the HTTPS application base including its mount path. The mailer appends `/login.php`. For a local demonstration use `http://localhost/IT_Helpdesk_ticketing_system`. Localhost links work only on the machine hosting the site. A loopback Apache address defaults to localhost and the current application mount.
- Set `HELPDESK_ADMIN_EMAIL` to the monitored support mailbox. If unset, the sender address appears as the administrator contact.
- Validate Apache configuration before reloading. Deploy the complete release, including removal of obsolete sign-in routes and assets.

## Workflow

Account creation and Admin resets email a random temporary password to the saved address after the transaction commits. Reset invalidates the previous password and existing sessions. The password expires after 24 hours. Treat these emails as sensitive and never forward them.

Sign in with the temporary password to start a restricted ten-minute setup session. Use a different password of at least eight characters and at most 72 bytes. After replacement, sign in normally. An expired setup session requires another sign-in.

SMTP acceptance does not guarantee inbox delivery. If sending fails, the account or reset remains saved. Verify the address, public URL, administrator mailbox and SMTP service. Save any address correction before choosing **Reset & Email Password** to invalidate the previous credential and send a fresh one.

## Verification

Repeated sign-in attempts returned HTTP 429. PHP syntax checks passed for all changed PHP entry points and helpers.

Isolated Ubuntu WSL Apache and VirtualBox MySQL, 14 December 2026. Gmail SMTP accepted the welcome and administrator reset messages. The test checked outgoing MIME in memory for both HTML and plain text, escaped personalization, registered address, role, sign-in URL and administrator contact. Inbox placement and rendering in Gmail were not independently checked.

Both flows passed direct setup, blocked dashboard access before replacement, eight-character acceptance, short and oversized password rejection, temporary password reuse rejection and subsequent permanent login. No additional email was sent. Reset invalidated the previous session and password. Missing CSRF prevented creation. Employee access to Admin users returned 403. Expired credentials and superseded setup sessions were rejected. With SMTP unavailable, both operations displayed recovery instructions.
