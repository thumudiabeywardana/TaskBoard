<?php
/**
 * Cancel an application: the DELETE part of Application CRUD.
 * Receives a POST from My Applications (after "Are you sure?").
 *
 * Only the applicant who sent it can cancel, and only while it is Pending.
 * Accepted and Rejected applications stay as a record of the decision.
 */

require_once __DIR__ . '/../includes/auth_check.php';

if (!is_post_request()) {
    redirect('applications/my_applications.php');
}

verify_csrf();

$applicationId = filter_var($_POST['application_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

if ($applicationId === false) {
    set_flash('error', 'Invalid request.');
    redirect('applications/my_applications.php');
}

// The WHERE clause contains all the rules: this application, sent by YOU,
// still Pending. If any rule fails, no row matches and nothing is deleted.
$stmt = $pdo->prepare(
    "DELETE a FROM applications a
       JOIN tasks t ON t.id = a.task_id
      WHERE a.id = :id AND a.applicant_id = :user_id AND a.status = 'Pending' AND t.is_deleted = 0"
);
$stmt->execute(['id' => $applicationId, 'user_id' => $currentUser['id']]);

if ($stmt->rowCount() === 1) {
    set_flash('success', 'Your application has been withdrawn.');
} else {
    set_flash('error', 'This application cannot be withdrawn. Only your own pending applications for active tasks can be withdrawn.');
}
redirect('applications/my_applications.php');
