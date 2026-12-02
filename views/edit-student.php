<?php
/**
 * Edit Student Information form.
 *
 * @var int $studentId
 * @var array<string, string> $fields
 * @var list<string> $errors
 * @var list<array{course_id: int|string, course: string}> $courseOptions
 * @var string|null $courseOptionsError
 * @var list<string> $statusOptions
 * @var string $csrfToken
 */
$profileHref = '/students/profile?id=' . $studentId;
?>
<h1>Edit Student</h1>

<p class="lead">
    Update this student's contact and training information.
</p>

<p>
    <a href="<?= e($profileHref) ?>">← Back to Student Profile</a>
</p>

<section class="fields-grid">
    <article class="field-card">

        <?php if ($courseOptionsError !== null): ?>
            <p class="action-note" role="alert"><?= e($courseOptionsError) ?></p>
        <?php elseif ($courseOptions === []): ?>
            <p class="action-note">No courses are available.</p>
        <?php endif; ?>

        <?php if ($errors !== []): ?>
            <div class="action-note" role="alert">
                <?php foreach ($errors as $message): ?>
                    <p><?= e($message) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="post" action="/students/edit">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="student_id" value="<?= e((string) $studentId) ?>">

            <h2>Student Information</h2>

            <div class="field-grid">
                <label for="first_name">
                    First Name *
                    <input class="field-input" id="first_name" name="first_name" required
                           value="<?= e($fields['first_name'] ?? '') ?>">
                </label>

                <label for="last_name">
                    Last Name *
                    <input class="field-input" id="last_name" name="last_name" required
                           value="<?= e($fields['last_name'] ?? '') ?>">
                </label>

                <label for="email">
                    Email *
                    <input class="field-input" id="email" name="email" type="email" required
                           value="<?= e($fields['email'] ?? '') ?>">
                </label>

                <label for="phone">
                    Phone
                    <input class="field-input" id="phone" name="phone" type="tel"
                           value="<?= e($fields['phone'] ?? '') ?>">
                </label>
            </div>

            <h2>Training</h2>

            <div class="field-grid">
                <label for="course_id">
                    Course *
                    <select class="field-input" id="course_id" name="course_id" required
                        <?= ($courseOptionsError !== null || $courseOptions === []) ? 'disabled' : '' ?>>
                        <option value="">Select a course</option>
                        <?php foreach ($courseOptions as $course): ?>
                            <option value="<?= e((string) $course['course_id']) ?>"
                                <?= ($fields['course_id'] ?? '') === (string) $course['course_id'] ? 'selected' : '' ?>>
                                <?= e((string) $course['course']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label for="status">
                    Status *
                    <select class="field-input" id="status" name="status" required>
                        <?php foreach ($statusOptions as $status): ?>
                            <option value="<?= e($status) ?>"
                                <?= ($fields['status'] ?? '') === $status ? 'selected' : '' ?>>
                                <?= e(ucfirst($status)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label class="span-2" for="training_goal">
                    Training Goal
                    <input class="field-input" id="training_goal" name="training_goal"
                           list="training-goals" maxlength="100"
                           placeholder="Choose or type a goal"
                           value="<?= e($fields['training_goal'] ?? '') ?>">
                    <datalist id="training-goals">
                        <?php foreach (Students::TRAINING_GOALS as $goal): ?>
                            <option value="<?= e($goal) ?>">
                        <?php endforeach; ?>
                    </datalist>
                </label>
            </div>

            <h2>Address (Optional)</h2>

            <div class="field-grid">
                <label class="span-2" for="address">
                    Street Address
                    <input class="field-input" id="address" name="address"
                           value="<?= e($fields['address'] ?? '') ?>">
                </label>

                <label for="city">
                    City
                    <input class="field-input" id="city" name="city"
                           value="<?= e($fields['city'] ?? '') ?>">
                </label>

                <label for="state">
                    State
                    <input class="field-input" id="state" name="state" maxlength="2"
                           value="<?= e($fields['state'] ?? '') ?>">
                </label>

                <label for="zip">
                    ZIP Code
                    <input class="field-input" id="zip" name="zip" maxlength="10"
                           value="<?= e($fields['zip'] ?? '') ?>">
                </label>

                <div class="span-2 actions">
                    <button type="submit">Save Changes</button>
                    <a href="<?= e($profileHref) ?>">Cancel</a>
                </div>
            </div>
        </form>

    </article>
</section>
