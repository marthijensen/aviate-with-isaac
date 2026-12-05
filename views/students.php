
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

                <ul class="rows">

                    <?php foreach ($group as $student): ?>

                        <?php
                        $fullName = trim(
                            ($student['first_name'] ?? '') . ' ' .
                            ($student['last_name'] ?? '')
                        );

                        $studentId = (string) ($student['id'] ?? '');
                        $status = (string) ($student['status'] ?? '');
                        ?>

                        <li>
                            <span>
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
                            </span>
                        </li>

                    <?php endforeach; ?>

                </ul>

            <?php endif; ?>

        </article>

    <?php endforeach; ?>

</section>
