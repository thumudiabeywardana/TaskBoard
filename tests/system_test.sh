#!/bin/bash
# =====================================================================
# TaskBoard SYSTEM TESTS (end-to-end, over real HTTP requests)
#
# Each test sends a real request to TaskBoard with curl, exactly as a
# browser would (cookies, CSRF tokens, form posts), and then checks:
#   - the HTTP response (status code and where it redirects), and
#   - what was really saved in the database.
#
# USAGE (macOS, from the taskboard folder, with Apache + MySQL running):
#     bash tests/system_test.sh            # run all tests
#     bash tests/system_test.sh --details  # also show expected / actual values
#
# Test accounts all start with "st_" and are DELETED before and after the
# run (with their tasks, applications and notifications). No other data is
# changed.
# Exit code: 0 = all passed, 1 = at least one failed.
# =====================================================================

BASE="http://localhost/taskboard"
BIN="/Applications/XAMPP/xamppfiles/bin"
DB="taskboard_db"
DOMAIN="taskboard.test"
PASSWORD="Student123"
ADMIN_PASSWORD="Admin1234"
DETAILS=0; [ "$1" = "--details" ] && DETAILS=1

cd "$(dirname "$0")/.." || exit 1
TMP="$(mktemp -d)"
ERRLOG="/Applications/XAMPP/xamppfiles/logs/php_error_log"
ERR_BEFORE=$(wc -l < "$ERRLOG" 2>/dev/null || echo 0)
N=0   # counter for page tests
PASS=0; FAIL=0

# ---------------------------------------------------------------- helpers
sql() { "$BIN/mysql" -u root "$DB" -N -B -e "$1" 2>/dev/null; }

# http JAR METHOD PATH [curl options...]  -> prints "CODE REDIRECT_URL"
# The page body is saved in $TMP/body.
http() {
    local jar="$TMP/$1.jar" method="$2" path="$3"; shift 3
    curl -s -o "$TMP/body" -w '%{http_code} %{redirect_url}' \
         -b "$jar" -c "$jar" -X "$method" "$BASE/$path" "$@"
}

# token JAR PATH -> the CSRF token from a form on that page
token() {
    curl -s -b "$TMP/$1.jar" -c "$TMP/$1.jar" "$BASE/$2" \
        | sed -n 's/.*name="csrf_token" value="\([0-9a-f]*\)".*/\1/p' | head -1
}

check() {   # check ID DESCRIPTION EXPECTED ACTUAL
    if [ "$3" = "$4" ]; then
        PASS=$((PASS+1)); printf '  PASS  %-6s %s\n' "$1" "$2"
    else
        FAIL=$((FAIL+1)); printf '  FAIL  %-6s %s\n' "$1" "$2"
    fi
    if [ $DETAILS = 1 ] || [ "$3" != "$4" ]; then
        printf '                expected: %s\n                actual:   %s\n' "$3" "$4"
    fi
}

contains() {   # contains ID DESCRIPTION TEXT  (checks the last page body)
    if grep -qF -- "$3" "$TMP/body"; then check "$1" "$2" "found: $3" "found: $3"
    else check "$1" "$2" "found: $3" "not found"; fi
}

section() { printf '\n== %s\n' "$1"; }

cleanup() {
    sql "DELETE n FROM notifications n JOIN tasks t ON t.id = n.related_task_id
           JOIN users u ON u.id = t.user_id WHERE u.email LIKE 'st\\_%@$DOMAIN';
         DELETE FROM users WHERE email LIKE 'st\\_%@$DOMAIN';"
}

register() {   # register WHO NAME
    local t; t=$(token "$1" auth/register.php)
    http "$1" POST auth/register.php --data-urlencode "csrf_token=$t" \
        --data-urlencode "full_name=$2" --data-urlencode "email=st_$1@$DOMAIN" \
        --data-urlencode "password=$PASSWORD" --data-urlencode "confirm_password=$PASSWORD"
}

login() {   # login WHO PASSWORD
    local t; t=$(token "$1" auth/login.php)
    http "$1" POST auth/login.php --data-urlencode "csrf_token=$t" \
        --data-urlencode "email=st_$1@$DOMAIN" --data-urlencode "password=$2"
}

create_task() {   # create_task WHO TITLE  -> prints "CODE REDIRECT"
    local t; t=$(token "$1" tasks/create.php)
    http "$1" POST tasks/create.php --data-urlencode "csrf_token=$t" \
        --data-urlencode "event_name=AI Workshop" --data-urlencode "title=$2" \
        --data-urlencode "description=Help with this task for the AI Workshop in the main lab." \
        --data-urlencode "category=Technical Support" --data-urlencode "deadline=$DEADLINE" \
        --data-urlencode "location=Main lab" --data-urlencode "required_skills=Teamwork"
}

apply_to() {   # apply_to WHO TASK_ID
    local t; t=$(token "$1" "applications/apply.php?task_id=$2")
    http "$1" POST "applications/apply.php?task_id=$2" --data-urlencode "csrf_token=$t" \
        --data-urlencode "application_message=I would like to help with this task and I am free this week."
}

decide() {   # decide WHO TASK_ID APPLICATION_ID accept|reject
    local t; t=$(token "$1" "applications/review.php?task_id=$2")
    http "$1" POST applications/update_status.php --data-urlencode "csrf_token=$t" \
        --data-urlencode "application_id=$3" --data-urlencode "decision=$4"
}

remove_task() {   # remove_task WHO TASK_ID REASON
    local t; t=$(token "$1" admin/manage_tasks.php)
    http "$1" POST admin/remove_task.php --data-urlencode "csrf_token=$t" \
        --data-urlencode "task_id=$2" --data-urlencode "reason=$3" \
        --data-urlencode "note=The same task was already posted." --data-urlencode "return_to=manage_tasks"
}

DEADLINE=$(date -v+7d +%Y-%m-%d)
echo "TaskBoard system tests   ($(date '+%d %b %Y %H:%M'))"

# ---------------------------------------------------------------- setup
section "Setup: remove old test data, create a test admin with the CLI script"
cleanup
OUT=$(printf '%s\n%s\n' "$ADMIN_PASSWORD" "$ADMIN_PASSWORD" \
      | "$BIN/php" database/create_admin.php "st_admin@$DOMAIN" "System Test Admin" 2>&1)
if echo "$OUT" | grep -q "Done: admin account created" && ! echo "$OUT" | grep -qi "warning"; then R="created, no warning"
else R="$OUT"; fi
check SU-01 "create_admin.php works with a piped password" "created, no warning" "$R"

# ---------------------------------------------------------------- accounts
section "1. Accounts and login"
check AC-01 "Register student A -> sent to login"   "302 $BASE/auth/login.php" "$(register a 'Test Student A')"
check AC-02 "Register student B -> sent to login"   "302 $BASE/auth/login.php" "$(register b 'Test Student B')"
check AC-03 "Register student C -> sent to login"   "302 $BASE/auth/login.php" "$(register c 'Test Student C')"
check AC-04 "New accounts get the student role"     "3" "$(sql "SELECT COUNT(*) FROM users WHERE email LIKE 'st\\_%@$DOMAIN' AND role='student'")"
T=$(token dup auth/register.php)
http dup POST auth/register.php --data-urlencode "csrf_token=$T" --data-urlencode "full_name=Copy Of A" \
    --data-urlencode "email=st_a@$DOMAIN" --data-urlencode "password=$PASSWORD" \
    --data-urlencode "confirm_password=$PASSWORD" >/dev/null
contains AC-05 "Registering the same email twice is refused" "An account with this email address already exists."
login a WrongPass1 >/dev/null
contains AC-06 "Wrong password shows an error"        "Invalid email or password."
check AC-07 "Student login -> student dashboard"      "302 $BASE/dashboard.php"       "$(login a "$PASSWORD")"
login b "$PASSWORD" >/dev/null; login c "$PASSWORD" >/dev/null
check AC-08 "Admin login -> admin dashboard"          "302 $BASE/admin/dashboard.php" "$(login admin "$ADMIN_PASSWORD")"

# ---------------------------------------------------------------- access control
section "2. Access control"
check SE-01 "Guest opening the dashboard -> login page"        "302 $BASE/auth/login.php" "$(http guest GET dashboard.php)"
check SE-02 "Student opening the admin dashboard -> 403"       "403 " "$(http a GET admin/dashboard.php)"
check SE-03 "Student opening Manage Tasks -> 403"              "403 " "$(http a GET admin/manage_tasks.php)"
check SE-04 "Student opening Reports -> 403"                   "403 " "$(http a GET admin/reports.php)"
check SE-05 "Student POST to remove_task.php -> 403"           "403 " "$(http a POST admin/remove_task.php --data 'task_id=1&reason=Spam')"
check SE-06 "Task id that is not a number -> 404"              "404 " "$(http a GET 'tasks/details.php?id=abc')"

# ---------------------------------------------------------------- tasks
section "3. Tasks"
R=$(create_task a "ST Set up the projector for the AI Workshop")
TASK1=$(sql "SELECT t.id FROM tasks t JOIN users u ON u.id=t.user_id WHERE u.email='st_a@$DOMAIN' ORDER BY t.id DESC LIMIT 1")
check TK-01 "A posts a task -> its details page"               "302 $BASE/tasks/details.php?id=$TASK1" "$R"
check TK-02 "The task is saved as Open"                         "Open" "$(sql "SELECT status FROM tasks WHERE id=$TASK1")"
check TK-03 "Every admin is notified of the new task"           "1" "$(sql "SELECT COUNT(*) FROM notifications n JOIN users u ON u.id=n.user_id WHERE u.email='st_admin@$DOMAIN' AND n.related_task_id=$TASK1")"
T=$(token a tasks/create.php)
http a POST tasks/create.php --data-urlencode "csrf_token=$T" --data-urlencode "event_name=AI Workshop" \
    --data-urlencode "title=Hi" --data-urlencode "description=Too short" --data-urlencode "category=Design" \
    --data-urlencode "deadline=$DEADLINE" >/dev/null
contains TK-04 "Invalid task is refused with a message"         "Title must be between 5 and 200 characters."
BEFORE=$(sql "SELECT COUNT(*) FROM tasks")
check TK-05 "Post without a CSRF token -> sent back"            "302 $BASE/tasks/create.php" \
      "$(http a POST tasks/create.php --data-urlencode 'title=No token task' --data-urlencode 'category=Design')"
check TK-06 "...and no task was saved"                          "$BEFORE" "$(sql "SELECT COUNT(*) FROM tasks")"
check TK-07 "B cannot edit A's task"                            "302 $BASE/tasks/details.php?id=$TASK1" "$(http b GET "tasks/edit.php?id=$TASK1")"

# ---------------------------------------------------------------- applications
section "4. Applications"
check AP-01 "B applies -> back to the task"                     "302 $BASE/tasks/details.php?id=$TASK1" "$(apply_to b $TASK1)"
apply_to b $TASK1 >/dev/null
check AP-02 "Applying twice does not create a 2nd application"  "1" "$(sql "SELECT COUNT(*) FROM applications a JOIN users u ON u.id=a.applicant_id WHERE u.email='st_b@$DOMAIN' AND a.task_id=$TASK1")"
apply_to c $TASK1 >/dev/null
check AP-03 "C applies too"                                     "2" "$(sql "SELECT COUNT(*) FROM applications WHERE task_id=$TASK1")"
apply_to a $TASK1 >/dev/null
check AP-04 "A cannot apply to their own task"                  "2" "$(sql "SELECT COUNT(*) FROM applications WHERE task_id=$TASK1")"
check AP-05 "A has 2 unread 'application received' notifications" "2" \
      "$(sql "SELECT COUNT(*) FROM notifications n JOIN users u ON u.id=n.user_id WHERE u.email='st_a@$DOMAIN' AND n.type='application_received' AND n.is_read=0")"
http a GET dashboard.php >/dev/null
contains AP-06 "A's bell shows the unread count 2"              'class="notif-badge">2<'

# ---------------------------------------------------------------- workflow
section "5. Workflow: Open -> Assigned -> Done"
APP_B=$(sql "SELECT a.id FROM applications a JOIN users u ON u.id=a.applicant_id WHERE u.email='st_b@$DOMAIN' AND a.task_id=$TASK1")
check WF-01 "A accepts B -> back to the review page"            "302 $BASE/applications/review.php?task_id=$TASK1" "$(decide a $TASK1 $APP_B accept)"
check WF-02 "Task is now Assigned to B"                         "Assigned/st_b@$DOMAIN" \
      "$(sql "SELECT CONCAT(t.status,'/',u.email) FROM tasks t JOIN users u ON u.id=t.assigned_user_id WHERE t.id=$TASK1")"
check WF-03 "C's application is rejected automatically"         "Rejected" \
      "$(sql "SELECT a.status FROM applications a JOIN users u ON u.id=a.applicant_id WHERE u.email='st_c@$DOMAIN' AND a.task_id=$TASK1")"
check WF-04 "B gets exactly one 'accepted' notification"        "1" \
      "$(sql "SELECT COUNT(*) FROM notifications n JOIN users u ON u.id=n.user_id WHERE u.email='st_b@$DOMAIN' AND n.type='application_accepted'")"
check WF-05 "C gets a 'rejected' notification"                  "1" \
      "$(sql "SELECT COUNT(*) FROM notifications n JOIN users u ON u.id=n.user_id WHERE u.email='st_c@$DOMAIN' AND n.type='application_rejected'")"
T=$(token b "tasks/details.php?id=$TASK1")
http b POST tasks/update_status.php --data-urlencode "csrf_token=$T" --data-urlencode "task_id=$TASK1" --data-urlencode "status=Done" >/dev/null
check WF-06 "B (not the owner) cannot mark it Done"             "Assigned" "$(sql "SELECT status FROM tasks WHERE id=$TASK1")"
T=$(token a "tasks/details.php?id=$TASK1")
http a POST tasks/update_status.php --data-urlencode "csrf_token=$T" --data-urlencode "task_id=$TASK1" --data-urlencode "status=Done" >/dev/null
check WF-07 "A marks it Done and the date is saved"             "Done/1" "$(sql "SELECT CONCAT(status,'/',completed_at IS NOT NULL) FROM tasks WHERE id=$TASK1")"
check WF-08 "B is notified that the task is complete"           "1" \
      "$(sql "SELECT COUNT(*) FROM notifications n JOIN users u ON u.id=n.user_id WHERE u.email='st_b@$DOMAIN' AND n.type='task_completed'")"

# ---------------------------------------------------------------- admin moderation
section "6. Admin moderation"
create_task a "ST Prepare slides for the AI Workshop" >/dev/null
TASK2=$(sql "SELECT t.id FROM tasks t JOIN users u ON u.id=t.user_id WHERE u.email='st_a@$DOMAIN' ORDER BY t.id DESC LIMIT 1")
apply_to c $TASK2 >/dev/null
remove_task admin $TASK2 "Not a real reason" >/dev/null
check AD-01 "A reason that is not on the list is refused"       "0" "$(sql "SELECT is_deleted FROM tasks WHERE id=$TASK2")"
check AD-02 "Admin removes the task -> Manage Tasks"            "302 $BASE/admin/manage_tasks.php" "$(remove_task admin $TASK2 'Duplicate task')"
check AD-03 "Task is soft-deleted with the reason"              "1/Duplicate task" "$(sql "SELECT CONCAT(is_deleted,'/',deletion_reason) FROM tasks WHERE id=$TASK2")"
check AD-04 "Its application is kept as a record"               "1" "$(sql "SELECT COUNT(*) FROM applications WHERE task_id=$TASK2")"
check AD-05 "Owner A is notified of the removal"                "1" \
      "$(sql "SELECT COUNT(*) FROM notifications n JOIN users u ON u.id=n.user_id WHERE u.email='st_a@$DOMAIN' AND n.related_task_id=$TASK2 AND n.type LIKE '%remov%'")"
remove_task admin $TASK2 "Duplicate task" >/dev/null
check AD-06 "Removing it again sends no second notification"    "1" \
      "$(sql "SELECT COUNT(*) FROM notifications n JOIN users u ON u.id=n.user_id WHERE u.email='st_a@$DOMAIN' AND n.related_task_id=$TASK2 AND n.type LIKE '%remov%'")"
check AD-07 "Students get 404 for the removed task"             "404 " "$(http b GET "tasks/details.php?id=$TASK2")"
check AD-08 "Nobody can apply to the removed task"              "404 " "$(http b GET "applications/apply.php?task_id=$TASK2")"

# ---------------------------------------------------------------- notifications
section "7. Notifications"
NOTE_A=$(sql "SELECT n.id FROM notifications n JOIN users u ON u.id=n.user_id WHERE u.email='st_a@$DOMAIN' AND n.is_read=0 ORDER BY n.id LIMIT 1")
T=$(token b notifications/index.php)
http b POST notifications/mark_read.php --data-urlencode "csrf_token=$T" --data-urlencode "notification_id=$NOTE_A" >/dev/null
check NT-01 "B cannot mark A's notification as read"            "0" "$(sql "SELECT is_read FROM notifications WHERE id=$NOTE_A")"
http a POST notifications/mark_read.php --data-urlencode "notification_id=$NOTE_A" >/dev/null
check NT-02 "Marking as read without a CSRF token is refused"   "0" "$(sql "SELECT is_read FROM notifications WHERE id=$NOTE_A")"
T=$(token a notifications/index.php)
http a POST notifications/mark_read.php --data-urlencode "csrf_token=$T" --data-urlencode "notification_id=$NOTE_A" >/dev/null
check NT-03 "A can mark their own notification as read"         "1" "$(sql "SELECT is_read FROM notifications WHERE id=$NOTE_A")"

# ---------------------------------------------------------------- pages
section "8. Every page loads (no PHP errors)"
for P in dashboard.php tasks/browse.php "tasks/browse.php?q=projector&status=all" tasks/my_tasks.php \
         tasks/create.php "tasks/details.php?id=$TASK1" applications/my_applications.php \
         notifications/index.php profile/index.php; do
    N=$((N+1)); check "PG-$(printf %02d $N)" "Student page $P" "200 " "$(http a GET "$P")"
done
for P in admin/dashboard.php admin/manage_tasks.php "admin/manage_tasks.php?status=removed" \
         admin/manage_users.php "admin/view_task.php?id=$TASK2" admin/reports.php \
         "admin/reports.php?type=completion&from=2026-01-01&to=2027-12-31"; do
    N=$((N+1)); check "PG-$(printf %02d $N)" "Admin page $P" "200 " "$(http admin GET "$P")"
done

ERR_AFTER=$(wc -l < "$ERRLOG" 2>/dev/null || echo 0)
check PG-$(printf %02d $((N+1))) "No new entries in the PHP error log" "0" "$((ERR_AFTER-ERR_BEFORE))"

# ---------------------------------------------------------------- logout
section "9. Logout"
T=$(token a dashboard.php)
check LO-01 "Logout -> login page with a message"               "302 $BASE/auth/login.php?logged_out=1" \
      "$(http a POST auth/logout.php --data-urlencode "csrf_token=$T")"
check LO-02 "After logout the dashboard is closed"              "302 $BASE/auth/login.php" "$(http a GET dashboard.php)"

# ---------------------------------------------------------------- finish
cleanup
case "$TMP" in /*tmp*) rm -r "$TMP" ;; esac
printf '\n------------------------------------------------\n'
printf 'Total: %d   Passed: %d   Failed: %d\n' $((PASS+FAIL)) $PASS $FAIL
if [ $FAIL -eq 0 ]; then echo "ALL TESTS PASSED"; exit 0; else echo "SOME TESTS FAILED"; exit 1; fi
