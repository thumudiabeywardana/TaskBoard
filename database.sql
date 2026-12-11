-- =====================================================================
-- TaskBoard: database schema
-- Import this file in phpMyAdmin (Import tab) or run it in the SQL tab.
--
-- It is safe to import more than once: it only creates the database and
-- tables if they do not already exist, so existing data is never deleted.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS taskboard_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE taskboard_db;

-- ---------------------------------------------------------------------
-- users: one row per registered account.
-- Every student can both post tasks and apply for other users' tasks.
-- An admin monitors the platform (see database/create_admin.php).
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id          INT          NOT NULL AUTO_INCREMENT,
    full_name   VARCHAR(150) NOT NULL,
    email       VARCHAR(150) NOT NULL,
    password    VARCHAR(255) NOT NULL,                 -- password_hash() output, never plain text
    role        ENUM('student', 'admin') NOT NULL DEFAULT 'student', -- registration always creates a student
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email),                 -- no two accounts with the same email
    KEY idx_users_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- tasks: small faculty-related tasks.
--   user_id          = the user who POSTED the task (the owner)
--   assigned_user_id = the applicant who was ACCEPTED (NULL while Open)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tasks (
    id               INT          NOT NULL AUTO_INCREMENT,
    user_id          INT          NOT NULL,
    title            VARCHAR(200) NOT NULL,
    description      TEXT         NOT NULL,
    category         VARCHAR(100) NOT NULL,
    event_name       VARCHAR(150) NULL,                -- optional: which event the task is for, e.g. 'AI Workshop'
    location        VARCHAR(150) NULL,                -- optional (shown in the Figma Task Details design)
    required_skills  VARCHAR(255) NULL,                -- optional (shown in the Figma Task Details design)
    deadline         DATE         NOT NULL,
    status           ENUM('Open', 'Assigned', 'Done') NOT NULL DEFAULT 'Open',
    assigned_user_id INT          NULL,
    completed_at     TIMESTAMP    NULL DEFAULT NULL,  -- when the owner marked it Done (used by the Completion report)
    -- Removal by an admin ("soft delete"): the row is kept, only marked as removed.
    is_deleted       TINYINT(1)   NOT NULL DEFAULT 0,
    deleted_at       TIMESTAMP    NULL DEFAULT NULL,
    deleted_by       INT          NULL,                -- the admin who removed it
    deletion_reason  VARCHAR(50)  NULL,                -- e.g. 'Spam', 'Duplicate task'
    deletion_note    VARCHAR(500) NULL,                -- the admin's optional explanation
    created_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    KEY idx_tasks_user_id          (user_id),
    KEY idx_tasks_assigned_user_id (assigned_user_id),
    KEY idx_tasks_status           (status),           -- speeds up "filter by status"
    KEY idx_tasks_category         (category),         -- speeds up "filter by category"
    KEY idx_tasks_event_name       (event_name),       -- speeds up "filter by event"
    KEY idx_tasks_deadline         (deadline),         -- speeds up "sort by deadline"
    KEY idx_tasks_is_deleted       (is_deleted),
    KEY idx_tasks_deleted_by       (deleted_by),
    KEY idx_tasks_completed_at     (completed_at),

    -- If a user were ever deleted, their tasks are deleted too.
    CONSTRAINT fk_tasks_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE,

    -- If the assigned user were ever deleted, the task keeps existing
    -- and simply has no assigned user.
    CONSTRAINT fk_tasks_assigned_user
        FOREIGN KEY (assigned_user_id) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE,

    CONSTRAINT fk_tasks_deleted_by
        FOREIGN KEY (deleted_by) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- applications: a user's request to do a task.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS applications (
    id                  INT       NOT NULL AUTO_INCREMENT,
    task_id             INT       NOT NULL,
    applicant_id        INT       NOT NULL,
    application_message TEXT      NOT NULL,
    status              ENUM('Pending', 'Accepted', 'Rejected') NOT NULL DEFAULT 'Pending',
    applied_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    -- One application per user per task: the database itself rejects duplicates.
    -- (This index also serves lookups by task_id.)
    UNIQUE KEY uq_applications_task_applicant (task_id, applicant_id),
    KEY idx_applications_applicant_id (applicant_id),
    KEY idx_applications_status       (status),

    -- Deleting a task automatically deletes its applications.
    CONSTRAINT fk_applications_task
        FOREIGN KEY (task_id) REFERENCES tasks (id)
        ON DELETE CASCADE ON UPDATE CASCADE,

    CONSTRAINT fk_applications_applicant
        FOREIGN KEY (applicant_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- notifications: in-app notifications for one user.
--   Deleting a user deletes their notifications. If a related task or
--   application is deleted, the reference becomes NULL but the
--   notification text is kept.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS notifications (
    id                     INT          NOT NULL AUTO_INCREMENT,
    user_id                INT          NOT NULL,      -- who receives it
    title                  VARCHAR(150) NOT NULL,
    message                TEXT         NOT NULL,
    type                   VARCHAR(50)  NOT NULL,      -- e.g. 'application_received'
    related_task_id        INT          NULL,
    related_application_id INT          NULL,
    link                   VARCHAR(255) NULL,          -- page to open when clicked
    is_read                TINYINT(1)   NOT NULL DEFAULT 0,
    created_at             TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    KEY idx_notifications_user_read    (user_id, is_read),
    KEY idx_notifications_user_created (user_id, created_at),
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
