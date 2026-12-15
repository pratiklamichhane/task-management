# Database

One MySQL 8+ / MariaDB database in production. SQLite locally and in PHPUnit (`:memory:`). The schema is the Laravel migrations in `database/migrations`.

## Numbering

`project_sequences` has one row per project: `project_id`, `next_number`.

Creating an issue locks that row (`lockForUpdate`) inside a transaction, reads `next_number`, then increments it. The number is stored on `issues.number` and in `issues.identifier` as `PREFIX-301`. The counter never moves backward. A soft-deleted issue keeps its number, and the unique key `(project_id, number)` still occupies it.

SQLite connections use `busy_timeout=5000` and `BEGIN IMMEDIATE`, so two processes block instead of both reading the same counter. MySQL gets the same row lock from `SELECT … FOR UPDATE`.

Moving an issue to another project inserts the old identifier into `issue_identifiers` and allocates a new number on the destination project. The issue URL resolves either the current identifier or a retired one.

## Tables

| Table | Holds |
| --- | --- |
| `users` | Name, email, username, nullable password, avatar path, Trello member id |
| `workspaces` | The workspace. The UI uses the first one |
| `workspace_members` | Role: `admin`, `manager`, `member` |
| `teams`, `team_user` | Groups of people. Not issue owners |
| `projects` | Name, unique prefix per workspace, lead, dates, Trello board id |
| `project_user` | Who can see a project. Administrators and managers see every project in the workspace |
| `project_sequences` | Next issue number |
| `issue_statuses` | Name, category (`backlog`, `unstarted`, `started`, `completed`, `cancelled`), position, optional Trello list id |
| `issue_categories` | Bug, Feature, Improvement, Task, Technical Debt, Documentation, Research, Support, plus any added later |
| `labels` | Name, color, optional Trello label id |
| `issues` | The issue. Soft deleted. Unique `identifier`, unique `(project_id, number)`, unique `trello_card_id` |
| `issue_identifiers` | Retired identifiers after a project move |
| `issue_label` | Labels on an issue |
| `comments` | Markdown body. Soft deleted. Optional `trello_action_id` |
| `attachments` | Private path, mime, size, download status (`stored`, `unavailable`, `failed`), source URL without query string |
| `activity_logs` | One sentence per change, plus optional `trello_action_id` |
| `issue_relations` | `related`, `blocking`, or `duplicate` |
| `checklists`, `checklist_items` | Checklists on an issue |
| `releases`, `release_issue` | A release belongs to one project. An issue is on at most one release |
| `notifications` | In-app only |
| `saved_views` | A user's filter snapshot, up to 20 |
| `invitations` | Invite token, role, expiry. No mail is sent |
| `import_records` | Idempotency key `(source, source_type, source_id)` for Trello |

Laravel's `sessions`, `cache`, `jobs`, and `password_reset_tokens` tables are unchanged.

## Status categories

`completed` is Done. `cancelled` is Cancelled. Publishing a release does not write `issues.status_id`. Release notes are generated from issues on that release whose status category is `completed`.
