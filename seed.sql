-- =====================================================================
-- TaskBoard: OPTIONAL demo data for presentations and testing.
-- Import AFTER database.sql. The application does not depend on this file.
--
-- Demo accounts (password for all three: Demo@1234)
--   ruwan@taskboard.test   Ruwan Kumara
--   nimali@taskboard.test  Nimali Perera
--   kasun@taskboard.test   Kasun Silva
--
-- The demo tasks belong to four events, e.g. the AI Workshop and the
-- Cybersecurity Workshop each have their own separate tasks.
--
-- Re-importing is safe: it first removes the three demo users, which
-- (through ON DELETE CASCADE) also removes their tasks and applications.
-- Accounts you registered yourself are not touched.
-- Deadlines are calculated from today's date so they never start in the past.
-- =====================================================================

USE taskboard_db;

DELETE FROM users
WHERE email IN ('ruwan@taskboard.test', 'nimali@taskboard.test', 'kasun@taskboard.test');

-- ---- Users --------------------------------------------------------------
-- The password column holds a password_hash() of 'Demo@1234'.
INSERT INTO users (full_name, email, password) VALUES
    ('Ruwan Kumara',  'ruwan@taskboard.test',  '$2y$10$GUXUFHiS8P0EuUOGj3dzJO2vG5FvZ1zaa7iG7u4GkEkP1Pnkaa4GK'),
    ('Nimali Perera', 'nimali@taskboard.test', '$2y$10$GUXUFHiS8P0EuUOGj3dzJO2vG5FvZ1zaa7iG7u4GkEkP1Pnkaa4GK'),
    ('Kasun Silva',   'kasun@taskboard.test',  '$2y$10$GUXUFHiS8P0EuUOGj3dzJO2vG5FvZ1zaa7iG7u4GkEkP1Pnkaa4GK');

SET @ruwan  = (SELECT id FROM users WHERE email = 'ruwan@taskboard.test');
SET @nimali = (SELECT id FROM users WHERE email = 'nimali@taskboard.test');
SET @kasun  = (SELECT id FROM users WHERE email = 'kasun@taskboard.test');

-- ---- Tasks (LAST_INSERT_ID() gives the id of the row just inserted) -----

-- Event: Cybersecurity Workshop ------------------------------------------

-- 1. Open task by Ruwan with two pending applications
INSERT INTO tasks (user_id, title, description, category, event_name, location, required_skills, deadline) VALUES
(@ruwan, 'Prepare presentation materials',
 'Prepare presentation slides and supporting materials for the upcoming Cybersecurity workshop organized by the Faculty of Computing. The materials should introduce the key concepts and practical tips for staying safe online, and be engaging and easy to understand.',
 'Documentation', 'Cybersecurity Workshop', 'Faculty of Computing (On-campus)', 'PowerPoint / Google Slides, basic design skills',
 DATE_ADD(CURDATE(), INTERVAL 14 DAY));
SET @task_cyber = LAST_INSERT_ID();

-- 2. Assigned task by Nimali: Kasun was accepted, Ruwan was rejected
INSERT INTO tasks (user_id, title, description, category, event_name, location, required_skills, deadline, status, assigned_user_id) VALUES
(@nimali, 'Set up technical equipment',
 'Set up laptops, projectors and audio equipment before the Cybersecurity workshop starts. Basic technical knowledge is required.',
 'Technical Support', 'Cybersecurity Workshop', 'Lecture Hall 2', 'Basic hardware and AV setup',
 DATE_ADD(CURDATE(), INTERVAL 5 DAY), 'Assigned', @kasun);
SET @task_equipment = LAST_INSERT_ID();

-- Event: AI Workshop -----------------------------------------------------

-- 3. Open task by Ruwan with one pending application
INSERT INTO tasks (user_id, title, description, category, event_name, location, required_skills, deadline) VALUES
(@ruwan, 'Design the workshop poster',
 'Design a professional poster for the upcoming AI and Machine Learning workshop organized by the Faculty of Computing.',
 'Design', 'AI Workshop', 'Online / any location', 'Canva or Figma, basic graphic design',
 DATE_ADD(CURDATE(), INTERVAL 10 DAY));
SET @task_poster = LAST_INSERT_ID();

-- 4. Open task by Kasun with no applications yet
INSERT INTO tasks (user_id, title, description, category, event_name, location, required_skills, deadline) VALUES
(@kasun, 'Prepare presentation slides',
 'Prepare introductory slides and supporting materials for the AI workshop. Help us make the session engaging and informative.',
 'Documentation', 'AI Workshop', NULL, NULL,
 DATE_ADD(CURDATE(), INTERVAL 21 DAY));

-- 5. Open task by Nimali with no applications yet
INSERT INTO tasks (user_id, title, description, category, event_name, location, required_skills, deadline) VALUES
(@nimali, 'Run the live demo',
 'Run a short live demonstration of an image-recognition model during the AI workshop and answer questions from participants.',
 'Technical Support', 'AI Workshop', 'Main Auditorium', 'Python, basic machine learning',
 DATE_ADD(CURDATE(), INTERVAL 12 DAY));

-- Event: Data Science Workshop -------------------------------------------

-- 6. Open task by Nimali with one pending application
INSERT INTO tasks (user_id, title, description, category, event_name, location, required_skills, deadline) VALUES
(@nimali, 'Assist with event registration',
 'Help manage the registration desk and guide participants during the Data Science workshop.',
 'Event Support', 'Data Science Workshop', 'Main Auditorium', 'Good communication skills',
 DATE_ADD(CURDATE(), INTERVAL 7 DAY));
SET @task_registration = LAST_INSERT_ID();

-- Event: Python Coding Session -------------------------------------------

-- 7. Done task by Kasun: Nimali was accepted and finished it
INSERT INTO tasks (user_id, title, description, category, event_name, location, required_skills, deadline, status, assigned_user_id) VALUES
(@kasun, 'Prepare coding exercises',
 'Prepare five beginner-friendly Python exercises with sample solutions for the first-year coding session.',
 'Other', 'Python Coding Session', 'Computer Lab 1', 'Python basics',
 DATE_ADD(CURDATE(), INTERVAL 3 DAY), 'Done', @nimali);
SET @task_python = LAST_INSERT_ID();

-- ---- Applications -------------------------------------------------------
INSERT INTO applications (task_id, applicant_id, application_message, status) VALUES
(@task_cyber,        @nimali, 'I have prepared slides for two previous faculty workshops and would be happy to help.', 'Pending'),
(@task_cyber,        @kasun,  'I am interested in cybersecurity and can design clear, simple slides.',                 'Pending'),
(@task_poster,       @kasun,  'I use Figma regularly and can share samples of my poster designs.',                     'Pending'),
(@task_registration, @ruwan,  'I am free on the workshop day and have helped at the registration desk before.',        'Pending'),
(@task_equipment,    @kasun,  'I have set up projectors and audio for society events many times.',                     'Accepted'),
(@task_equipment,    @ruwan,  'I can help with the laptop setup.',                                                     'Rejected'),
(@task_python,       @nimali, 'I tutor first-year students in Python and can prepare these exercises.',               'Accepted');
