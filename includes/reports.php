<?php
/**
 * Report generation for admins (used by admin/reports.php).
 *
 * Every report is built the same way, as one PHP array:
 *
 *   [
 *     'summary'  => [ ['Tasks posted', 12], ['Open', 4], ... ],     // the key numbers
 *     'sections' => [                                                // one table each
 *         ['title' => 'By category', 'columns' => [...], 'rows' => [[...], ...], 'empty' => '...'],
 *     ],
 *     'notes'    => [ 'How a number was calculated...' ],
 *   ]
 *
 * Because every report has this shape, ONE piece of code (admin/reports.php)
 * can show any of the reports on the page.
 *
 * All numbers are read live from MySQL with prepared statements.
 * $from and $to are 'Y-m-d H:i:s' strings: $from is the first second of the
 * start date, $to is midnight AFTER the end date (so the end date is included).
 */

// The available reports: key => [title, icon, short description]
const REPORT_TYPES = [
    'tasks'        => ['Task summary',        'briefcase', 'Tasks posted in the period, by status, category and event.'],
    'applications' => ['Application summary', 'clipboard', 'Applications made in the period and how many were accepted or rejected.'],
    'students'     => ['Student activity',    'users',     'What each student did in the period: tasks posted, applications made and tasks completed.'],
    'moderation'   => ['Moderation report',   'shield',    'Tasks removed by admins in the period, with the reason and the admin.'],
    'completion'   => ['Completion report',   'check',     'Tasks marked as Done in the period, who completed them and whether they finished on time.'],
];

/* ---------------------------------------------------------------------
 * Report period (the date range chosen by the admin)
 * ------------------------------------------------------------------- */

/**
 * A date from the URL, e.g. ?from=2026-12-01. Returns:
 *   - null if the value is missing or empty (the caller uses a default),
 *   - false if it is not a real date in the format YYYY-MM-DD,
 *   - otherwise a DateTime at midnight of that day.
 */
function report_date_from_query(string $key): DateTime|false|null
{
    $text = is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
    if ($text === '') {
        return null;
    }
    // Same check as the task deadline: parse it, then make sure PHP did not
    // "correct" an impossible date such as 2026-02-31 into another day.
    $date = DateTime::createFromFormat('!Y-m-d', $text);
    if ($date === false || $date->format('Y-m-d') !== $text || (int) $date->format('Y') < 2000) {
        return false;
    }
    return $date;
}

/**
 * Quick date ranges shown as buttons above the report: key => [label, start, end].
 */
function report_presets(PDO $pdo): array
{
    $today = new DateTime('today');

    // "All time" starts on the day the first account was created.
    $firstDay = $pdo->query('SELECT MIN(created_at) FROM users')->fetchColumn();
    $allTimeStart = $firstDay ? new DateTime(substr($firstDay, 0, 10)) : clone $today;

    return [
        'last_7'     => ['Last 7 days',  (clone $today)->modify('-6 days'),  $today],
        'last_30'    => ['Last 30 days', (clone $today)->modify('-29 days'), $today],
        'this_month' => ['This month',   new DateTime('first day of this month 00:00'), $today],
        'this_year'  => ['This year',    new DateTime(date('Y') . '-01-01'), $today],
        'all'        => ['All time',     $allTimeStart, $today],
    ];
}

/* ---------------------------------------------------------------------
 * The five reports
 * ------------------------------------------------------------------- */

/**
 * Run the report the admin asked for.
 */
function build_report(PDO $pdo, string $type, string $from, string $to): array
{
    return match ($type) {
        'applications' => report_applications($pdo, $from, $to),
        'students'     => report_students($pdo, $from, $to),
        'moderation'   => report_moderation($pdo, $from, $to),
        'completion'   => report_completion($pdo, $from, $to),
        default        => report_tasks($pdo, $from, $to),
    };
}

/**
 * 1. Task summary: tasks POSTED in the period (their status today).
 */
function report_tasks(PDO $pdo, string $from, string $to): array
{
    $stmt = $pdo->prepare(
        'SELECT t.id, t.title, t.category, t.event_name, t.status, t.is_deleted, t.deadline, t.created_at,
                owner.full_name AS owner_name,
                (SELECT COUNT(*) FROM applications a WHERE a.task_id = t.id) AS application_count
           FROM tasks t
           JOIN users owner ON owner.id = t.user_id
          WHERE t.created_at >= :from AND t.created_at < :to
          ORDER BY t.created_at DESC, t.id DESC'
    );
    $stmt->execute(['from' => $from, 'to' => $to]);
    $tasks = $stmt->fetchAll();

    // Count the tasks in PHP: by status, by category and by event.
    $statusCounts = ['Open' => 0, 'Assigned' => 0, 'Done' => 0, 'Removed' => 0];
    $byCategory   = [];
    foreach (TASK_CATEGORIES as $category) {
        $byCategory[$category] = ['Open' => 0, 'Assigned' => 0, 'Done' => 0, 'Removed' => 0];
    }
    $byEvent  = [];
    $taskRows = [];

    foreach ($tasks as $task) {
        $status = $task['is_deleted'] ? 'Removed' : $task['status'];
        $statusCounts[$status]++;
        if (isset($byCategory[$task['category']])) {
            $byCategory[$task['category']][$status]++;
        }

        $event = $task['event_name'] ?? 'No event';
        $byEvent[$event] ??= ['tasks' => 0, 'done' => 0, 'applications' => 0];
        $byEvent[$event]['tasks']++;
        $byEvent[$event]['applications'] += (int) $task['application_count'];
        if ($status === 'Done') {
            $byEvent[$event]['done']++;
        }

        $taskRows[] = [
            $task['title'], $task['owner_name'], $task['category'], $task['event_name'] ?? '—',
            format_date($task['created_at']), format_date($task['deadline']), $status, (int) $task['application_count'],
        ];
    }

    $categoryRows = [];
    foreach ($byCategory as $category => $counts) {
        $categoryRows[] = [$category, array_sum($counts), $counts['Open'], $counts['Assigned'], $counts['Done'], $counts['Removed']];
    }

    uasort($byEvent, fn ($a, $b) => $b['tasks'] <=> $a['tasks']);   // events with the most tasks first
    $eventRows = [];
    foreach ($byEvent as $event => $counts) {
        $eventRows[] = [$event, $counts['tasks'], $counts['done'], $counts['applications']];
    }

    return [
        'summary' => [
            ['Tasks posted', count($tasks)],
            ['Open',         $statusCounts['Open']],
            ['Assigned',     $statusCounts['Assigned']],
            ['Done',         $statusCounts['Done']],
            ['Removed',      $statusCounts['Removed']],
        ],
        'sections' => [
            [
                'title'   => 'Tasks by category',
                'columns' => ['Category', 'Posted', 'Open', 'Assigned', 'Done', 'Removed'],
                'rows'    => $categoryRows,
                'empty'   => '',
            ],
            [
                'title'   => 'Tasks by event',
                'columns' => ['Event', 'Tasks posted', 'Done', 'Applications'],
                'rows'    => $eventRows,
                'empty'   => 'No tasks were posted in this period.',
            ],
            [
                'title'   => 'Tasks posted in this period',
                'columns' => ['Task', 'Posted by', 'Category', 'Event', 'Posted on', 'Deadline', 'Status', 'Applications'],
                'rows'    => $taskRows,
                'empty'   => 'No tasks were posted in this period.',
            ],
        ],
        'notes' => ['The status shown is each task\'s status today. Removed tasks are counted, so the report matches what was actually posted.'],
    ];
}

/**
 * 2. Application summary: applications MADE in the period.
 */
function report_applications(PDO $pdo, string $from, string $to): array
{
    $stmt = $pdo->prepare(
        'SELECT a.status, a.applied_at, applicant.full_name AS applicant_name,
                t.id AS task_id, t.title AS task_title, t.category, t.is_deleted
           FROM applications a
           JOIN users applicant ON applicant.id = a.applicant_id
           JOIN tasks t         ON t.id = a.task_id
          WHERE a.applied_at >= :from AND a.applied_at < :to
          ORDER BY a.applied_at DESC, a.id DESC'
    );
    $stmt->execute(['from' => $from, 'to' => $to]);
    $applications = $stmt->fetchAll();

    $statusCounts = ['Pending' => 0, 'Accepted' => 0, 'Rejected' => 0];
    $byCategory   = [];
    foreach (TASK_CATEGORIES as $category) {
        $byCategory[$category] = ['Pending' => 0, 'Accepted' => 0, 'Rejected' => 0];
    }
    $taskIds = [];
    $rows    = [];

    foreach ($applications as $application) {
        $statusCounts[$application['status']]++;
        if (isset($byCategory[$application['category']])) {
            $byCategory[$application['category']][$application['status']]++;
        }
        $taskIds[$application['task_id']] = true;      // to count the different tasks applied for

        $rows[] = [
            $application['applicant_name'],
            $application['task_title'] . ($application['is_deleted'] ? ' (removed)' : ''),
            $application['category'],
            format_date($application['applied_at']),
            $application['status'],
        ];
    }

    // Acceptance rate = accepted / decided (pending applications are not decided yet).
    $decided        = $statusCounts['Accepted'] + $statusCounts['Rejected'];
    $acceptanceRate = $decided > 0 ? round($statusCounts['Accepted'] / $decided * 100) . '%' : '—';
    $perTask        = count($taskIds) > 0 ? round(count($applications) / count($taskIds), 1) : 0;

    $categoryRows = [];
    foreach ($byCategory as $category => $counts) {
        $categoryRows[] = [$category, array_sum($counts), $counts['Pending'], $counts['Accepted'], $counts['Rejected']];
    }

    return [
        'summary' => [
            ['Applications',          count($applications)],
            ['Pending',               $statusCounts['Pending']],
            ['Accepted',              $statusCounts['Accepted']],
            ['Rejected',              $statusCounts['Rejected']],
            ['Acceptance rate',       $acceptanceRate],
            ['Applications per task', $perTask],
        ],
        'sections' => [
            [
                'title'   => 'Applications by task category',
                'columns' => ['Category', 'Applications', 'Pending', 'Accepted', 'Rejected'],
                'rows'    => $categoryRows,
                'empty'   => '',
            ],
            [
                'title'   => 'Applications made in this period',
                'columns' => ['Applicant', 'Task', 'Category', 'Applied on', 'Status'],
                'rows'    => $rows,
                'empty'   => 'No applications were made in this period.',
            ],
        ],
        'notes' => [
            'Acceptance rate = accepted ÷ (accepted + rejected). Pending applications are not included because they have not been decided yet.',
            'Applications that a student withdrew are deleted, so they are not counted.',
        ],
    ];
}

/**
 * 3. Student activity: what each student did in the period.
 */
function report_students(PDO $pdo, string $from, string $to): array
{
    // One row per student. Each sub-query counts one kind of activity inside the period.
    // (Every placeholder has its own name because each can only be used once.)
    $stmt = $pdo->prepare(
        "SELECT u.full_name, u.email, u.created_at,
                (SELECT COUNT(*) FROM tasks t
                  WHERE t.user_id = u.id AND t.created_at >= :from1 AND t.created_at < :to1) AS tasks_posted,
                (SELECT COUNT(*) FROM applications a
                  WHERE a.applicant_id = u.id AND a.applied_at >= :from2 AND a.applied_at < :to2) AS applications_made,
                (SELECT COUNT(*) FROM applications a
                  WHERE a.applicant_id = u.id AND a.status = 'Accepted'
                    AND a.applied_at >= :from3 AND a.applied_at < :to3) AS applications_accepted,
                (SELECT COUNT(*) FROM tasks t
                  WHERE t.assigned_user_id = u.id AND t.status = 'Done' AND t.is_deleted = 0
                    AND t.completed_at >= :from4 AND t.completed_at < :to4) AS tasks_completed
           FROM users u
          WHERE u.role = 'student'
          ORDER BY u.full_name"
    );
    $stmt->execute([
        'from1' => $from, 'to1' => $to, 'from2' => $from, 'to2' => $to,
        'from3' => $from, 'to3' => $to, 'from4' => $from, 'to4' => $to,
    ]);
    $students = $stmt->fetchAll();

    $newStudents = 0;
    $active      = [];
    foreach ($students as $student) {
        if ($student['created_at'] >= $from && $student['created_at'] < $to) {
            $newStudents++;
        }
        $student['total'] = $student['tasks_posted'] + $student['applications_made'] + $student['tasks_completed'];
        if ($student['total'] > 0) {
            $active[] = $student;
        }
    }

    // Most active first (then A-Z).
    usort($active, fn ($a, $b) => [$b['total'], $a['full_name']] <=> [$a['total'], $b['full_name']]);

    $rows = [];
    foreach ($active as $student) {
        $rows[] = [
            $student['full_name'], $student['email'], format_date($student['created_at']),
            (int) $student['tasks_posted'], (int) $student['applications_made'],
            (int) $student['applications_accepted'], (int) $student['tasks_completed'],
        ];
    }

    return [
        'summary' => [
            ['Registered students', count($students)],
            ['New in this period',  $newStudents],
            ['Active students',     count($active)],
            ['Inactive students',   count($students) - count($active)],
            ['Most active',         $active[0]['full_name'] ?? '—'],
        ],
        'sections' => [
            [
                'title'   => 'Activity per student (most active first)',
                'columns' => ['Student', 'Email', 'Registered', 'Tasks posted', 'Applications', 'Accepted', 'Tasks completed'],
                'rows'    => $rows,
                'empty'   => 'No student posted, applied for or completed a task in this period.',
            ],
        ],
        'notes' => [
            'A student is "active" if they posted a task, applied for a task or completed a task in the period.',
            '"Accepted" counts the applications made in the period that have been accepted.',
        ],
    ];
}

/**
 * 4. Moderation report: tasks REMOVED by admins in the period.
 */
function report_moderation(PDO $pdo, string $from, string $to): array
{
    $stmt = $pdo->prepare(
        'SELECT t.title, t.category, t.deletion_reason, t.deletion_note, t.deleted_at,
                owner.full_name   AS owner_name,
                remover.full_name AS removed_by_name,
                (SELECT COUNT(*) FROM applications a WHERE a.task_id = t.id) AS application_count
           FROM tasks t
           JOIN users owner        ON owner.id   = t.user_id
           LEFT JOIN users remover ON remover.id = t.deleted_by
          WHERE t.is_deleted = 1 AND t.deleted_at >= :from AND t.deleted_at < :to
          ORDER BY t.deleted_at DESC, t.id DESC'
    );
    $stmt->execute(['from' => $from, 'to' => $to]);
    $tasks = $stmt->fetchAll();

    $byReason = array_fill_keys(TASK_REMOVAL_REASONS, 0);
    $byReason['No reason given'] = 0;
    $byAdmin      = [];
    $owners       = [];
    $applications = 0;
    $rows         = [];

    foreach ($tasks as $task) {
        $reason = $task['deletion_reason'] ?? 'No reason given';
        $byReason[$reason] = ($byReason[$reason] ?? 0) + 1;

        $admin = $task['removed_by_name'] ?? 'Unknown admin';   // the admin account may have been deleted
        $byAdmin[$admin] = ($byAdmin[$admin] ?? 0) + 1;

        $owners[$task['owner_name']] = true;
        $applications += (int) $task['application_count'];

        $rows[] = [
            $task['title'], $task['owner_name'], $task['category'], $reason,
            $task['deletion_note'] ?? '', $admin, format_date($task['deleted_at']), (int) $task['application_count'],
        ];
    }

    $reasonRows = [];
    foreach ($byReason as $reason => $count) {
        $reasonRows[] = [$reason, $count];
    }
    arsort($byAdmin);
    $adminRows = [];
    foreach ($byAdmin as $admin => $count) {
        $adminRows[] = [$admin, $count];
    }

    return [
        'summary' => [
            ['Tasks removed',          count($tasks)],
            ['Students affected',      count($owners)],
            ['Applications kept',      $applications],
            ['Admins who removed tasks', count($byAdmin)],
        ],
        'sections' => [
            [
                'title'   => 'Removals by reason',
                'columns' => ['Reason', 'Tasks removed'],
                'rows'    => $reasonRows,
                'empty'   => '',
            ],
            [
                'title'   => 'Removals by admin',
                'columns' => ['Admin', 'Tasks removed'],
                'rows'    => $adminRows,
                'empty'   => 'No tasks were removed in this period.',
            ],
            [
                'title'   => 'Tasks removed in this period',
                'columns' => ['Task', 'Posted by', 'Category', 'Reason', 'Admin note', 'Removed by', 'Removed on', 'Applications'],
                'rows'    => $rows,
                'empty'   => 'No tasks were removed in this period.',
            ],
        ],
        'notes' => ['Removed tasks are soft-deleted: the task and its applications stay in the database, which is what makes this report possible.'],
    ];
}

/**
 * 5. Completion report: tasks marked as Done in the period.
 */
function report_completion(PDO $pdo, string $from, string $to): array
{
    $stmt = $pdo->prepare(
        "SELECT t.title, t.category, t.event_name, t.deadline, t.created_at, t.completed_at,
                owner.full_name    AS owner_name,
                assignee.full_name AS assignee_name
           FROM tasks t
           JOIN users owner         ON owner.id    = t.user_id
           LEFT JOIN users assignee ON assignee.id = t.assigned_user_id
          WHERE t.status = 'Done' AND t.is_deleted = 0
            AND t.completed_at >= :from AND t.completed_at < :to
          ORDER BY t.completed_at DESC, t.id DESC"
    );
    $stmt->execute(['from' => $from, 'to' => $to]);
    $tasks = $stmt->fetchAll();

    $onTime     = 0;
    $totalDays  = 0;
    $helpers    = [];
    $byCategory = array_fill_keys(TASK_CATEGORIES, 0);
    $rows       = [];

    foreach ($tasks as $task) {
        // On time = completed on or before the deadline day.
        $isOnTime = substr($task['completed_at'], 0, 10) <= $task['deadline'];
        if ($isOnTime) {
            $onTime++;
        }
        // Whole days from posting to completion.
        $days = (new DateTime(substr($task['created_at'], 0, 10)))->diff(new DateTime(substr($task['completed_at'], 0, 10)))->days;
        $totalDays += $days;

        $assignee = $task['assignee_name'] ?? 'Deleted account';
        $helpers[$assignee] = true;
        if (isset($byCategory[$task['category']])) {
            $byCategory[$task['category']]++;
        }

        $rows[] = [
            $task['title'], $task['owner_name'], $assignee, $task['category'],
            format_date($task['created_at']), format_date($task['deadline']), format_date($task['completed_at']),
            $days, $isOnTime ? 'Yes' : 'No',
        ];
    }

    $count = count($tasks);
    $categoryRows = [];
    foreach ($byCategory as $category => $completed) {
        $categoryRows[] = [$category, $completed];
    }

    return [
        'summary' => [
            ['Tasks completed',            $count],
            ['Completed on time',          $count > 0 ? $onTime . ' (' . round($onTime / $count * 100) . '%)' : '—'],
            ['Students who completed',     count($helpers)],
            ['Average days to complete',   $count > 0 ? round($totalDays / $count, 1) : '—'],
        ],
        'sections' => [
            [
                'title'   => 'Completed tasks by category',
                'columns' => ['Category', 'Tasks completed'],
                'rows'    => $categoryRows,
                'empty'   => '',
            ],
            [
                'title'   => 'Tasks completed in this period',
                'columns' => ['Task', 'Posted by', 'Completed by', 'Category', 'Posted on', 'Deadline', 'Completed on', 'Days', 'On time'],
                'rows'    => $rows,
                'empty'   => 'No tasks were marked as Done in this period.',
            ],
        ],
        'notes' => [
            'On time = the owner marked the task as Done on or before its deadline.',
            'Days = whole days from the day the task was posted to the day it was marked as Done.',
        ],
    ];
}
