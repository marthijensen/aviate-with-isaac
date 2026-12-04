<?php

declare(strict_types=1);

/**
 * Instructor notes about a lesson, stored in the existing student_notes table.
 *
 * A lesson note is a student_notes row whose course_topic_id points at the checklist item.
 * Rows with no course_topic_id are general student notes and are never touched here.
 */
final class ProgressNote
{
    public const MAX_LENGTH = 2000;

    /**
     * Returns the cleaned note, or null when it is empty (which clears the saved note).
     *
     * @throws InvalidArgumentException when the note is not text, has invalid characters or is too long
     */
    public static function clean(mixed $value): ?string
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException('The note must be text.');
        }

        // One kind of line break, and no control characters other than newline and tab.
        $note = str_replace(["\r\n", "\r"], "\n", $value);
        $note = preg_replace('/[^\P{Cc}\n\t]/u', '', $note);

        if ($note === null) {
            throw new InvalidArgumentException('The note contains invalid characters.');
        }

        $note = trim($note);

        if ($note === '') {
            return null;
        }

        $length = function_exists('mb_strlen') ? mb_strlen($note, 'UTF-8') : strlen($note);

        if ($length > self::MAX_LENGTH) {
            throw new InvalidArgumentException(
                'The note is too long (maximum ' . self::MAX_LENGTH . ' characters).'
            );
        }

        return $note;
    }

    /**
     * Saves (or clears, when $note is null) the student's note for a checklist item.
     * An existing note is edited in place; otherwise a new row is created. Clearing a note
     * stores an empty text, so no delete permission is needed. Uses the connection it is
     * given, so the caller controls the transaction.
     */
    public static function save(PDO $db, int $studentId, int $topicId, ?string $note): void
    {
        $text = $note ?? '';

        $update = $db->prepare(
            'UPDATE public.student_notes
            SET note_text = :note, updated_at = now()
            WHERE student_id = :student_id AND course_topic_id = :topic_id'
        );

        $update->execute([
            'note' => $text,
            'student_id' => $studentId,
            'topic_id' => $topicId,
        ]);

        // Edited an existing note, or there was nothing to clear.
        if ($update->rowCount() > 0 || $text === '') {
            return;
        }

        $insert = $db->prepare(
            'INSERT INTO public.student_notes
                (id, student_id, course_topic_id, note_text, created_at, updated_at)
            VALUES
                (gen_random_uuid(), :student_id, :topic_id, :note, now(), now())'
        );

        $insert->execute([
            'student_id' => $studentId,
            'topic_id' => $topicId,
            'note' => $text,
        ]);
    }

    /** The saved note for a student and checklist item, or null when there is none. */
    public static function find(PDO $db, int $studentId, int $topicId): ?string
    {
        $statement = $db->prepare(
            'SELECT note_text
            FROM public.student_notes
            WHERE student_id = :student_id AND course_topic_id = :topic_id
            ORDER BY updated_at DESC
            LIMIT 1'
        );

        $statement->execute(['student_id' => $studentId, 'topic_id' => $topicId]);

        $note = $statement->fetchColumn();
        $note = ($note === false || $note === null) ? '' : trim((string) $note);

        return $note === '' ? null : $note;
    }
}
