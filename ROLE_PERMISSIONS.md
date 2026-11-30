# Role permissions

The database identifiers are `user` for Employee, `it_staff` for IT Staff and `admin` for Admin. The role gates run on the server. Session validation rechecks account activity, role, credential version, and expiration.

| Capability | Employee | IT Staff | Admin |
| --- | --- | --- | --- |
| Ticket creation | Submit as requester | Works in staff queue | Manage existing tickets |
| Ticket visibility | Own tickets | Own assignments and unassigned active queue | All tickets |
| Ticket replies and downloads | Own public conversation and ticket attachments | Scoped to the staff queue and assignment rules | All ticket conversations and attachments |
| Internal notes | No access | Read on visible tickets. Write only when assigned. | Read and write |
| Ticket assignment | View assigned staff on own tickets | Claim unassigned tickets. Transfer own active tickets to an active technician. | Assign or reassign eligible staff or admin accounts |
| Priority and status | Confirm resolution, close a resolved ticket, or reopen a resolved or closed ticket with a reason | Update an assigned active ticket within allowed transitions | Update all tickets within allowed transitions |
| Canned responses | No access | Create and manage own templates. Insert into public reply and edit before sending. | No staff template management route |
| Accounts and configuration | Own profile | Own profile | Manage users, roles, categories, SLA, global settings, analytics, and audit log view |
| Assets and maintenance | No access | Existing staff inventory and maintenance actions | Existing administrative inventory and maintenance actions |
| Notifications | Own records only | Own records only | Own records only |

## Knowledge Base with approval enabled

| Capability | Employee | IT Staff | Admin |
| --- | --- | --- | --- |
| Published articles and files | Read, search and filter | Read, search and filter | Review and manage |
| Draft and pending article access | No access | Own revisions | All revisions |
| Authoring and revision | No access | Create drafts, upload draft files, submit, and create new versions from reviewed or published work | Review submitted work |
| Private history and feedback | No access | Own revisions | All revisions |
| Approve, publish, reject or request changes | No access | No access | Allowed from the appropriate status |
| Unpublish, archive and category management | No access | No access | Allowed |

The author saves a Draft then submits it as Pending Approval. An Admin may request changes, reject, approve, or approve and publish. An Approved version may be published later. A new Draft from a rejected or returned version preserves the reviewed version and its feedback history. The published version remains visible during review of a replacement. Publishing the replacement archives the previously published version. An Admin can also unpublish or archive the current version directly. Downloads check publication state and reviewer or author access on each request.

With approval disabled, the application uses its legacy Knowledge Base routes. The strict approval workflow requires the migration and rollout flag.
