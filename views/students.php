
<?php
$students = $students ?? null;

$activeStudents = [];
$inactiveStudents = [];

foreach ($students ?? [] as $student) {
    if (($student['status'] ?? '') === 'active') {
        $activeStudents[] = $student;
    } else {
        $inactiveStudents[] = $student;
    }
}

$groups = [
    'Active Students' => $activeStudents,
    'Inactive Students' => $inactiveStudents,
];
?>

<h1>Students</h1>

<p class="lead">
    View and manage your flight students.
</p>

<p>
    <a href="/students/add">+ Add Student</a>
</p>

<section class="fields-grid">

    <?php foreach ($groups as $heading => $group): ?>

        <article class="field-card">

            <h2><?= e($heading) ?> (<?= count($group) ?>)</h2>

            <?php if ($students === null): ?>

                <p>Student records could not be loaded.</p>

            <?php elseif ($group === []): ?>

                <p>No <?= strtolower(e($heading)) ?> found.</p>

            <?php else: ?>

<ul class="rows" style="gap: 0.45rem;">

                    <?php foreach ($group as $student): ?>

                        <?php
                        $fullName = trim(
                            ($student['first_name'] ?? '') . ' ' .
                            ($student['last_name'] ?? '')
                        );

                        $studentId = (string) ($student['id'] ?? '');
                        $status = (string) ($student['status'] ?? '');
                        $trainingGoal = trim((string) ($student['training_goal'] ?? ''));
                        $goalLabel = $trainingGoal !== '' ? $trainingGoal : 'No training goal set';
                        $progressPercent = isset($student['progress_percent']) ? (int) $student['progress_percent'] : null;
                        ?>

                        <li style="padding-top: 0.45rem; padding-bottom: 0.45rem;">
                            <span style="line-height: 1.25;">
                                <a href="/students/profile?id=<?= rawurlencode($studentId) ?>"
                                   style="text-decoration: none; color: inherit;">
                                    <strong>
                                        <?= e($fullName !== '' ? $fullName : 'Unnamed Student') ?>
                                    </strong>
                                </a>

                                <?php if (!in_array($status, ['active', 'inactive'], true)): ?>
                                    <small>
                                        (<?= e($status !== '' ? $status : 'Unknown status') ?>)
                                    </small>
                                <?php endif; ?>

                                <small style="display: block; color: #52525b; margin-top: 2px;">
                                    <?= e($goalLabel) ?>
                                </small>
                            </span>

                            <span class="when">
                                <strong><?= $progressPercent === null ? 'Unavailable' : $progressPercent . '%' ?></strong>
                            </span>
                        </li>

                    <?php endforeach; ?>

                </ul>
            <?php endif; ?>

        </article>

    <?php endforeach; ?>

</section>
