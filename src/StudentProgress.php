<?php

declare(strict_types=1);

require_once __DIR__ . '/ProgressNote.php';

/** Student checklist routes, isolated from scheduling and other app features. */
function progress_id($value): ?int
{
    if (!is_string($value) || !ctype_digit($value)) {
        return null;
    }
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? null : $id;
}

function progress_writes_enabled(): bool
{
    return Env::get('AVIATE_LOCAL_WRITES', '0') === '1'
        && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
}

function progress_json(int $status, array $body): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($body);
}

/**
 * Saves (or clears) an instructor note about one lesson for one student.
 * The note is stored in student_notes with the lesson's course_topic_id.
 */
function save_progress_note(?int $studentId, ?int $topicId, mixed $rawNote): void
{
    if ($studentId === null || $topicId === null) {
        progress_json(422, ['success' => false, 'error' => 'Invalid student or topic.']);
        return;
    }

    try {
        $note = ProgressNote::clean($rawNote);
    } catch (InvalidArgumentException $exception) {
        progress_json(422, ['success' => false, 'error' => $exception->getMessage()]);
        return;
    }

    $db = null;

    try {
        $db = WriteDatabase::connect();

        // Both the student and the lesson must exist.
        $statement = $db->prepare(
            'SELECT 1
             FROM public.students s
             CROSS JOIN public.course_topics t
             WHERE s.id = :student_id AND t.topic_id = :topic_id'
        );
        $statement->execute(['student_id' => $studentId, 'topic_id' => $topicId]);

        if ($statement->fetchColumn() === false) {
            progress_json(422, ['success' => false, 'error' => 'Student or topic not found.']);
            return;
        }

        $db->beginTransaction();
        ProgressNote::save($db, $studentId, $topicId, $note);
        $db->commit();

        progress_json(200, ['success' => true, 'note' => $note ?? '']);
    } catch (Throwable $exception) {
        if ($db instanceof PDO && $db->inTransaction()) {
            $db->rollBack();
        }

        error_log('Save progress note failed: ' . $exception->getMessage());
        progress_json(500, ['success' => false, 'error' => 'Note could not be saved. Please try again.']);
    }
}

function register_student_progress_routes(Router $router): void
{
    $router->get('/students/progress', static function (): void {
        $studentId = progress_id($_GET['id'] ?? $_GET['student_id'] ?? null);
        $student = null;
        $topics = [];
        $progress = [];
        $notes = [];
        $notesAvailable = false;
        $error = null;
        $canWrite = progress_writes_enabled();
        $token = '';

        if ($studentId === null) {
            http_response_code(400);
            $error = 'A valid student ID is required.';
        } else {
            try {
                $db = ReadOnlyDatabase::connect();
                $statement = $db->prepare(
                    'SELECT id, first_name, last_name, training_goal
                     FROM public.students WHERE id = :student_id'
                );
                $statement->execute(['student_id' => $studentId]);
                $student = $statement->fetch() ?: null;

                if ($student === null) {
                    http_response_code(404);
                    $error = 'Student not found.';
                } else {
                    $statement = $db->prepare(
                        'SELECT topic_id, topic, subtopic, display_order
                         FROM public.course_topics
                         ORDER BY display_order ASC, topic_id ASC'
                    );
                    $statement->execute();
                    $topics = $statement->fetchAll();

                    $statement = $db->prepare(
                        'SELECT p.student_id, p.course_topic_id,
                                CASE WHEN p.is_completed THEN 1 ELSE 0 END AS is_completed
                         FROM public.student_progress p
                         JOIN public.course_topics t ON t.topic_id = p.course_topic_id
                         WHERE p.student_id = :student_id'
                    );
                    $statement->execute([
                        'student_id' => $studentId,
                    ]);
                    $progress = $statement->fetchAll();

                    // Lesson notes: student_notes rows that point at a lesson (course_topic_id).
                    // General student notes have no lesson and are skipped. If the
                    // course_topic_id column has not been added yet, notes are unavailable.
                    try {
                        $statement = $db->prepare(
                            'SELECT course_topic_id, note_text
                             FROM public.student_notes
                             WHERE student_id = :student_id AND course_topic_id IS NOT NULL
                             ORDER BY updated_at ASC'
                        );
                        $statement->execute(['student_id' => $studentId]);

                        // Oldest first, so the most recently edited note wins.
                        foreach ($statement->fetchAll() as $row) {
                            $itemId = (int) $row['course_topic_id'];
                            $note = trim((string) ($row['note_text'] ?? ''));

                            if ($note !== '') {
                                $notes[$itemId] = $note;
                            } else {
                                unset($notes[$itemId]);
                            }
                        }

                        $notesAvailable = true;
                    } catch (Throwable $exception) {
                        error_log('Student progress notes unavailable: ' . $exception->getMessage());
                    }
                }
            } catch (Throwable $exception) {
                error_log('Student progress read failed: ' . $exception->getMessage());
                http_response_code(503);
                $error = 'Student progress is currently unavailable. Please try again later.';
                $topics = [];
                $progress = [];
                $notes = [];
                $notesAvailable = false;
            }
        }

        if ($error === null && $canWrite) {
            if (session_status() !== PHP_SESSION_ACTIVE) {
                session_start();
            }
            if (empty($_SESSION['student_progress_csrf'])) {
                $_SESSION['student_progress_csrf'] = bin2hex(random_bytes(32));
            }
            $token = $_SESSION['student_progress_csrf'];
        }

        render('student-progress', [
            'title' => 'Student Progress Checklist',
            'selectedStudentId' => $studentId ?? 0,
            'selectedStudent' => $student,
            'progress' => $progress,
            'topics' => $topics,
            'notes' => $notes,
            'notesAvailable' => $notesAvailable,
            'error' => $error,
            'canWrite' => $canWrite && $error === null,
            'csrfToken' => $token,
        ]);
    });

    $router->post('/students/student-progress', static function (): void {
        if (!progress_writes_enabled()) {
            progress_json(403, ['success' => false, 'error' => 'Progress updates are disabled in this environment.']);
            return;
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $submitted = $_POST['csrf_token'] ?? null;
        $expected = $_SESSION['student_progress_csrf'] ?? null;
        if (!is_string($submitted) || !is_string($expected) || $expected === ''
            || !hash_equals($expected, $submitted)) {
            progress_json(403, ['success' => false, 'error' => 'Invalid form token. Refresh the page and try again.']);
            return;
        }

        $studentId = progress_id($_POST['student_id'] ?? null);
        $topicId = progress_id($_POST['topic_id'] ?? null);

        // A note request has a `note` field and no `is_completed` field.
        if (array_key_exists('note', $_POST) && !array_key_exists('is_completed', $_POST)) {
            save_progress_note($studentId, $topicId, $_POST['note']);
            return;
        }

        $completed = $_POST['is_completed'] ?? null;
        if ($studentId === null || $topicId === null || !in_array($completed, ['0', '1'], true)) {
            progress_json(422, ['success' => false, 'error' => 'Invalid student, topic or completion status.']);
            return;
        }

        try {
            $db = WriteDatabase::connect();
            // Any existing topic is valid for any existing student.
            // Keep progress separate by student and topic; missing IDs insert zero rows.
            $statement = $db->prepare(
                'INSERT INTO public.student_progress (student_id, course_topic_id, is_completed, completed_at)
                 SELECT s.id, t.topic_id, CAST(:completed AS boolean),
                        CASE WHEN CAST(:timestamp_flag AS boolean) THEN CURRENT_TIMESTAMP ELSE NULL END
                 FROM public.students s
                 CROSS JOIN public.course_topics t
                 WHERE s.id = :student_id AND t.topic_id = :topic_id
                 ON CONFLICT (student_id, course_topic_id)
                 DO UPDATE SET is_completed = EXCLUDED.is_completed,
                               completed_at = EXCLUDED.completed_at'
            );
            $flag = $completed === '1' ? 'true' : 'false';
            $statement->execute([
                'student_id' => $studentId,
                'topic_id' => $topicId,
                'completed' => $flag,
                'timestamp_flag' => $flag,
            ]);
            if ($statement->rowCount() !== 1) {
                progress_json(422, ['success' => false, 'error' => 'Student or topic not found.']);
                return;
            }
            progress_json(200, ['success' => true]);
        } catch (Throwable $exception) {
            error_log('Toggle progress failed: ' . $exception->getMessage());
            progress_json(500, ['success' => false, 'error' => 'Progress could not be saved. Please try again.']);
        }
    });
}
