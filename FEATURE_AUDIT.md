# Feature audit

Historical findings follow. See [final verification](TEST_REPORT.md) for the deployed workflow and retirement of ticket and article files.

Initial review of branch `rai` at `f61a145`. Live MySQL metadata was queried read-only. Source inspection does not establish end-to-end correctness.

| Feature | Initial status | Initial finding |
| --- | --- | --- |
| Login, logout, role routing | PARTIAL | Password hashes and role redirects exist. Existing sessions retain cached privileges and have no application expiry. |
| OTP, temporary credentials, forced password change | MISSING | Login promoted password-only sessions. User management accepted administrator-entered passwords. |
| Attachments | SECURITY ISSUE | Uploads used extension-only validation and public storage. Download used a string prefix containment check. |
| Employee tickets | PARTIAL | Submission, scoped listing, replies, rating and reopening code exist. Rich-text editing, upload interaction and full lifecycle verification remain. |
| Staff ticket queue and assignment | PARTIAL | Queue and ticket operations exist. Workflow, concurrency, SLA and permissions require further checks. |
| Internal notes and canned replies | MISSING | Ticket comment schema has no private channel. |
| Admin user management | PARTIAL | User CRUD and active-admin checks exist. Concurrent privilege changes and temporary passwords require work. |
| Ticket categories and SLA | PARTIAL | Ticket categories are hardcoded text. Existing SLA is a single default deadline. |
| Knowledge Base | SECURITY ISSUE | Employee queries read the legacy articles table without publication state. Admin CRUD edits articles in place. Staff authoring and approval history are absent. |
| Analytics, notifications and asset management | PARTIAL | Database-backed pages exist. Requested metrics and lifecycle coverage are incomplete. |
| Modal and responsive behavior | NOT VERIFIED | Existing actions primarily use inline forms and native confirmations. No shared modal implementation was found. |
| Email, cloud and role-based integration testing | BLOCKED | No verified delivery provider, cloud credentials, or isolated writable test database established. Live records are excluded from write tests. |
| Post-MVP integrations | NOT VERIFIED | Assets and audit log writes are implemented in part. Remaining integrations require individual implementation and verification. |

## Final status

Status below describes the scope tested in the isolated environment. Deployment to the current MySQL instance remains pending.

| Feature | Initial | Work performed | Final | Evidence and remaining work |
| --- | --- | --- | --- | --- |
| Three-role sign-in and sessions | PARTIAL | Added live account and role validation, password-version checks, expiry, cookie protections and POST sign-out. | COMPLETE | Synthetic roles signed in and reached their dashboards. Active sessions lost access after account deactivation and idle expiry. |
| OTP and login attempt limits | MISSING | Added expiring single-use challenges, resend window, attempt limits and configurable email transport. | PARTIAL | Capture transport and negative cases passed. Live delivery and rollout are BLOCKED. |
| Temporary credentials | MISSING | Added audited generation/reset, one-time display, expiry and mandatory replacement. | PARTIAL | Creation through full login and session revocation after reset were exercised. Live secure delivery is a deployment task. |
| Ticket uploads and download authorization | SECURITY ISSUE | Enforced Fileinfo MIME/extension pairs, private storage, safe paths and download ownership. | PARTIAL | Synthetic file upload and cross-user access were verified. Live directory and protection for old public paths are pending. |
| Employee ticket submission and listing | PARTIAL | Added escaped formatting, client file controls, bounded input, filtered pagination and status mapping. | PARTIAL | Ticket creation, query routes and private download passed. Chrome verified drag-and-drop, image preview and removal. WYSIWYG editing and rich paste remain open. |
| Staff queue, replies and lifecycle | PARTIAL | Added filter/sort/paging, status validation, conditional updates, priority and transfer controls, resolution notes and employee reopening. | PARTIAL | Claim, reply, resolution, closure and reopening passed. Concurrent claim and transfer passed. Broader ticket regression remains. |
| Private staff notes | MISSING | Added a private table, authored notes, scoped reads/writes and separate UI. | COMPLETE | Admin/staff visibility and employee exclusion in page and notification API tested. Notes do not use the public comment table. |
| Staff canned responses | MISSING | Added scoped templates, editing/deactivation and reply-editor insertion. | PARTIAL | Template save and editor option rendering verified. Full template CRUD browser regression remains. |
| Admin account management | PARTIAL | Added filters/pager, protected last-admin checks and generated reset flow. | PARTIAL | Directory, creation, reset, session deactivation and concurrent admin lockout protection passed. |
| Ticket categories and SLA | PARTIAL | Added managed categories, immutable deadlines, response/resolution reporting and deduplicated CLI alerts. | PARTIAL | Synthetic category changes, snapshots, metrics and deduplication verified. Chrome verified the countdown. The operational scheduler remains pending. |
| Knowledge Base | SECURITY ISSUE | Added staff-authored revisions, review transitions, private feedback/history, publication and protected files. | PARTIAL | Submission, feedback, rejection, resubmission, approval, publication, archival, category rename, private files and legacy import passed. MySQL 8 rollout remains pending. |
| Notification center | PARTIAL | Added Knowledge Base and SLA events, role filters, ticket lifecycle notifications and a configurable email job. | PARTIAL | API authorization and local email transport passed. Live email delivery is BLOCKED. |
| Reports and existing operational modules | PARTIAL | Replaced last-edit resolution proxy, added event-based timing/SLA, and sanitized CSV cells. | PARTIAL | Reports loaded against fixture data. Full service approvals, inventory/CMDB and analytics regression remain. |
| Dialog behavior | NOT VERIFIED | Added a shared native confirmation dialog and viewport-relative styles while retaining inline editors. | PARTIAL | Headless Chrome fixture covers cancel, confirmation, focus, centering, scrolling and responsive widths. |
| HTTP access to deployment metadata | SECURITY ISSUE | Added scoped Apache access restrictions. | COMPLETE | The live Apache listener returned 403 for all tested sensitive resources. Both application login pages remain accessible. |
| Post-MVP integrations | NOT VERIFIED | Kept existing asset/maintenance and audit-log modules. | PARTIAL | External providers and the remaining post-MVP features are listed in the implementation report. |


## VirtualBox deployment follow-up

| Feature | Status | Evidence and rollout dependency |
| --- | --- | --- |
| MySQL compatibility | COMPLETE | All ten migrations passed isolated MySQL 8.0.42 using the exact live baseline definitions and synthetic records. |
| Operational backup and migration | BLOCKED | Synthetic backup and recovery were verified. A fresh operational VM backup and explicit migration approval are pending. |
| Pre-migration web compatibility | COMPLETE | Three roles signed in and opened 15 pages on an isolated copy of the live schema without migration tables. A feature enabled prematurely produced a route-scoped 503. |
| Apache access rules | COMPLETE | The fragment is active on the live listener. Sensitive URLs returned 403 and both login pages returned 200. |
| OTP and temporary credentials | PARTIAL | MySQL 8.0.42 QA repeated verification and first-login replacement. A real SMTP relay and an approved test mailbox remain pending. |
| Private files and Knowledge Base | PARTIAL | MySQL QA exercised legacy download, unpublished file denial, staff authoring, admin review and retention of the published version. Operational storage and approval flags are pending. |


## Post-MVP status at final review

| Capability | Status | Evidence or dependency |
| --- | --- | --- |
| Inbound email-to-ticket | MISSING | Requires an approved inbound provider, sender verification, and a parser with deduplication. |
| Slack and Teams | BLOCKED | Requires administrator-provisioned apps, signed webhook configuration, and test workspaces. |
| Smart routing and round-robin | MISSING | Manual claim and reassignment are verified. Routing policy and agent availability need a separate design. |
| Agent collision detection | PARTIAL | Concurrent ticket claim is protected. Live presence and draft collision indicators are absent. |
| SLA countdown and warnings | PARTIAL | Queue countdown uses database-relative deadlines. The warning and breach job is implemented. The live scheduler is pending. |
| Parent-child ticket linking | MISSING | Requires a relationship model, access rules, and a separate migration. |
| Service catalog and approvals | PARTIAL | Existing approval and maintenance pages render. A service catalog and complete approval lifecycle regression remain open. |
| SSO and directory integration | BLOCKED | Requires an approved identity provider, tenant details, credentials, and an identity-mapping policy. |
| Assets | PARTIAL | Existing pages render for authorized roles. Full inventory mutation and CMDB integration remain unverified. |
| Audit logs | PARTIAL | Key workflows write records and Admin has a reader. Full event coverage and external retention remain unverified. |
