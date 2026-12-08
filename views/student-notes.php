<?php
$studentNotes = $studentNotes ?? [];
$studentNotesError = $studentNotesError ?? null;
$studentNotesToken = $studentNotesToken ?? '';
?>

<article class="field-card instructor-notes" style="grid-column: 1 / -1;">

    <h2>Instructor Notes</h2>

        <?php if ($studentNotesError !== null): ?>

            <p><?= e($studentNotesError) ?></p>

        <?php elseif ($studentNotesToken === ''): ?>

            <p>Instructor notes are currently unavailable.</p>

        <?php else: ?>

        <!-- ADD NEW NOTE -->

        <form method="post"
              action="/students/notes/add"
              class="note-form">

            <input type="hidden"
                   name="student_id"
                   value="<?= e((string) $student['id']) ?>">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e($studentNotesToken) ?>">

            <label for="new-note">New Note</label>

            <textarea
                id="new-note"
                name="note_text"
                rows="3"
                maxlength="4000"
                placeholder="Enter an instructor note..."
                required></textarea>

            <div class="actions">
                <button type="submit" class="note-button">
                    Add Note
                </button>
            </div>

        </form>

        <!-- DISPLAY EXISTING NOTES -->

        <div class="student-notes-list">

            <?php if ($studentNotes === []): ?>

                <p class="notes-empty">
                    No instructor notes yet.
                </p>

            <?php else: ?>

                <?php foreach ($studentNotes as $note): ?>

                    <div class="student-note">

                        <!-- NOTE CREATION DATE -->

                        <div class="note-date">
                            <?= e(
                                (new DateTimeImmutable(
                                    (string) $note['created_at']
                                ))
                                ->setTimezone(app_timezone())
                                ->format('M j, Y - g:i A')
                            ) ?>
                        </div>

                        <!-- NOTE CONTENT -->

                        <p class="note-text"><?= e(
                            (string) $note['note_text']
                        ) ?></p>

                        <!-- EDIT NOTE -->

                        <details class="note-edit">

                            <summary>Edit</summary>

                            <form method="post"
                                  action="/students/notes/edit"
                                  class="note-form">

                                <input type="hidden"
                                       name="student_id"
                                       value="<?= e((string) $student['id']) ?>">

                                <input type="hidden"
                                       name="note_id"
                                       value="<?= e((string) $note['id']) ?>">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= e($studentNotesToken) ?>">

                                <textarea
                                    name="note_text"
                                    aria-label="Edit instructor note"
                                    rows="3"
                                    maxlength="4000"
                                    required><?= e(
                                        (string) $note['note_text']
                                    ) ?></textarea>

                                <div class="actions">

                                    <button type="submit"
                                            class="note-button">
                                        Save Changes
                                    </button>

                                </div>

                            </form>

                        </details>

                        <!-- DELETE NOTE -->

                        <form method="post"
                              action="/students/notes/delete"
                              class="note-delete-form"
                              onsubmit="return confirm('Are you sure you want to delete this note?');">

                            <input type="hidden"
                                   name="student_id"
                                   value="<?= e((string) $student['id']) ?>">

                            <input type="hidden"
                                   name="note_id"
                                   value="<?= e((string) $note['id']) ?>">

                            <input type="hidden"
                                   name="csrf_token"
                                   value="<?= e($studentNotesToken) ?>">

                            <button type="submit"
                                    class="note-delete-button">
                                Delete
                            </button>

                        </form>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>

    <?php endif; ?>

</article>
