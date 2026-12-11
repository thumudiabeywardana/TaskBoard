# TaskBoard

**A Web-Based Task Coordination System for the Faculty of Computing.**

Students post small tasks for faculty activities (posters, slides, event support, technical setup).
Other students apply, the poster picks one applicant, and the task moves from **Open → Assigned → Done**.
Admins monitor the platform, remove postings that do not belong on it, and generate activity reports.

Built with native **PHP 8**, **MySQL/MariaDB (PDO)**, **HTML**, **CSS** and **vanilla JavaScript**. No frameworks.

---

## 1. Local setup (XAMPP)

1. Copy the `taskboard` folder into `htdocs` (macOS: `/Applications/XAMPP/xamppfiles/htdocs/`, Windows: `C:\xampp\htdocs\`).
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Create the database:
   - **New installation:** open phpMyAdmin → **Import** → choose `database.sql` → **Import**.
     This creates `taskboard_db` with all four tables.
   - **Existing installation (created before the admin/notification update):** run the migrations in section 2.
4. Open <http://localhost/taskboard>.
5. Create the first admin (section 3).

Database settings are in `config/database.php` (XAMPP default: user `root`, empty password).

## 2. Database migrations (existing databases)

Run these **in order** on an existing `taskboard_db`. They update it **without deleting any data**:

| Migration | Change | Details |
|---|---|---|
| `001_admin_notifications.sql` | `users.role` | `ENUM('student','admin')`, default `student`. Every existing account becomes a student. |
| | `tasks.is_deleted`, `deleted_at`, `deleted_by`, `deletion_reason`, `deletion_note` | Removal by an admin (soft delete). |
| | `notifications` table | In-app notifications (section 6). |
| `002_task_completed_at.sql` | `tasks.completed_at` | When the owner marked the task as Done (used by the Completion report). Tasks that are already Done get an estimated date. |

Both files are in `database/migrations/`.

**How to run one in phpMyAdmin:** select `taskboard_db` in the left sidebar → **Import** tab → choose the file → **Import**.
(Or open the **SQL** tab, paste the file's contents, and click **Go**.)

It is **safe to run more than once**: every statement uses `IF NOT EXISTS`, so a second run changes nothing.
This syntax is supported by MariaDB, which is what XAMPP uses.

> Before running any migration, export a backup: phpMyAdmin → `taskboard_db` → **Export** → **Go**.

## 3. Creating an admin account

There is **no public admin registration**, and no admin password is stored in the code.
An admin is created from the command line on the computer that runs XAMPP:

```bash
# macOS (run inside the taskboard folder)
/Applications/XAMPP/xamppfiles/bin/php database/create_admin.php admin@example.com "Admin Name"

# Windows
C:\xampp\php\php.exe database\create_admin.php admin@example.com "Admin Name"
```

- If the email **already has an account**, that account is promoted to admin and keeps its password.
- Otherwise a **new admin** account is created. The script asks for the password without showing it,
  checks it with the same rules as registration, and stores only a bcrypt hash.
- The script refuses to run in a browser, and `database/.htaccess` blocks web access to the folder.

**Alternative (phpMyAdmin):** register a normal account first, then run this in the **SQL** tab:

```sql
UPDATE users SET role = 'admin' WHERE email = 'admin@example.com';
```

Admins log in on the **same login page** as students and are taken to the **Admin Dashboard**.

## 4. Roles

| | Student | Admin |
|---|---|---|
| Register / log in | ✔ (registration always creates a student) | Same login page; created as in section 3 |
| Browse, post, edit and delete own Open tasks | ✔ | — |
| Apply, withdraw a pending application | ✔ | — |
| Review applications, accept or reject, mark Done | ✔ (own tasks) | — (can see applications, but not decide) |
| Admin Dashboard, Manage Tasks, Manage Users, Reports | — | ✔ |
| Remove any student's task (with a reason) | — | ✔ |
| Notifications, Profile | ✔ | ✔ |

### How role-based access control works

Every page starts by including one check file:

| File | Allows | Used by |
|---|---|---|
| `includes/login_check.php` | Any logged-in user | Profile, Notifications |
| `includes/auth_check.php` | Students only (admins are redirected to the Admin Dashboard) | All student pages and actions |
| `includes/admin_check.php` | Admins only (students get **403 Access denied**) | Everything in `admin/` |

`login_check.php` reloads the user **from the database on every request**, so the role always comes from MySQL.
It never comes from the session alone, a form, the URL or JavaScript.
Hiding the admin menu is only for convenience; the server check is what protects the pages.

## 5. Admin features

- **Admin Dashboard** (`admin/dashboard.php`) shows live counts of students, tasks, Open/Assigned/Done tasks and removed tasks.
  It also lists recently created tasks, new students and recently removed tasks, with quick links.
- **Manage Tasks** (`admin/manage_tasks.php`) lists every student's tasks. You can search title, description, event or owner name,
  filter by category, use status tabs (All, Open, Assigned, Done, Removed) and sort the list. Each task has **View** and **Remove** buttons.
- **View task** (`admin/view_task.php`) shows the full task (including removed ones) and its applications, read-only.
- **Manage Users** (`admin/manage_users.php`) is a read-only list of accounts with role, registration date and activity counts,
  plus search and a role filter. Roles are not changed here, so an admin cannot accidentally remove their own access.
- **Reports** (`admin/reports.php`) generates activity reports for a chosen period (section 5.1).

### 5.1 Reports

The admin picks a **report type** and a **date range** (From / To, or a quick range: Last 7 days, Last 30 days,
This month, This year, All time). The default is the last 30 days.

| Report | What it shows |
|---|---|
| Task summary | Tasks posted in the period, their status today (Open/Assigned/Done/Removed), by category and by event |
| Application summary | Applications made, Pending/Accepted/Rejected, acceptance rate, by category, full list |
| Student activity | Per student: tasks posted, applications made and accepted, tasks completed; active vs inactive students |
| Moderation report | Tasks removed by admins, by reason and by admin, with the admin's note |
| Completion report | Tasks marked as Done, who completed them, days taken and whether they were finished on time |

Each report shows the period, the admin who generated it and the time, followed by the summary numbers and tables.

**How it works:** every report is built in `includes/reports.php` as one PHP array (summary numbers, tables, notes).
`admin/reports.php` shows any report from that array, so all five reports use the same layout code.

**Validation and security:**
- Admins only (`admin_check.php`). Students get 403.
- Both dates must be real dates (`2026-02-31` is rejected) and From must be on or before To.
  Invalid input shows an error and falls back to the last 30 days. The report type must be one of the five names.
- Reports only read data, so they use GET. The dates are passed to MySQL as prepared-statement parameters.
- Every value is escaped with `e()` before it is shown.

### Task moderation (soft delete)

1. The admin clicks **Remove**. A confirmation dialog asks for an optional **reason**
   (Irrelevant content, Inappropriate content, Duplicate task, Spam, Other) and an optional short explanation.
2. `admin/remove_task.php` runs inside **one transaction**:
   - it locks the task row (`SELECT ... FOR UPDATE`),
   - sets `is_deleted = 1`, `deleted_at`, `deleted_by` (the admin), `deletion_reason` and `deletion_note`,
   - notifies the owner with the reason.
3. The task row is **not deleted**, so its applications and assignment history stay in the database for audit.
   Its business status (Open/Assigned/Done) is not changed.
4. Every student query only loads tasks `WHERE is_deleted = 0`. A removed task disappears from Browse, the dashboards and My Tasks.
   It also cannot be opened, edited, applied for, assigned or completed. The update/delete statements also contain `is_deleted = 0`.
5. The owner's notification opens `tasks/removed.php`, which explains the removal. Only the owner can open it.
   Applicants still see their application in **My Applications**, marked "Task removed by an administrator".

## 6. Notifications

All notifications are rows in the `notifications` table. They are created by `create_notification()` in `includes/notifications.php`,
which is called from the existing business code **inside the same transaction** as the action that caused it.

| Event | Who is notified | Opens |
|---|---|---|
| A student applies | Task owner: "New application received" | Review Applications for that task |
| Owner accepts an application | Applicant: "Your application has been accepted" (also says they are assigned) | Task details |
| Owner rejects an application, or it is rejected automatically because someone else was accepted | Applicant: "Your application has been rejected" | My Applications |
| Owner marks an Assigned task as Done | Assigned student: "Task marked as completed" | Task details |
| Admin removes a task | Task owner: "Your task has been removed", with the reason | Removal explanation page |
| A student posts a task | Every admin: "New task posted" (for monitoring) | Admin task view |

Accepting an application and assigning the task happen in **one** transaction, so the applicant gets **one** notification, not two.

**Where they appear:**
- The **bell** in the top bar shows the unread count and the 6 newest notifications.
- The sidebar shows an unread count.
- The **Notifications** page (`notifications/index.php`) has All/Unread/Read tabs, **View**, **Mark as read** and **Mark all as read**.

**Security:**
- Every query includes `WHERE user_id = <logged-in user>`, so users can only see or change their own notifications.
- Changing a notification (open, mark read, mark all read) needs a **POST with a CSRF token**.
- Notification IDs are validated as positive integers.
- Links are checked to be TaskBoard pages (`is_safe_internal_link()`), so a link can never send users to another site.
- `create_notification()` only inserts a row if the recipient account exists.

## 7. Database tables

| Table | Purpose | Key relationships |
|---|---|---|
| `users` | Accounts, with `role` | — |
| `tasks` | Posted tasks, with status and soft-delete columns | `user_id` → users (owner, CASCADE); `assigned_user_id` → users (SET NULL); `deleted_by` → users (SET NULL) |
| `applications` | A student's application for a task | `task_id` → tasks (CASCADE); `applicant_id` → users (CASCADE); UNIQUE (`task_id`, `applicant_id`) |
| `notifications` | In-app notifications | `user_id` → users (CASCADE); `related_task_id` → tasks (SET NULL); `related_application_id` → applications (SET NULL) |

If an owner deletes their own Open task, its applications are deleted by the foreign key.
Notifications about it keep their text, and `related_task_id` becomes `NULL`, so the **View** link is hidden instead of leading to a missing page.

## 8. Project structure

```
taskboard/
├── admin/            Admin Dashboard, Manage Tasks, View Task, Manage Users, Reports, remove_task.php
├── applications/     apply, cancel (withdraw), review, update_status (accept/reject), my_applications
├── assets/           css/style.css, css/auth.css, js/script.js, images/
├── auth/             login, register, logout
├── config/           app.php (settings, categories, removal reasons), database.php (PDO)
├── database/         migrations/001_admin_notifications.sql, 002_task_completed_at.sql, create_admin.php
├── includes/         login_check / auth_check / admin_check, header, sidebar, footer,
│                     functions, csrf, notifications, reports, task_helpers, task_card, remove_task_dialog
├── notifications/    index (list), open, mark_read, mark_all_read
├── profile/          profile page (students and admins)
├── tasks/            browse, create, details, edit, delete, my_tasks, update_status (Done), removed
├── database.sql      full schema for a new installation
├── dashboard.php     student dashboard
└── index.php         sends users to the right dashboard or the login page
```

## 9. Security summary

- PHP sessions with strict mode, HttpOnly + SameSite cookies, a new session ID after login, and full session destruction on logout.
- Role-based access control on the server (section 4).
- PDO prepared statements for every query. `ORDER BY` values come from fixed lists in the code.
- `password_hash()` / `password_verify()`.
- A CSRF token on every form that changes data. Destructive actions only accept POST.
- `htmlspecialchars()` (through `e()`) on all output.
- Server-side validation and ownership checks on every action.

## 10. Testing scenarios

Use three student accounts (A, B, C) and one admin.

1. **Access control:** as a student, open `/taskboard/admin/dashboard.php` → *Access denied* (403).
   As the admin, open `/taskboard/dashboard.php` → redirected to the Admin Dashboard.
2. **New application:** A posts a task; B applies → A's bell shows **1**. Clicking the notification marks it read and opens Review Applications.
3. **Accept/reject:** C also applies. A accepts B → the task becomes **Assigned**, B gets "accepted", and C gets "rejected" automatically.
4. **Done:** A clicks **Mark as Done** → B gets "Task marked as completed". The notification is still there after logging out and back in.
5. **Moderation:** the admin opens Manage Tasks → **Remove** → chooses a reason → confirms. The task disappears from Browse and from A's My Tasks.
   A gets a notification whose **View** button explains the removal. The applications are still in the database
   (`SELECT * FROM applications WHERE task_id = ...`), and the task appears under the **Removed** tab for the admin.
6. **Notification ownership:** B cannot open or mark A's notifications. Requests with another user's notification id change nothing.
7. **Reports:** as the admin open **Reports**, choose *All time*, and check each of the five tabs.
   Try `from=2026-02-31` in the URL → an error message and the last 30 days are shown. As a student, open
   `/taskboard/admin/reports.php` → *Access denied* (403).
8. **Regression:** register, log in/out, create/edit/delete a task, search and filter Browse, withdraw a pending application,
   reject an application, and update the profile name.
