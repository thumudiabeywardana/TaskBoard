<?php
/**
 * The task form, shared by "Post a Task" (create.php) and "Edit Task" (edit.php).
 *
 * Before including, the page sets:
 *   $formAction  - where the form is submitted
 *   $input       - current field values (empty for a new task)
 *   $errors      - field name => error message
 *   $submitLabel - text on the submit button
 *   $cancelUrl   - where "Cancel" goes
 */
$minDeadline = date('Y-m-d');
$maxDeadline = date('Y-m-d', strtotime('+1 year'));
$eventSuggestions = existing_event_names($pdo);
?>
<form method="post" action="<?= e($formAction) ?>" class="card task-form" novalidate data-validate>
    <?= csrf_field() ?>

    <div class="form-group">
        <label for="event_name" class="form-label">Event <span class="required">*</span></label>
        <!-- list="..." shows the event names already used as suggestions (a built-in HTML feature),
             so tasks for the same event are grouped under exactly the same name. -->
        <input type="text" id="event_name" name="event_name" list="event-suggestions"
               class="form-control <?= isset($errors['event_name']) ? 'has-error' : '' ?>"
               value="<?= e($input['event_name']) ?>" minlength="3" maxlength="150" autocomplete="off" required
               placeholder="e.g. AI Workshop"
               data-required-message="Please enter the event this task is for."
               data-minlength-message="Event name must be at least 3 characters long.">
        <datalist id="event-suggestions">
            <?php foreach ($eventSuggestions as $eventName): ?>
                <option value="<?= e($eventName) ?>"></option>
            <?php endforeach; ?>
        </datalist>
        <?php if (isset($errors['event_name'])): ?>
            <?php field_error($errors, 'event_name'); ?>
        <?php else: ?>
            <p class="field-hint">Which event is this task for? Choose an existing event from the suggestions or type a new one.</p>
        <?php endif; ?>
    </div>

    <div class="form-group">
        <label for="title" class="form-label">Task title <span class="required">*</span></label>
        <input type="text" id="title" name="title" class="form-control <?= isset($errors['title']) ? 'has-error' : '' ?>"
               value="<?= e($input['title']) ?>" minlength="5" maxlength="200" required
               placeholder="e.g. Design the workshop poster"
               data-required-message="Please enter a task title."
               data-minlength-message="Title must be at least 5 characters long.">
        <?php field_error($errors, 'title'); ?>
    </div>

    <div class="form-group">
        <label for="description" class="form-label">Description <span class="required">*</span></label>
        <textarea id="description" name="description" rows="7"
                  class="form-control <?= isset($errors['description']) ? 'has-error' : '' ?>"
                  minlength="20" maxlength="5000" required
                  placeholder="What needs to be done, for which event, and any details applicants should know."
                  data-required-message="Please describe the task."
                  data-minlength-message="Description must be at least 20 characters long."><?= e($input['description']) ?></textarea>
        <?php if (isset($errors['description'])): ?>
            <?php field_error($errors, 'description'); ?>
        <?php else: ?>
            <p class="field-hint">At least 20 characters.</p>
        <?php endif; ?>
    </div>

    <div class="form-row">
        <div class="form-group">
            <label for="category" class="form-label">Category <span class="required">*</span></label>
            <select id="category" name="category" class="form-control <?= isset($errors['category']) ? 'has-error' : '' ?>"
                    required data-required-message="Please choose a category.">
                <option value="">Choose a category</option>
                <?php foreach (TASK_CATEGORIES as $category): ?>
                    <option value="<?= e($category) ?>" <?= $input['category'] === $category ? 'selected' : '' ?>><?= e($category) ?></option>
                <?php endforeach; ?>
            </select>
            <?php field_error($errors, 'category'); ?>
        </div>

        <div class="form-group">
            <label for="deadline" class="form-label">Deadline <span class="required">*</span></label>
            <input type="date" id="deadline" name="deadline" class="form-control <?= isset($errors['deadline']) ? 'has-error' : '' ?>"
                   value="<?= e($input['deadline']) ?>" min="<?= e($minDeadline) ?>" max="<?= e($maxDeadline) ?>" required
                   data-required-message="Please choose a deadline.">
            <?php field_error($errors, 'deadline'); ?>
        </div>
    </div>

    <div class="form-row">
        <div class="form-group">
            <label for="location" class="form-label">Location <span class="optional">(optional)</span></label>
            <input type="text" id="location" name="location" class="form-control <?= isset($errors['location']) ? 'has-error' : '' ?>"
                   value="<?= e($input['location']) ?>" maxlength="150" placeholder="e.g. Faculty of Computing (On-campus)">
            <?php field_error($errors, 'location'); ?>
        </div>

        <div class="form-group">
            <label for="required_skills" class="form-label">Required skills <span class="optional">(optional)</span></label>
            <input type="text" id="required_skills" name="required_skills"
                   class="form-control <?= isset($errors['required_skills']) ? 'has-error' : '' ?>"
                   value="<?= e($input['required_skills']) ?>" maxlength="255" placeholder="e.g. Canva or Figma, basic design">
            <?php field_error($errors, 'required_skills'); ?>
        </div>
    </div>

    <div class="form-actions">
        <a href="<?= e($cancelUrl) ?>" class="btn btn-secondary">Cancel</a>
        <button type="submit" class="btn btn-primary"><?= e($submitLabel) ?></button>
    </div>
</form>
