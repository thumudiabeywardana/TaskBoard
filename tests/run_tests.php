<?php
/**
 * TaskBoard unit tests (COMMAND LINE ONLY).
 *
 * Each test calls ONE function with a chosen input and compares the result
 * with the expected result. No testing framework is needed: check() below
 * does the comparison and prints PASS or FAIL.
 *
 * HOW TO RUN (from the taskboard folder):
 *     /Applications/XAMPP/xamppfiles/bin/php tests/run_tests.php            (summary)
 *     /Applications/XAMPP/xamppfiles/bin/php tests/run_tests.php --details  (also shows expected / actual)
 *
 * The tests do not use the database, so they never change any data.
 * The exit code is 0 when every test passes and 1 when any test fails.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('The tests can only be run from the command line.');
}

// Load the functions under test (no database connection is opened).
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/task_helpers.php';
require_once __DIR__ . '/../includes/notifications.php';
require_once __DIR__ . '/../includes/reports.php';

$showDetails = in_array('--details', $argv, true);
$passed = 0;
$failed = 0;

/* ---------------------------------------------------------------------
 * The tiny test framework
 * ------------------------------------------------------------------- */

function suite(string $title): void
{
    echo "\n" . $title . "\n" . str_repeat('-', mb_strlen($title)) . "\n";
}

/**
 * Turn any value into readable text for the report.
 */
function show(mixed $value): string
{
    return match (true) {
        $value === null          => 'null',
        $value === true          => 'true',
        $value === false         => 'false',
        $value instanceof DateTime => 'date ' . $value->format('Y-m-d'),
        is_array($value)         => $value === [] ? 'no errors' : 'errors: ' . implode(', ', array_keys($value)),
        default                  => (string) $value,
    };
}

/**
 * Compare the expected and the actual result, and print the outcome.
 */
function check(string $id, string $description, mixed $expected, mixed $actual): void
{
    global $passed, $failed, $showDetails;

    $ok = show($expected) === show($actual);
    $ok ? $passed++ : $failed++;

    printf("  %s  %-6s %s\n", $ok ? "\033[32mPASS\033[0m" : "\033[31mFAIL\033[0m", $id, $description);
    if ($showDetails || !$ok) {
        printf("               expected: %s\n               actual:   %s\n", show($expected), show($actual));
    }
}

/**
 * A valid task form; each test changes one field.
 */
function valid_task(array $changes = []): array
{
    return array_merge([
        'title'           => 'Design the AI Workshop poster',
        'description'     => 'Design an A3 poster for the AI Workshop with the date, venue and logo.',
        'category'        => 'Design',
        'event_name'      => 'AI Workshop',
        'deadline'        => date('Y-m-d', strtotime('+7 days')),
        'location'        => '',
        'required_skills' => '',
    ], $changes);
}

/** The error message for one field, or 'no error'. */
function task_error(array $input, string $field): string
{
    return validate_task_input($input)[$field] ?? 'no error';
}

echo "TaskBoard unit tests  (" . date('j M Y, H:i') . ")\n";

/* ---------------------------------------------------------------------
 * 1. Task validation: validate_task_input()   (Create and Edit Task)
 * ------------------------------------------------------------------- */
suite('1. Task validation - validate_task_input()');

check('TV-01', 'A complete, valid task has no errors', [], validate_task_input(valid_task()));
check('TV-02', 'Empty title is rejected', 'Please enter a task title.', task_error(valid_task(['title' => '']), 'title'));
check('TV-03', 'Title with 4 characters is too short', 'Title must be between 5 and 200 characters.', task_error(valid_task(['title' => 'Logo']), 'title'));
check('TV-04', 'Title with exactly 5 characters is accepted', 'no error', task_error(valid_task(['title' => 'Flyer']), 'title'));
check('TV-05', 'Title with 201 characters is too long', 'Title must be between 5 and 200 characters.', task_error(valid_task(['title' => str_repeat('a', 201)]), 'title'));
check('TV-06', 'Description under 20 characters is rejected', 'Description must be at least 20 characters, so applicants understand the task.', task_error(valid_task(['description' => 'Make a poster.']), 'description'));
check('TV-07', 'Category not in the list is rejected', 'Please choose a category from the list.', task_error(valid_task(['category' => 'Hacking']), 'category'));
check('TV-08', 'Empty deadline is rejected', 'Please choose a deadline.', task_error(valid_task(['deadline' => '']), 'deadline'));
check('TV-09', 'Deadline in the past is rejected', 'The deadline cannot be in the past.', task_error(valid_task(['deadline' => date('Y-m-d', strtotime('-1 day'))]), 'deadline'));
check('TV-10', 'Deadline of today is accepted', 'no error', task_error(valid_task(['deadline' => date('Y-m-d')]), 'deadline'));
check('TV-11', 'Impossible date 2026-02-31 is rejected', 'Please enter a valid date.', task_error(valid_task(['deadline' => '2026-02-31']), 'deadline'));
check('TV-12', 'Text instead of a date is rejected', 'Please enter a valid date.', task_error(valid_task(['deadline' => 'next friday']), 'deadline'));
check('TV-13', 'Deadline more than one year ahead is rejected', 'The deadline must be within one year from today.', task_error(valid_task(['deadline' => date('Y-m-d', strtotime('+1 year +1 day'))]), 'deadline'));
check('TV-14', 'Empty event is rejected', 'Please enter the event this task is for.', task_error(valid_task(['event_name' => '']), 'event_name'));
check('TV-15', 'Location longer than 150 characters is rejected', 'Location must be no longer than 150 characters.', task_error(valid_task(['location' => str_repeat('x', 151)]), 'location'));
check('TV-16', 'Several wrong fields give several errors', ['title' => 1, 'description' => 1, 'category' => 1], validate_task_input(valid_task(['title' => '', 'description' => 'short', 'category' => ''])));

/* ---------------------------------------------------------------------
 * 2. Form input cleaning: task_input_from_post()
 * ------------------------------------------------------------------- */
suite('2. Form input cleaning - task_input_from_post()');

$_POST = ['title' => '   Design the poster   ', 'description' => 'x', 'category' => 'Design', 'event_name' => 'AI    Workshop',
          'deadline' => '2026-12-20', 'location' => '', 'required_skills' => ''];
$cleaned = task_input_from_post();
check('IN-01', 'Spaces around the title are removed', 'Design the poster', $cleaned['title']);
check('IN-02', 'Repeated spaces in the event name are collapsed', 'AI Workshop', $cleaned['event_name']);
$_POST = ['title' => ['an', 'array']];             // a tampered form that sends an array
check('IN-03', 'A field sent as an array becomes empty (no crash)', '', task_input_from_post()['title']);
$_POST = [];

/* ---------------------------------------------------------------------
 * 3. Account validation: names and passwords (Register and Profile)
 * ------------------------------------------------------------------- */
suite('3. Account validation - validate_full_name() / validate_new_password()');

check('AV-01', 'A normal full name is accepted', null, validate_full_name('Ann Perera'));
check('AV-02', 'Empty name is rejected', 'Please enter your full name.', validate_full_name(''));
check('AV-03', 'One-letter name is too short', 'Full name must be between 2 and 150 characters.', validate_full_name('A'));
check('AV-04', 'Name with only numbers is rejected', 'Full name must contain letters.', validate_full_name('12345'));
check('AV-05', 'Repeated spaces in a name are collapsed', 'Ann Perera', clean_full_name('Ann     Perera'));
check('AV-06', 'Valid password (letters + number, 8+) is accepted', null, validate_new_password('Student123'));
check('AV-07', 'Password shorter than 8 characters is rejected', 'Password must be at least 8 characters long.', validate_new_password('abc123'));
check('AV-08', 'Password without a number is rejected', 'Password must contain at least one letter and one number.', validate_new_password('password'));
check('AV-09', 'Password without a letter is rejected', 'Password must contain at least one letter and one number.', validate_new_password('12345678'));
check('AV-10', 'Password longer than 72 bytes is rejected', 'Password is too long (maximum 72 characters; accented letters count as two).', validate_new_password(str_repeat('a1', 37)));

/* ---------------------------------------------------------------------
 * 4. Roles: is_admin() / home_page_for()
 * ------------------------------------------------------------------- */
suite('4. Roles - is_admin() / home_page_for()');

check('RL-01', 'A user with role admin is an admin', true, is_admin(['role' => 'admin']));
check('RL-02', 'A user with role student is not an admin', false, is_admin(['role' => 'student']));
check('RL-03', 'A user with no role is treated as a student', false, is_admin([]));
check('RL-04', 'Admins are sent to the Admin Dashboard', 'admin/dashboard.php', home_page_for('admin'));
check('RL-05', 'Students are sent to the student dashboard', 'dashboard.php', home_page_for('student'));
check('RL-06', 'An unknown role is sent to the student dashboard', 'dashboard.php', home_page_for('superuser'));

/* ---------------------------------------------------------------------
 * 5. Notification links: is_safe_internal_link() / notification_link()
 * ------------------------------------------------------------------- */
suite('5. Notification links - is_safe_internal_link() / notification_link()');

check('NL-01', 'A TaskBoard page with an id is a safe link', true, is_safe_internal_link('tasks/details.php?id=12'));
check('NL-02', 'A link to another website is blocked', false, is_safe_internal_link('https://evil.example/login.php'));
check('NL-03', 'A protocol-relative link (//site) is blocked', false, is_safe_internal_link('//evil.example/a.php'));
check('NL-04', 'A javascript: link is blocked', false, is_safe_internal_link('javascript:alert(1)'));
check('NL-05', 'A ../ path outside the site is blocked', false, is_safe_internal_link('../config/database.php'));
check('NL-06', 'A parameter that is not a number is blocked', false, is_safe_internal_link('tasks/details.php?id=<script>'));
check('NL-07', 'Notification for an existing task keeps its link', 'tasks/details.php?id=12',
      notification_link(['link' => 'tasks/details.php?id=12', 'related_task_id' => 12]));
check('NL-08', 'Notification for a deleted task has no link', null,
      notification_link(['link' => 'tasks/details.php?id=12', 'related_task_id' => null]));

/* ---------------------------------------------------------------------
 * 6. Output and display helpers: e(), initials(), plural(), excerpt()
 * ------------------------------------------------------------------- */
suite('6. Output helpers - e() / initials() / plural() / excerpt()');

check('OH-01', 'HTML in user text is escaped (stops XSS)', '&lt;script&gt;alert(1)&lt;/script&gt;', e('<script>alert(1)</script>'));
check('OH-02', 'Quotes are escaped too', '&quot;Hi&quot; &amp; &#039;bye&#039;', e('"Hi" & \'bye\''));
check('OH-03', 'Initials use the first two words', 'KP', initials('Kamal Perera'));
check('OH-04', 'Initials skip symbols at the start of a word', 'AP', initials('(Ann) Perera'));
check('OH-05', 'Initials of an empty name are "?"', '?', initials(''));
check('OH-06', 'plural() uses the singular for 1', '1 application', plural(1, 'application', 'applications'));
check('OH-07', 'plural() uses the plural for 0', '0 applications', plural(0, 'application', 'applications'));
check('OH-08', 'Long text is shortened at a word with "…"', 'Design an A3…', excerpt('Design an A3 poster for the workshop', 14));
check('OH-09', 'format_date() shows a readable date', '19 Dec 2026', format_date('2026-12-19'));

/* ---------------------------------------------------------------------
 * 7. Report period: report_date_from_query()   (Admin Reports)
 * ------------------------------------------------------------------- */
suite('7. Report dates - report_date_from_query()');

$_GET = ['from' => '2026-12-01'];
check('RP-01', 'A real date is accepted', 'date 2026-12-01', report_date_from_query('from'));
$_GET = ['from' => ''];
check('RP-02', 'An empty date means "use the default"', null, report_date_from_query('from'));
$_GET = ['from' => '2026-02-31'];
check('RP-03', 'An impossible date is rejected', false, report_date_from_query('from'));
$_GET = ['from' => "2026-12-01' OR 1=1"];
check('RP-04', 'SQL text in the date is rejected', false, report_date_from_query('from'));
$_GET = ['from' => ['2026-12-01']];
check('RP-05', 'A date sent as an array is ignored (no crash)', null, report_date_from_query('from'));
$_GET = [];

/* ---------------------------------------------------------------------
 * Summary
 * ------------------------------------------------------------------- */
$total = $passed + $failed;
echo "\n" . str_repeat('=', 50) . "\n";
printf("Total: %d   Passed: %d   Failed: %d\n", $total, $passed, $failed);
echo $failed === 0 ? "\033[32mALL TESTS PASSED\033[0m\n" : "\033[31mSOME TESTS FAILED\033[0m\n";
exit($failed === 0 ? 0 : 1);
