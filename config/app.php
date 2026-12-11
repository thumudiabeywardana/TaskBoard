<?php
/**
 * General application settings.
 *
 * Every page includes this file (through config/database.php),
 * so values defined here are available everywhere.
 */

// Name shown in page titles and the sidebar.
define('APP_NAME', 'TaskBoard');

// The URL path where the project is served by XAMPP.
// If you rename the folder in htdocs (e.g. htdocs/my-taskboard),
// change this to '/my-taskboard'. No trailing slash.
define('BASE_URL', '/taskboard');

// Timezone used for PHP dates (deadlines, "posted on" dates).
// XAMPP defaults to Europe/Berlin, so we set it explicitly.
date_default_timezone_set('Asia/Colombo');

// The only categories a task may have.
// Used to build the <select> menus AND to validate submitted forms on the server.
const TASK_CATEGORIES = [
    'Design',
    'Documentation',
    'Event Support',
    'Technical Support',
    'Other',
];

// The allowed values of the ENUM columns in the database.
const TASK_STATUSES        = ['Open', 'Assigned', 'Done'];
const APPLICATION_STATUSES = ['Pending', 'Accepted', 'Rejected'];

// Reasons an admin can choose when removing a task (Manage Tasks).
// Used to build the <select> AND to validate the submitted reason on the server.
const TASK_REMOVAL_REASONS = [
    'Irrelevant content',
    'Inappropriate content',
    'Duplicate task',
    'Spam',
    'Other',
];

// The task workflow: Open -> Assigned -> Done.
// Each status maps to the ONLY status it may change to next. Anything else
// (going backwards, skipping a step, changing a Done task) is refused.
//   Open -> Assigned : happens when the owner accepts an applicant
//                      (applications/update_status.php)
//   Assigned -> Done : the owner marks the work as complete
//                      (tasks/update_status.php)
const TASK_STATUS_FLOW = [
    'Open'     => 'Assigned',
    'Assigned' => 'Done',
    'Done'     => null,        // final status: no further changes
];
