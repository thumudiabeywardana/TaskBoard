<?php
/**
 * The "Remove task" confirmation dialog for admin pages.
 *
 * Any button/link with data-remove-task="<task id>" and data-task-title="..."
 * opens this dialog (see setUpRemoveTaskDialog() in script.js), which fills in
 * the task id and title. The form POSTs to admin/remove_task.php, where the
 * server checks everything again.
 *
 * Without JavaScript, those links simply open the admin task view, which has
 * the same form on the page.
 *
 * Before including, the page sets $removeReturnTo ('dashboard', 'manage_tasks' or 'view_task').
 */
?>
<dialog class="modal" id="remove-task-dialog" aria-labelledby="remove-task-title">
    <form method="post" action="<?= e(url('admin/remove_task.php')) ?>" class="modal-body">
        <?= csrf_field() ?>
        <input type="hidden" name="task_id" value="" data-remove-field="task_id">
        <input type="hidden" name="return_to" value="<?= e($removeReturnTo) ?>">

        <div class="modal-head">
            <span class="modal-icon"><?= icon('alert', 22) ?></span>
            <div>
                <h2 id="remove-task-title" class="modal-title">Remove this task?</h2>
                <p class="modal-text">
                    “<strong data-remove-field="title"></strong>” will be hidden from all students and can no longer
                    receive applications or be assigned. Its applications are kept as a record, and the owner will be notified.
                </p>
            </div>
        </div>

        <div class="form-group">
            <label for="remove-reason" class="form-label">Reason <span class="optional">(optional)</span></label>
            <select id="remove-reason" name="reason" class="form-control">
                <option value="">Choose a reason</option>
                <?php foreach (TASK_REMOVAL_REASONS as $reasonOption): ?>
                    <option value="<?= e($reasonOption) ?>"><?= e($reasonOption) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="remove-note" class="form-label">Short explanation <span class="optional">(optional, shown to the owner)</span></label>
            <textarea id="remove-note" name="note" class="form-control" rows="3" maxlength="500"
                      placeholder="e.g. This task is not related to a Faculty of Computing activity."></textarea>
        </div>

        <div class="modal-actions">
            <button type="button" class="btn btn-secondary" data-dialog-close>Cancel</button>
            <button type="submit" class="btn btn-danger-solid"><?= icon('trash', 18) ?> Remove task</button>
        </div>
    </form>
</dialog>
