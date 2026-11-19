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
-- Every user can both post tasks and apply for other users' tasks.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id          INT          NOT NULL AUTO_INCREMENT,
    full_name   VARCHAR(150) NOT NULL,
    email       VARCHAR(150) NOT NULL,
    password    VARCHAR(255) NOT NULL,                 -- password_hash() output, never plain text
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)                  -- no two accounts with the same email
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
    created_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    KEY idx_tasks_user_id          (user_id),
    KEY idx_tasks_assigned_user_id (assigned_user_id),
    KEY idx_tasks_status           (status),           -- speeds up "filter by status"
    KEY idx_tasks_category         (category),         -- speeds up "filter by category"
    KEY idx_tasks_event_name       (event_name),       -- speeds up "filter by event"
    KEY idx_tasks_deadline         (deadline),         -- speeds up "sort by deadline"

    -- If a user were ever deleted, their tasks are deleted too.
    CONSTRAINT fk_tasks_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE,

    -- If the assigned user were ever deleted, the task keeps existing
    -- and simply has no assigned user.
    CONSTRAINT fk_tasks_assigned_user
        FOREIGN KEY (assigned_user_id) REFERENCES users (id)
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
