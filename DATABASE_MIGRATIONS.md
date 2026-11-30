# Database migrations

## Baseline and status

The operational VM schema is `it_helpdesk` on MySQL `8.0.42-0ubuntu0.20.04.1`. Read-only metadata inspection found 15 InnoDB tables using `utf8mb4_0900_ai_ci` and no existing migration-target names. The operational schema and rows were left unchanged.

All ten migrations ran successfully on a separate socket-only MySQL Community Server 8.0.42 instance loaded with exact live table definitions and synthetic data. There are 30 tables and 37 foreign keys after migration. The pre- and post-migration dumps of all original tables matched byte-for-byte. This follows the earlier MariaDB rehearsal. The operational dump and protected restore remain pending on the VM.

| Order | Migration | Change | QA / live |
| --- | --- | --- | --- |
| 001 | `001_private_ticket_notes.sql` | Dedicated staff-only note table. The legacy comment table stays public to authorized ticket participants. | Applied / pending |
| 002 | `002_login_verification.sql` | OTP challenge hashes, retry limits, issuance window and expiry. | Applied / pending |
| 003 | `003_knowledge_base_workflow.sql` | Articles, categories, revisions and review history. Legacy articles are copied as pending review. | Applied / pending |
| 004 | `004_temporary_passwords.sql` | Temporary credential hashes and expiry. | Applied / pending |
| 005 | `005_ticket_categories_and_sla.sql` | Managed categories and immutable per-ticket SLA deadline snapshots. | Applied / pending |
| 006 | `006_canned_responses.sql` | Per-author staff templates. | Applied / pending |
| 007 | `007_login_throttling.sql` | Fixed-window sign-in counters by IP and account plus IP. | Applied / pending |
| 008 | `008_knowledge_base_attachments.sql` | Revision-scoped attachment metadata. Requires 003. | Applied / pending |
| 009 | `009_sla_notifications.sql` | Once-per-ticket SLA warning and breach events. Requires 005. | Applied / pending |
| 010 | `010_notification_email_delivery.sql` | Email delivery states and initial notification ID. Existing notifications are outside the delivery window. | Applied / pending |

## Compatibility and ordering

The baseline uses signed `INT` primary keys, matching the new foreign-key columns. The migration order is 001 through 010. Migration 008 requires the Knowledge Base tables from 003. Migration 009 uses deadlines created by 005 and contains a foreign key to the existing tickets table. Migration 010 depends on the existing notification table. The remaining migrations reference existing users, tickets, or articles as described above.

No MariaDB-only syntax was needed. The category tables created by 003 and 005 now explicitly match the live MySQL category collation so category imports preserve its case and accent equivalence. Reviewed statements use common MySQL 8.0 InnoDB DDL, foreign keys, enum values, and insert-on-duplicate seeding. Use the live MySQL version for every rollout rehearsal. The older MariaDB results precede the collation hardening.

The additive migrations create 15 new tables. No migration drops, renames, or alters the original tables. The seed statements copy categories and legacy article revisions and establish an email baseline. An equal category under the live collation produces one category row. A legacy article with an empty body remains unpublished.

Running 008 before 003 failed with MySQL error 1824 in a disposable schema. Running the correct order afterward restored the rehearsal to 30 tables. Record each applied migration and stop at the first failure. MySQL DDL may commit independently of a later failed statement. If an expected new table already exists in the live schema when rollout begins, inspect its definition before proceeding. `CREATE TABLE IF NOT EXISTS` does not validate a table's columns or constraints.

## Backup and restore

Use the exact VM commands in [DEPLOYMENT.md](DEPLOYMENT.md). The backup, its checksum, the verified restore and the post-migration comparison belong outside the Apache web root. The isolated rehearsal restored a full synthetic `mysqldump` byte-for-byte. Verify a fresh backup of the operational schema separately before applying anything to it.

## Shared database compatibility

- Internal notes and article drafts use separate tables, so legacy routes querying `ticket_comments` and `knowledge_base` cannot return them. Legacy articles remain in the old application's own reader. In the new workflow, review and publish them explicitly.
- Ticket categories remain text on legacy ticket rows. Rename updates matching historical category labels in a transaction. Deactivation preserves labels and prevents new submissions from the new application. The old application may still submit a retired label.
- Temporary credential issuance replaces the ordinary hash with an inaccessible random hash until the first password change. During this period the old application cannot sign in as that user. OTP, rate limits and session revalidation apply to the new application only. If both applications share users, use a separate database or retire legacy sign-in before relying on OTP as a deployment-wide control.
- New private attachments use a `private/` storage reference understood by the new handler. The old application may list those records but cannot download them. Assess this impact before enabling shared writes. To migrate legacy files, coordinate both applications and their backup policy. Add an Apache URL denial for direct access to the new mount's `uploads` directory while preserving PHP access, and verify it before relying on legacy files.
- The SLA snapshot applies to newly created tickets with configured targets. No historical baseline or timing events are synthesized.

## Email job recovery

A transport rejection is retried up to three attempts with a ten-minute delay. A row left in `sending` after a process interruption requires an operator to verify transport logs before retrying. The application preserves the state to avoid sending a possible duplicate. A `delivered` row records local mail transport acceptance. Inbox delivery is verified separately.

## Rollback

1. Pause the SLA and email jobs. Disable rollout flags and restore the prior application deployment as appropriate.
2. Preserve the additive tables. Export new records and private files before any restoration. Credential resets and ticket-category label changes can affect existing data, so do not reverse them by merely toggling a flag.
3. If a database rollback is required, validate the pre-deployment dump in a separate database. Reconcile post-deployment writes with a database administrator before switching connections. Keep both the current and backup datasets available.
