-- =====================================================================
-- TaskBoard migration 001: Admin role, task removal (soft delete) and
-- in-app notifications.
--
-- WHAT IT CHANGES
--   1. users          + role            ('student' or 'admin')
--   2. tasks          + is_deleted, deleted_at, deleted_by,
--                       deletion_reason, deletion_note
--   3. notifications  new table
--
-- SAFE TO RUN MORE THAN ONCE
--   Every statement uses IF NOT EXISTS, so running it again does nothing
--   to columns/tables that are already there. No existing row is deleted.
--   (IF NOT EXISTS on columns, indexes and foreign keys is a MariaDB feature.
--    XAMPP uses MariaDB, so this works in XAMPP's phpMyAdmin.)
--
-- HOW TO RUN IT IN phpMyAdmin
--   1. Open http://localhost/phpmyadmin
--   2. Click "taskboard_db" in the left sidebar.
--   3. Open the "Import" tab, choose this file, click "Import" (or "Go").
--      (Or open the "SQL" tab, paste this whole file and click "Go".)
-- =====================================================================

USE taskboard_db;

-- ---------------------------------------------------------------------
-- 1. User roles
--    Every existing account gets the DEFAULT value 'student', so all
--    current users stay students. Registration never sets this column,
--    so new accounts are always students too.
-- ---------------------------------------------------------------------
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS role ENUM('student', 'admin') NOT NULL DEFAULT 'student' AFTER password,
    ADD INDEX IF NOT EXISTS idx_users_role (role);

-- ---------------------------------------------------------------------
-- 2. Task removal by an administrator ("soft delete")
--    The task row is NOT deleted. It is only marked as removed, so its
--    applications and history are kept for audit purposes.
--    This is separate from the business status (Open / Assigned / Done),
--    which is not changed.
--      is_deleted      0 = visible, 1 = removed by an admin
--      deleted_at      when it was removed
--      deleted_by      which admin removed it (users.id)
--      deletion_reason the reason chosen from the list (e.g. 'Spam')
--      deletion_note   the admin's optional short explanation
-- ---------------------------------------------------------------------
ALTER TABLE tasks
    ADD COLUMN IF NOT EXISTS is_deleted      TINYINT(1)   NOT NULL DEFAULT 0 AFTER assigned_user_id,
    ADD COLUMN IF NOT EXISTS deleted_at      TIMESTAMP    NULL DEFAULT NULL AFTER is_deleted,
    ADD COLUMN IF NOT EXISTS deleted_by      INT          NULL AFTER deleted_at,
    ADD COLUMN IF NOT EXISTS deletion_reason VARCHAR(50)  NULL AFTER deleted_by,
    ADD COLUMN IF NOT EXISTS deletion_note   VARCHAR(500) NULL AFTER deletion_reason,
    ADD INDEX IF NOT EXISTS idx_tasks_is_deleted (is_deleted),
    ADD INDEX IF NOT EXISTS idx_tasks_deleted_by (deleted_by);

-- If the admin account were ever deleted, the task stays removed and
-- simply no longer shows which admin removed it.
ALTER TABLE tasks
    ADD CONSTRAINT fk_tasks_deleted_by FOREIGN KEY IF NOT EXISTS (deleted_by)
        REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE;

-- ---------------------------------------------------------------------
-- 3. Notifications (in-app, stored in MySQL)
--    user_id                the person who RECEIVES the notification
--    type                   e.g. 'application_received' (see includes/notifications.php)
--    related_task_id        the task it is about (optional)
--    related_application_id the application it is about (optional)
--    link                   page to open when the notification is clicked
--    is_read                0 = unread, 1 = read
--
--    Foreign keys:
--      - user deleted        -> their notifications are deleted (CASCADE)
--      - task deleted        -> related_task_id becomes NULL (SET NULL),
--      - application deleted -> related_application_id becomes NULL,
--        so the notification text itself is never lost.
--      A task REMOVED by an admin is only soft-deleted, so its
--      notifications keep their task reference.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS notifications (
    id                     INT          NOT NULL AUTO_INCREMENT,
    user_id                INT          NOT NULL,
    title                  VARCHAR(150) NOT NULL,
    message                TEXT         NOT NULL,
    type                   VARCHAR(50)  NOT NULL,
    related_task_id        INT          NULL,
    related_application_id INT          NULL,
    link                   VARCHAR(255) NULL,
    is_read                TINYINT(1)   NOT NULL DEFAULT 0,
    created_at             TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    KEY idx_notifications_user_read    (user_id, is_read),      -- unread count for the bell
    KEY idx_notifications_user_created (user_id, created_at),   -- newest first
    KEY idx_notifications_task         (related_task_id),
    KEY idx_notifications_application  (related_application_id),

    CONSTRAINT fk_notifications_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_notifications_task
        FOREIGN KEY (related_task_id) REFERENCES tasks (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_notifications_application
        FOREIGN KEY (related_application_id) REFERENCES applications (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
