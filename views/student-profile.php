
<h1>Student Profile</h1>

<p class="lead">
    View student information and training details.
</p>

<p>
    <a href="/students">← Back to Students</a>
</p>

<?php if (!empty($notice)): ?>
    <p class="action-note" role="status"><?= e($notice) ?></p>
<?php endif; ?>

<?php if ($error !== null): ?>

    <section class="fields-grid">
        <article class="field-card">
            <p><?= e($error) ?></p>
        </article>
    </section>

<?php elseif ($student !== null): ?>
    <?php $progressSummary = $progressSummary ?? null; ?>

    <section class="fields-grid">
        <article class="field-card">

            <h2>
                <?= e(trim(
                    (string) ($student['first_name'] ?? '')
                    . ' '
                    . (string) ($student['last_name'] ?? '')
                )) ?>
            </h2>

            <ul class="rows">
                <li>
                    <span><strong>Email</strong></span>
                    <span><?= e((string) ($student['email'] ?? 'Not provided')) ?></span>
                </li>
                <li>
                    <span><strong>Phone</strong></span>
                    <span><?= e((string) ($student['phone'] ?? 'Not provided')) ?></span>
                </li>
                <li>
                    <span><strong>Training Goal</strong></span>
                    <span><?= e((string) ($student['training_goal'] ?? 'Not provided')) ?></span>
                </li>
                <li>
                    <span><strong>Status</strong></span>
                    <span><?= e((string) ($student['status'] ?? 'Unknown')) ?></span>
                </li>
            </ul>

                    <?php if (isset($student['id'])): ?>
                <div class="actions">
                    <a href="/students/edit?id=<?= e((string) $student['id']) ?>">Edit Student</a>
                </div>
            <?php endif; ?>

        </article>

        <article class="field-card progress-card">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h2 style="margin: 0;">Progress Tracker</h2>
                <a href="/students/progress?id=<?= e((string) ($student['id'] ?? '')) ?>" style="font-weight: 600; text-decoration: none;">View Full Checklist →</a>
            </div>

            <?php if ($progressSummary === null): ?>
                <p>Progress is currently unavailable.</p>
            <?php else: ?>
            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; border-top: 1px solid #e2e8f0; padding-top: 20px;">
                <div>
                    <div style="font-size: 2rem; font-weight: bold; color: #1a202c;"><?= (int) $progressSummary['percent'] ?>%</div>
                    <div style="font-size: 0.85rem; color: #718096; margin-top: 4px;">Overall progress</div>
                </div>
                <div style="border-left: 1px solid #e2e8f0; padding-left: 20px;">
                    <div style="font-size: 2rem; font-weight: bold; color: #1a202c;"><?= (int) $progressSummary['topicsCompleted'] ?> / <?= (int) $progressSummary['topicsTotal'] ?></div>
                    <div style="font-size: 0.85rem; color: #718096; margin-top: 4px;">Topics complete</div>
                </div>
                <div style="border-left: 1px solid #e2e8f0; padding-left: 20px;">
                    <div style="font-size: 2rem; font-weight: bold; color: #1a202c;"><?= (int) $progressSummary['subtopicsCompleted'] ?> / <?= (int) $progressSummary['subtopicsTotal'] ?></div>
                    <div style="font-size: 0.85rem; color: #718096; margin-top: 4px;">Subtopics complete</div>
                </div>
            </div>
            <?php endif; ?>
        </article>
        <!-- INSTRUCTOR NOTES -->
        <?php require __DIR__ . '/student-notes.php'; ?>

    </section>

<?php endif; ?>


<?php if ($student !== null && $error === null): ?>

<section class="fields-grid" style="margin-top: 22px;">

    <!-- RECENT LESSONS -->
    <article class="field-card">
        <h2>Recent Lessons</h2>

        <?php if ($appointmentsError !== null): ?>

            <p><?= e($appointmentsError) ?></p>

        <?php elseif ($recentLessons === []): ?>

            <p>No recent lessons found.</p>

        <?php else: ?>

            <ul class="rows">
                <?php foreach ($recentLessons as $lesson): ?>
                    <li>
                        <span>
                            <strong>
                                <?= e((string) ($lesson['apointment_date'] ?? 'No date')) ?>
                            </strong>
                            <small>
                                <?= e((string) ($lesson['apointment_type'] ?? 'Lesson')) ?>
                            </small>
                        </span>

                        <span class="when">
                            <?php $statusLabel = Appointments::statusLabel($lesson['status'] ?? null); ?>
                            <?php if ($statusLabel === 'Cancelled'): ?>
                                <em class="warn">Cancelled</em>
                            <?php else: ?>
                                <?= e($statusLabel) ?>
                            <?php endif; ?>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>

        <?php endif; ?>
    </article>

    <!-- UPCOMING APPOINTMENTS -->
    <article class="field-card">
        <h2>Upcoming Appointments</h2>

        <?php if ($appointmentsError !== null): ?>

            <p><?= e($appointmentsError) ?></p>

        <?php elseif ($upcomingAppointments === []): ?>

            <p>No upcoming appointments scheduled.</p>

        <?php else: ?>

            <ul class="rows">
                <?php foreach ($upcomingAppointments as $appointment): ?>
                    <li>
                        <span>
                            <strong>
                                <?= e((string) ($appointment['apointment_type'] ?? 'Lesson')) ?>
                            </strong>
                            <small>
                                <?= e((string) ($appointment['apointment_date'] ?? 'No date')) ?>
                            </small>
                        </span>

                        <span class="when">
                            <?= e((string) ($appointment['start_time'] ?? 'Time TBD')) ?>
                            <?php if (Appointments::statusLabel($appointment['status'] ?? null) === 'Cancelled'): ?>
                                <small><em class="warn">Cancelled</em></small>
                                <?php if (isset($appointment['id'], $dismissAppointmentToken) && $dismissAppointmentToken !== ''): ?>
                                    <form method="post" action="/appointments/dismiss" class="appointment-dismiss-form"
                                          onsubmit="return confirm('Remove this cancelled appointment from the upcoming list? The lesson history will be retained.');">
                                        <input type="hidden" name="appointment_id" value="<?= e((string) $appointment['id']) ?>">
                                        <input type="hidden" name="csrf_token" value="<?= e($dismissAppointmentToken) ?>">
                                        <button type="submit" title="Remove from upcoming appointments; retain history">Delete</button>
                                    </form>
                                <?php endif; ?>
                            <?php elseif (isset($appointment['id'])): ?>
                                <small>
                                    <a href="/appointments/edit?id=<?= e((string) $appointment['id']) ?>">Edit</a>
                                    &middot;
                                    <a href="/appointments/cancel?id=<?= e((string) $appointment['id']) ?>">Cancel</a>
                                </small>
                            <?php endif; ?>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>

        <?php endif; ?>
    </article>

</section>

<?php endif; ?>
