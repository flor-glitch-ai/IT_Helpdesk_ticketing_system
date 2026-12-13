# Role permissions

The database identifiers are `user` for Employee, `it_staff` for IT Staff and `admin` for Admin. The role gates run on the server. Session validation rechecks account activity, role, credential version, and expiration.

| Capability | Employee | IT Staff | Admin |
| --- | --- | --- | --- |
| Ticket creation | Submit as requester | Works in staff queue | Manage existing tickets |
| Ticket visibility | Own tickets | Own assignments and unassigned active queue | All tickets |
| Ticket replies | Own public conversation | Scoped to the staff queue and assignment rules | All ticket conversations |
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
| Published articles | Read, search and filter | Read, search and filter | Review and manage |
| Draft and pending article access | No access | Own revisions | All revisions |
| Authoring and revision | No access | Create drafts, submit, and create new versions of own work | Create, edit, save drafts, publish directly and review submissions |
| Private history and feedback | No access | Own revisions | All revisions |
| Approve, publish, reject or request changes | No access | No access | Allowed from the appropriate status |
| Unpublish, archive and category management | No access | No access | Allowed |

IT Staff can save a draft or select **Submit for Approval** directly. The revision becomes Pending Approval and is locked for review. Admins open **Pending Approval** and choose **Approve & Publish**, **Reject** or **Request Changes**. Approval publishes immediately. Rejection and change requests require feedback. Authors can revise and resubmit without losing the reviewed version or its history.

Only Published revisions appear in Employee search, listings and direct article views. A published version stays visible while its replacement is under review. Publishing the replacement archives the previous version. Unpublishing returns a revision to Approved, which is hidden until republished. Archived revisions remain in history. The article library is text only.

The Knowledge Base requires migrations 003 and 008 and `HELPDESK_KB_APPROVAL=1`. When disabled, the role pages return 503 to prevent access through the unreviewed legacy table.
