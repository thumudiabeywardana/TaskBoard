-- =====================================================================
-- TaskBoard migration 002: record WHEN a task was completed.
--
-- WHY
--   The admin Completion report lists the tasks completed in a chosen
--   period. Until now the database only stored THAT a task is Done, not
--   when it became Done.
--
-- WHAT IT CHANGES
--   tasks + completed_at (set by tasks/update_status.php when the owner
--                         marks an Assigned task as Done)
--   Tasks that are ALREADY Done get a best estimate: the time of their
--   "Task marked as completed" notification, or else their updated_at.
--
-- SAFE TO RUN MORE THAN ONCE
--   IF NOT EXISTS on the column and index, and the UPDATE only fills rows
--   where completed_at is still empty. No row is deleted.
--
-- HOW TO RUN IT IN phpMyAdmin
--   taskboard_db -> "Import" tab -> choose this file -> "Import".
--   (Run 001_admin_notifications.sql first if you have not already.)
-- =====================================================================

USE taskboard_db;

ALTER TABLE tasks
    ADD COLUMN IF NOT EXISTS completed_at TIMESTAMP NULL DEFAULT NULL AFTER assigned_user_id,
    ADD INDEX  IF NOT EXISTS idx_tasks_completed_at (completed_at);

-- Fill in a completion date for tasks that were completed before this migration.
UPDATE tasks t
   SET t.completed_at = COALESCE(
           (SELECT MIN(n.created_at) FROM notifications n
             WHERE n.related_task_id = t.id AND n.type = 'task_completed'),
           t.updated_at),
       t.updated_at = t.updated_at          -- keep the old "last updated" time unchanged
 WHERE t.status = 'Done' AND t.completed_at IS NULL;
