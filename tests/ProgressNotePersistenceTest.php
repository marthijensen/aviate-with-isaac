<?php

declare(strict_types=1);

// Run with: php tests/ProgressNotePersistenceTest.php
// Needs the course_topic_id column on student_notes (see docs/add_lesson_notes_to_student_notes.sql)
// and the WRITE_DB_* settings in .env. Everything happens inside a transaction that is rolled
// back, so no note is left behind.

require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__) . '/src/ProgressNote.php';

$failures = 0;
$results = [];

function check(bool $condition, string $message): void
{
    global $failures, $results;
    $results[] = ($condition ? 'PASS ' : 'FAIL ') . $message;
    if (!$condition) {
        $failures++;
    }
}

$db = null;

try {
    $db = WriteDatabase::connect();
    $db->beginTransaction();

    // Any student that has a course with checklist items.
    $pair = $db->query(
        'SELECT s.id AS student_id, ct.topic_id
        FROM public.students s
        JOIN public.course_topics ct ON ct.course_id = s.course_id
        ORDER BY s.id ASC, ct.display_order ASC, ct.topic_id ASC
        LIMIT 1'
    )->fetch();

    if ($pair === false) {
        throw new RuntimeException('No student with checklist items was found. Add a student to a course first.');
    }

    $studentId = (int) $pair['student_id'];
    $topicId = (int) $pair['topic_id'];

    $count = static function () use ($db, $studentId, $topicId): int {
        $statement = $db->prepare(
            'SELECT COUNT(*) FROM public.student_notes
            WHERE student_id = :student_id AND course_topic_id = :topic_id'
        );
        $statement->execute(['student_id' => $studentId, 'topic_id' => $topicId]);

        return (int) $statement->fetchColumn();
    };

    // Start from a clean slate for this lesson (undone by the rollback), and add a general
    // note (no lesson) that the checklist must never touch.
    $statement = $db->prepare(
        'DELETE FROM public.student_notes WHERE student_id = :student_id AND course_topic_id = :topic_id'
    );
    $statement->execute(['student_id' => $studentId, 'topic_id' => $topicId]);

    $statement = $db->prepare(
        'INSERT INTO public.student_notes (id, student_id, note_text, created_at, updated_at)
        VALUES (gen_random_uuid(), :student_id, :note, now(), now())'
    );
    $statement->execute(['student_id' => $studentId, 'note' => 'General note, not about a lesson.']);

    check(ProgressNote::find($db, $studentId, $topicId) === null, 'no lesson note exists before saving');

    // Save a first note: linked to the student and to the lesson.
    ProgressNote::save($db, $studentId, $topicId, 'First note: good approach, work on flare.');
    check(ProgressNote::find($db, $studentId, $topicId) === 'First note: good approach, work on flare.', 'a saved note can be read back');
    check($count() === 1, 'saving created exactly one note for this student and lesson');

    // Edit the note: the same row is updated, not duplicated.
    ProgressNote::save($db, $studentId, $topicId, "Edited note\nsecond line");
    check(ProgressNote::find($db, $studentId, $topicId) === "Edited note\nsecond line", 'an edited note replaces the old one');
    check($count() === 1, 'editing did not create a second note');

    // Clearing the note.
    ProgressNote::save($db, $studentId, $topicId, null);
    check(ProgressNote::find($db, $studentId, $topicId) === null, 'an emptied note is cleared');

    // The general note is untouched.
    $statement = $db->prepare(
        'SELECT note_text FROM public.student_notes WHERE student_id = :student_id AND course_topic_id IS NULL'
    );
    $statement->execute(['student_id' => $studentId]);
    check(in_array('General note, not about a lesson.', $statement->fetchAll(PDO::FETCH_COLUMN), true), 'general student notes are left alone');

    $db->rollBack();
    $results[] = 'Transaction rolled back. No test note was saved.';
} catch (Throwable $exception) {
    if ($db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }

    fwrite(STDERR, 'Persistence test failed: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}

echo implode(PHP_EOL, $results) . PHP_EOL;
echo PHP_EOL . ($failures === 0 ? 'All tests passed.' : "{$failures} test(s) failed.") . PHP_EOL;
exit($failures === 0 ? 0 : 1);
