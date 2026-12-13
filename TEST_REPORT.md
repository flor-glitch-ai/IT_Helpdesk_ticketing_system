# Test report

## Final submission on rai

- **Operational WSL Apache and VirtualBox MySQL.** The [authentication report](OTP_TEST_REPORT.md) records live Admin login, Gmail verification, mandatory password replacement, subsequent permanent login and ticket resolution. The later password UI was checked separately in an isolated browser preview.
- **Ticket regression on isolated MySQL.** All three roles viewed and replied to a text ticket. Assignment, resolution, reopening, High priority, SLA deadline, notifications and history passed. File submissions returned 415 without creating attachment rows.
- **Knowledge Base on isolated MySQL.** Drafts, submission, review, rejection feedback, revision, resubmission, direct Admin publishing, publication replacement and published-only Employee browsing passed. Role, ownership, CSRF and direct URL checks passed. File uploads returned 415 and the retired action returned 403. Chrome checked six views at 320, 768 and 1366 pixels, including preview scrolling, focus return and confirmation cancellation.
- **Final operational checks.** Login and both Knowledge Base assets returned 200. Anonymous requests to all three Knowledge Base pages redirected to login. Both retired download endpoints returned 410 and a direct legacy upload path returned 403. The live database satisfies the committed Knowledge Base schema check.

## Historical test runs before the final rollout

The earlier attachment results below describe retired functionality.

Tests ran against synthetic data in a socket-only MariaDB 11.8.6 instance and local PHP 8.5.4 server. OTP mail was captured by a temporary local transport. It did not reach an external mailbox. Live Apache checks used read-only HTTP requests. No production migrations or operational record changes were made.

| ID | Role | Test | Expected | Actual | Result |
| --- | --- | --- | --- | --- | --- |
| AUTH-01 | All | Valid password and OTP | Role dashboard reachable after OTP | Admin, Staff and Employee dashboards returned 200 after verification | Pass |
| AUTH-02 | Employee | Direct dashboard before OTP | Redirect to login | 302 to login | Pass |
| AUTH-03 | Employee | Bad, expired and exhausted OTP | Reject and leave the session restricted | Rejected with a generic message | Pass |
| AUTH-04 | Employee | Resend, cooldown and OTP reuse | Wait during cooldown, issue a fresh code afterward, reject reuse | Wait message, fresh captured mail, and redirect when reentering consumed verification route | Pass |
| AUTH-05 | Anonymous | Excess sign-in requests | Limit credential attempts | Thirteenth request for the same account/IP returned 429 | Pass |
| AUTH-06 | Admin / Employee | Generated password and first sign-in | Temporary password requires replacement before role access | Dashboard stayed restricted until password replacement | Pass |
| AUTH-07 | Admin / Employee | Account deactivation | Existing authenticated request denied | Notification API changed to 401 after synthetic deactivation | Pass |
| AUTH-08 | Admin | Logout | GET leaves the session intact. A token-bearing POST signs out. | Subsequent dashboard access redirected to login | Pass |
| AUTH-09 | All | Real email relay and MySQL 8 staged OTP integration | Mail reaches configured accounts and completes sign-in | Mail tested only with the local collector | Blocked |
| TICKET-01 | Employee | Create own ticket with a diagnostic attachment | Stored privately and downloadable by owner | Submission returned 302. The owner downloaded the fixture bytes. | Pass |
| TICKET-02 | Employee | Another employee's ticket and file | Access denied | Ticket returned 404 and attachment returned 403 | Pass |
| TICKET-03 | Employee / IT Staff | Queue filters and pagination endpoints | Filtered list renders within role scope | Query URLs returned 200. Browser pagination was outside this check. | Pass |
| TICKET-04 | IT Staff / Employee | Claim, public reply, resolve, confirm and reopen | Visible reply, correct status history and allowed transitions | Reply displayed. Fixture SQL confirmed Closed then Assigned. | Pass |
| TICKET-05 | All | Staff internal note | Admin can read. Employee page and API exclude the note. | Note present only in authorized ticket response | Pass |
| TICKET-06 | IT Staff | Canned reply creation | Owner can save and select template | Reply editor rendered stored fixture template | Pass |
| TICKET-07 | Employee | Escape rich formatting markup | No raw HTML injection | Formatting output escaped the input script tag | Pass |
| KB-01 | Employee / IT Staff | Draft view, search and approval attempt | Unauthorized users cannot read or approve drafts | Direct draft URL returned 404. Search excluded the draft and staff approval was rejected. | Pass |
| KB-02 | All | Submit, approve, publish and revise | Only published version visible to employees | Published content remained available while the new revision was private | Pass |
| KB-03 | All | Request changes with feedback | Only the author and reviewers can see feedback | Staff saw review feedback. The employee response excluded it. | Pass |
| KB-04 | All | Download before and after publication | Accessible to employees only while published | Status and file bytes matched each state | Pass |
| ADMIN-01 | Admin / IT Staff | Category controls and role restriction | Category changes require Admin permission | Staff received 403. Deactivation blocked new use and preserved existing labels. | Pass |
| SLA-01 | Admin | Configure response and resolution targets | New ticket receives configured snapshots | SQL confirmed 30- and 180-minute targets | Pass |
| SLA-02 | Admin / IT Staff | In-app alerts and deduplication | One warning and one breach with no duplicates | CLI runs returned two events, then zero | Pass |
| REPORT-01 | Admin | Read reports with configured targets | Report displays measured compliance | Report returned 200 and showed compliance section | Pass |
| ROUTE-01 | Anonymous | Actual Apache login, guards and assets | Assets and login succeed. Protected endpoints require authentication. | Login and JS returned 200, protected pages redirected, notifications API returned 401 | Pass |
| DEPLOY-01 | Anonymous | Read Apache repository and migration paths | Apache denies protected paths | Repository HEAD and migration SQL returned 200. Apache administration is unavailable in this session. | Fail |
| STATIC-01 | Developer | PHP and migration checks | PHP passes syntax checks and migrations install in the isolated schema | All 64 PHP files passed syntax checks. All ten migrations applied on the QA server. | Pass |
| REG-01 | All | Full asset, maintenance, approval and responsive browser regression | Existing supported paths remain usable | Not exhaustively tested | Not Run |
| REG-02 | Admin | Concurrent admin deactivation | One active Admin remains | Across two PHP instances, one action took effect. The remaining Admin could not deactivate their own account. | Pass |
| UI-01 | Shared | Confirmation dialog at narrow and desktop widths | Centered, no clipping, internal scroll, focus and submitter preserved | Headless Chrome fixture passed at 500 and 1,350 CSS pixels. No console messages captured. | Pass |
| TICKET-08 | IT Staff | Parallel assignment claim and reassignment | One claimant wins. Transfer updates permissions. | Two PHP instances wrote one assignment history entry. The new assignee gained access and the former assignee lost access. | Pass |
| AUTH-10 | Admin | Administrative reset | Generated credential and existing session revoked | Reset displayed a temporary credential. The target's earlier notification API session returned 401. | Pass |
| NOTIF-01 | Employee | Mark notification read and exercise staff-only filter | Can update own visible notice only | Foreign notice remained unread and the staff-only review event was omitted from the API. | Pass |
| ROUTE-02 | All | Authenticated GET smoke | Main pages and APIs open for their role | 26 main pages opened. Each role could use the notification API. CSV export and guarded Admin setup behaved as expected. | Pass |
| UI-02 | Employee | Ticket image drop, preview and remove | File selectable by drop. Preview appears and clears on removal. | Headless Chrome fixture passed at two widths. | Pass |
| NOTIF-02 | Worker | Configured notification email and repeated job run | Send one generic message, skip restricted event and avoid duplicates | Local collector received one message. Job skipped the staff-only event for the employee. Second run sent zero. | Pass |
| AUTH-11 | Employee | Session idle expiry | Expire session in both API and browser routes | Synthetic elapsed session returned API 401 and redirected the dashboard to sign-in. | Pass |
| KB-05 | Admin / IT Staff | Reject, revise, approve separately, publish and archive | Preserve rejection and keep approved content private until publication | Each transition succeeded and employee access matched the publication state. | Pass |
| KB-06 | Admin | Import legacy row with nullable content | Copy row for review without publishing it | Migration created one Pending Approval revision with empty content. | Pass |
| TICKET-09 | Employee | Mislabelled image upload | Skip invalid bytes, preserve ticket and show feedback | No attachment row was stored. The ticket displayed the skipped-file message. | Pass |
| LIVE-01 | All | Authenticate and exercise live PHP/MySQL with the new rollout flags | Full production acceptance criteria met | Live writes and schema changes withheld pending staging and approval | Blocked |


## VirtualBox MySQL follow-up

The operational schema was inspected read-only. The following write tests ran on a separate MySQL Community Server 8.0.42 instance with the exact table definitions and synthetic data.

| ID | Test | Actual | Result |
| --- | --- | --- | --- |
| MYSQL-01 | VM metadata and migration conflicts | MySQL 8.0.42 Ubuntu build, 15 InnoDB tables, live category collation, and no existing migration-target names. | Pass |
| MYSQL-02 | Synthetic MySQL backup and restore | A dump restored into a separately named schema and produced an identical dump. | Pass |
| MYSQL-03 | Migration order and preservation | All ten migrations passed. All original definitions and rows matched. New table count was 30 and foreign-key count was 37. Invalid note reference was rejected. | Pass |
| MYSQL-04 | Dependency failure and recovery | Out-of-order 008 failed with 1824. The correct order recovered the disposable schema. | Pass |
| MYSQL-05 | Application on unmigrated schema | Three roles signed in. Fifteen pages opened, legacy attachment downloaded, and nullable notice remained visible. | Pass |
| MYSQL-06 | Premature feature activation | Enabling Knowledge Base approval without its schema returned 503 for KB and its download route. The role dashboard remained available. | Pass |
| MYSQL-07 | Authentication and private content on migrated schema | OTP collector, expiry, resend, attempt exhaustion, throttling, temporary password replacement, staff and Admin actions, and attachment restrictions passed. | Pass |
| BROWSER-01 | Role-specific Knowledge Base DOM in Chrome | Staff saw the pending revision, Admin saw Approve and Publish, and Employee saw published content but no private revision body. Direct backend denial was tested separately. | Pass |
| APACHE-01 | Scoped Apache syntax and access | Config test passed. Sensitive URLs returned 403. New and old login pages returned 200 on the isolated listener. | Pass |
| APACHE-02 | Operational listener access | Live Apache returned 403 for repository, environment, configuration, SQL, backup, documentation and upload URLs. New and old login pages and new assets returned 200. | Pass |
| STATIC-02 | Final PHP syntax checks | All 66 PHP files passed. | Pass |
| MAIL-02 | Real provider and production backup and restore | Isolated tests used synthetic rows and a local mail collector. VM operational backup and real inbox delivery remain pending. | Blocked |


## Final regression and Git review

| ID | Test | Actual | Result |
| --- | --- | --- | --- |
| FINAL-01 | MySQL 8.0.42 authenticated regression | 26 migrated pages and 15 unmigrated pages responded successfully for synthetic role sessions. API, reports, routes and nullable legacy data passed. | Pass |
| FINAL-02 | Queue countdown and breach | MySQL returned active and overdue fixture values. Chrome showed the response countdown becoming overdue and reported no console errors. | Pass |
| FINAL-03 | Admin edit, role changes, and audit | Admin edited a fixture account, changed its role, toggled activation and saw recorded events. Employee access to the Admin route returned 403. | Pass |
| FINAL-04 | Attachment upload size | Upload of 5 MB plus one byte was rejected with a visible message. The ticket was preserved. | Pass |
| FINAL-05 | Git pre-commit rehearsal | Staged whitespace check passed in a disposable index with 67 files and all ten migrations. Common credential signatures and private paths were absent from the index scan. | Pass |
| FINAL-06 | Prepared operational backup | No operational dump was found in the accessible WSL and Windows locations. The exact VM verification and restore commands are in DEPLOYMENT.md. | Blocked |
| FINAL-07 | Live private storage and real SMTP | The private storage directory is still absent. Provider mail and live feature activation remain pending. | Blocked |
