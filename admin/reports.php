<?php
/**
 * Admin: Reports. Generates activity reports for a chosen date range.
 *
 *   reports.php?type=tasks&from=2026-12-01&to=2026-12-31
 *
 * Reports only READ data, so they use GET (the URL can be bookmarked or shared
 * with another admin). Only admins can open this page (admin_check.php).
 */

require_once __DIR__ . '/../includes/admin_check.php';   // admins only (checked on the server)
require_once __DIR__ . '/../includes/reports.php';

// ---- 1. Which report? Only known report names are accepted ---------------
$type = $_GET['type'] ?? 'tasks';
if (!is_string($type) || !array_key_exists($type, REPORT_TYPES)) {
    $type = 'tasks';
}
[$reportTitle, $reportIcon, $reportDescription] = REPORT_TYPES[$type];

// ---- 2. Which period? Validate both dates --------------------------------
$presets = report_presets($pdo);
[, $fromDate, $toDate] = $presets['last_30'];          // default: the last 30 days
$errors = [];

$fromInput = report_date_from_query('from');
$toInput   = report_date_from_query('to');

if ($fromInput === false) {
    $errors[] = 'The start date is not a valid date.';
}
if ($toInput === false) {
    $errors[] = 'The end date is not a valid date.';
}
if ($fromInput instanceof DateTime && $toInput instanceof DateTime && $fromInput > $toInput) {
    $errors[] = 'The start date must be on or before the end date.';
}
if (empty($errors)) {
    $fromDate = $fromInput ?? $fromDate;
    $toDate   = $toInput ?? $toDate;
}

// The database range: from the start of the first day to the start of the day
// AFTER the last day, so everything on the end date is included.
$from = $fromDate->format('Y-m-d 00:00:00');
$to   = (clone $toDate)->modify('+1 day')->format('Y-m-d 00:00:00');

$periodLabel = format_date($fromDate->format('Y-m-d')) . ' – ' . format_date($toDate->format('Y-m-d'));
$generatedOn = date('j M Y, g:i a');

// ---- 3. Build the report -------------------------------------------------
$report = build_report($pdo, $type, $from, $to);

// The current choices, used to build links (tabs and quick ranges).
$query = ['type' => $type, 'from' => $fromDate->format('Y-m-d'), 'to' => $toDate->format('Y-m-d')];

function reports_url(array $query, array $changes = []): string
{
    return url('admin/reports.php?' . http_build_query(array_merge($query, $changes)));
}

// Which preset button matches the chosen dates (if any)?
$activePreset = '';
foreach ($presets as $key => [, $presetFrom, $presetTo]) {
    if ($presetFrom->format('Y-m-d') === $query['from'] && $presetTo->format('Y-m-d') === $query['to']) {
        $activePreset = $key;
        break;
    }
}

// Columns shown as coloured labels, and columns of numbers (aligned right).
$badgeColumns = ['Status', 'Category'];

$pageTitle  = 'Reports';
$activePage = 'admin_reports';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Reports</h1>
        <p class="page-subtitle">Generate activity reports for any period.</p>
    </div>
</div>

<nav class="tabs" aria-label="Report type">
    <?php foreach (REPORT_TYPES as $key => [$label, $iconName]): ?>
        <a href="<?= e(reports_url($query, ['type' => $key])) ?>"
           class="tab <?= $type === $key ? 'is-active' : '' ?>" <?= $type === $key ? 'aria-current="page"' : '' ?>>
            <?= icon($iconName, 16) ?> <?= e($label) ?>
        </a>
    <?php endforeach; ?>
</nav>

<form method="get" action="<?= e(url('admin/reports.php')) ?>" class="report-filters">
    <input type="hidden" name="type" value="<?= e($type) ?>">
    <div class="report-dates">
        <div>
            <label class="form-label" for="report-from">From</label>
            <input type="date" id="report-from" name="from" class="form-control" required
                   value="<?= e($query['from']) ?>" min="2000-01-01">
        </div>
        <div>
            <label class="form-label" for="report-to">To</label>
            <input type="date" id="report-to" name="to" class="form-control" required
                   value="<?= e($query['to']) ?>" min="2000-01-01">
        </div>
        <button type="submit" class="btn btn-primary"><?= icon('chart', 18) ?> Generate report</button>
    </div>
    <div class="report-presets" aria-label="Quick date ranges">
        <span class="text-muted">Quick ranges:</span>
        <?php foreach ($presets as $key => [$label, $presetFrom, $presetTo]): ?>
            <a href="<?= e(reports_url($query, ['from' => $presetFrom->format('Y-m-d'), 'to' => $presetTo->format('Y-m-d')])) ?>"
               class="chip <?= $activePreset === $key ? 'is-active' : '' ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
    </div>
</form>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error" role="alert">
        <?= e(implode(' ', $errors)) ?> Showing the last 30 days instead.
    </div>
<?php endif; ?>

<!-- The report itself -->
<article class="report-sheet">
    <header class="report-head">
        <div>
            <p class="report-kicker"><?= e(APP_NAME) ?> · Faculty of Computing</p>
            <h2 class="report-title"><?= icon($reportIcon, 22) ?> <?= e($reportTitle) ?></h2>
            <p class="report-description"><?= e($reportDescription) ?></p>
        </div>
        <dl class="report-meta">
            <div><dt>Period</dt><dd><?= e($periodLabel) ?></dd></div>
            <div><dt>Generated by</dt><dd><?= e($currentUser['full_name']) ?></dd></div>
            <div><dt>Generated on</dt><dd><?= e($generatedOn) ?></dd></div>
        </dl>
    </header>

    <section class="report-summary" aria-label="Summary">
        <?php foreach ($report['summary'] as [$label, $value]): ?>
            <div class="report-stat">
                <span class="report-stat-value"><?= e((string) $value) ?></span>
                <span class="report-stat-label"><?= e($label) ?></span>
            </div>
        <?php endforeach; ?>
    </section>

    <?php foreach ($report['sections'] as $section): ?>
        <section class="report-section">
            <h3 class="report-section-title"><?= e($section['title']) ?></h3>
            <?php if (empty($section['rows'])): ?>
                <p class="panel-empty"><?= e($section['empty']) ?></p>
            <?php else: ?>
                <?php
                // A column holds numbers if its first row holds a number; those columns are aligned right.
                $firstRow = $section['rows'][0];
                ?>
                <div class="table-scroll">
                    <table class="data-table data-table-compact responsive-table report-table">
                        <thead>
                            <tr>
                                <?php foreach ($section['columns'] as $index => $column): ?>
                                    <th scope="col" class="<?= is_int($firstRow[$index]) || is_float($firstRow[$index]) ? 'num' : '' ?>"><?= e($column) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($section['rows'] as $row): ?>
                            <tr>
                                <?php foreach ($row as $index => $cell):
                                    $column    = $section['columns'][$index];
                                    $cellClass = $index === 0 ? 'cell-title' : ((is_int($cell) || is_float($cell)) ? 'num' : '');
                                    // Status and Category values are shown as coloured labels.
                                    $cellHtml  = (in_array($column, $badgeColumns, true) && $index > 0) ? badge((string) $cell) : e((string) $cell);
                                ?>
                                    <td data-label="<?= e($column) ?>" class="<?= $cellClass ?>"><?= $cellHtml ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>

    <?php if (!empty($report['notes'])): ?>
        <footer class="report-notes">
            <strong>Notes</strong>
            <ul>
                <?php foreach ($report['notes'] as $note): ?>
                    <li><?= e($note) ?></li>
                <?php endforeach; ?>
            </ul>
        </footer>
    <?php endif; ?>
</article>

<?php require __DIR__ . '/../includes/footer.php'; ?>
