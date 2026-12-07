<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    exit("Run this test from the terminal.\n");
}

if (Env::get('AVIATE_LOCAL_WRITES', '0') !== '1') {
    exit("Local database writes must be enabled.\n");
}

if (
    $argc !== 3
    || !ctype_digit($argv[1])
    || !ctype_digit($argv[2])
    || (int) $argv[1] < 1
    || (int) $argv[2] < 1
    || $argv[1] === $argv[2]
    || (int) $argv[1] === (int) $argv[2]
) {
    exit(
        "Usage: php tests/StudentNotesTest.php "
        . "STUDENT_A_ID STUDENT_B_ID\n"
    );
}

$studentA = (int) $argv[1];
$studentB = (int) $argv[2];

$prefix = 'Automated test ' . bin2hex(random_bytes(8));
$failed = false;
$lessonNoteId = null;

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }

    echo "PASS: " . $message . PHP_EOL;
}

try {
    $db = ReadOnlyDatabase::connect();

    $stmt = $db->prepare(
        'SELECT id FROM public.students
         WHERE id IN (:student_a, :student_b)'
    );

    $stmt->execute([
        'student_a' => $studentA,
        'student_b' => $studentB
    ]);

    check(
        count($stmt->fetchAll()) === 2,
        'Both test students exist'
    );

    // TEST 1: Add notes.

    $textA = $prefix . ' - Student A';
    $textB = $prefix . ' - Student B';

    StudentNotes::add($studentA, $textA);
    StudentNotes::add($studentB, $textB);

    $notesA = StudentNotes::getByStudent($studentA);
    $notesB = StudentNotes::getByStudent($studentB);

    $noteA = null;
    $noteB = null;

    foreach ($notesA as $note) {
        if ($note['note_text'] === $textA) {
            $noteA = $note;
            break;
        }
    }

    foreach ($notesB as $note) {
        if ($note['note_text'] === $textB) {
            $noteB = $note;
            break;
        }
    }

    check($noteA !== null, 'Student A note saved');
    check($noteB !== null, 'Student B note saved');

    $noteIdA = (string) $noteA['id'];
    $noteIdB = (string) $noteB['id'];

    // TEST 2: Creation dates.

    check(
        !empty($noteA['created_at']),
        'Creation date exists'
    );

    // TEST 3: Student isolation.

    check(
        !in_array(
            $noteIdA,
            array_column($notesB, 'id'),
            true
        ),
        'Student A note is not displayed for Student B'
    );

    check(
        !in_array(
            $noteIdB,
            array_column($notesA, 'id'),
            true
        ),
        'Student B note is not displayed for Student A'
    );

    // TEST 4: Add another note and verify ordering.

    $secondText = $prefix . ' - Second note';

    StudentNotes::add($studentA, $secondText);

    $notesA = StudentNotes::getByStudent($studentA);

    check(
        ($notesA[0]['note_text'] ?? '') === $secondText,
        'Newest note is displayed first'
    );

    // TEST 5: Edit an existing note.

    $updatedText = $prefix . ' - Updated note';

    check(
        StudentNotes::update(
            $noteIdA,
            $studentA,
            $updatedText
        ),
        'Note updated successfully'
    );

    $notesA = StudentNotes::getByStudent($studentA);

    check(
        in_array(
            $updatedText,
            array_column($notesA, 'note_text'),
            true
        ),
        'Updated note retrieved from database'
    );

    // TEST 6: Reject updates for the wrong student.

    check(
        !StudentNotes::update(
            $noteIdA,
            $studentB,
            $prefix . ' - Incorrect student'
        ),
        'Cross-student update rejected'
    );

    // TEST 7: Reject deletion for the wrong student.

    check(
        !StudentNotes::delete($noteIdA, $studentB),
        'Cross-student deletion rejected'
    );

    // TEST 8: Reject blank notes.

    $blankRejected = false;

    try {
        StudentNotes::add($studentA, '   ');
    } catch (InvalidArgumentException $exception) {
        $blankRejected = true;
    }

    check(
        $blankRejected,
        'Blank note rejected'
    );

    // TEST 9: Reject notes exceeding 4000 characters.

    $longRejected = false;

    try {
        StudentNotes::add(
            $studentA,
            $prefix . str_repeat('A', 4001)
        );
    } catch (InvalidArgumentException $exception) {
        $longRejected = true;
    }

    check(
        $longRejected,
        'Note exceeding 4000 characters rejected'
    );

    // TEST 10: Delete a note.

    check(
        StudentNotes::delete($noteIdA, $studentA),
        'Note deleted successfully'
    );

    $notesA = StudentNotes::getByStudent($studentA);

    check(
        !in_array(
            $noteIdA,
            array_column($notesA, 'id'),
            true
        ),
        'Deleted note no longer exists'
    );

    $notesB = StudentNotes::getByStudent($studentB);

    check(
        in_array(
            $textB,
            array_column($notesB, 'note_text'),
            true
        ),
        'Student B note remains unchanged'
    );

    // TEST 11: General notes must not touch checklist-specific notes.
    $writer = WriteDatabase::connect();
    $lessonText = $prefix . ' - Checklist note';
    $insert = $writer->prepare(
        'INSERT INTO public.student_notes (student_id, course_topic_id, note_text)
         SELECT :student_id, t.topic_id, :note_text
         FROM public.course_topics t
         WHERE NOT EXISTS (
             SELECT 1 FROM public.student_notes n
             WHERE n.student_id = :existing_student_id AND n.course_topic_id = t.topic_id
         )
         ORDER BY t.topic_id
         LIMIT 1
         ON CONFLICT (student_id, course_topic_id) WHERE course_topic_id IS NOT NULL
         DO NOTHING
         RETURNING id'
    );
    $insert->execute([
        'student_id' => $studentA,
        'existing_student_id' => $studentA,
        'note_text' => $lessonText,
    ]);
    $insertedId = $insert->fetchColumn();
    check($insertedId !== false, 'Temporary checklist note created (requires an unused topic)');
    $lessonNoteId = (string) $insertedId;

    check(
        !in_array($lessonNoteId, array_column(StudentNotes::getByStudent($studentA), 'id'), true),
        'Checklist note excluded from general notes'
    );
    check(!StudentNotes::update($lessonNoteId, $studentA, $prefix . ' - Wrong edit'), 'Checklist note update rejected');
    check(!StudentNotes::delete($lessonNoteId, $studentA), 'Checklist note deletion rejected');

    $verify = $writer->prepare('SELECT note_text FROM public.student_notes WHERE id = :id');
    $verify->execute(['id' => $lessonNoteId]);
    check($verify->fetchColumn() === $lessonText, 'Checklist note remains unchanged');

} catch (Throwable $exception) {

    $failed = true;

    echo "FAIL: "
        . $exception->getMessage()
        . PHP_EOL;

} finally {

    // Remove the exact temporary checklist note created by this test.
    if ($lessonNoteId !== null) {
        try {
            $delete = WriteDatabase::connect()->prepare(
                'DELETE FROM public.student_notes WHERE id = :id AND student_id = :student_id'
            );
            $delete->execute(['id' => $lessonNoteId, 'student_id' => $studentA]);
        } catch (Throwable $exception) {
            $failed = true;
            echo 'Checklist test cleanup error: ' . $exception->getMessage() . PHP_EOL;
        }
    }

    // Remove only notes created by this test.

    foreach ([$studentA, $studentB] as $studentId) {
        try {
            $notes = StudentNotes::getByStudent($studentId);

            foreach ($notes as $note) {
                if (
                    str_starts_with(
                        (string) $note['note_text'],
                        $prefix
                    )
                ) {
                    if (!StudentNotes::delete(
                        (string) $note['id'],
                        $studentId
                    )) {
                        throw new RuntimeException(
                            'Test note cleanup failed.'
                        );
                    }
                }
            }
        } catch (Throwable $exception) {
            $failed = true;

            echo "Cleanup error: "
                . $exception->getMessage()
                . PHP_EOL;
        }
    }
}

if ($failed) {
    echo "\nStudent Notes tests failed.\n";
    exit(1);
}

echo "\nAll Student Notes tests passed!\n";
exit(0);
