-- =====================================================================
-- TaskBoard: database UPDATE - adds the optional "Event" field to tasks.
--
-- Only needed for a database created BEFORE the Event field was added.
-- (A new installation from database.sql already has this column.)
-- Run it ONCE in phpMyAdmin: select taskboard_db -> SQL tab -> paste -> Go.
-- =====================================================================

USE taskboard_db;

ALTER TABLE tasks
    ADD COLUMN event_name VARCHAR(150) NULL AFTER category,
    ADD KEY idx_tasks_event_name (event_name);
