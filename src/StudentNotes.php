<?php

declare(strict_types=1);

class StudentNotes
{
    // Retrieve all notes for a specific student.
    // Newest notes appear first.
    public static function getByStudent(int $studentId): array
    {
        $db = ReadOnlyDatabase::connect();

        $stmt = $db->prepare(
            'SELECT id, student_id, note_text, created_at, updated_at
             FROM public.student_notes
             WHERE student_id = :student_id
             AND course_topic_id IS NULL
             ORDER BY created_at DESC, id DESC'
        );

        $stmt->execute([
            'student_id' => $studentId
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Add a new instructor note.
    public static function add(
        int $studentId,
        string $noteText
    ): void {
        $noteText = self::validateNote($noteText);

        $db = WriteDatabase::connect();

        $stmt = $db->prepare(
            'INSERT INTO public.student_notes
             (student_id, note_text, course_topic_id)
             VALUES (:student_id, :note_text, NULL)'
        );

        $stmt->execute([
            'student_id' => $studentId,
            'note_text' => $noteText
        ]);

        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException(
                'Instructor note could not be created.'
            );
        }
    }

    // Update an existing instructor note.
    public static function update(
        string $noteId,
        int $studentId,
        string $noteText
    ): bool {
        $noteText = self::validateNote($noteText);

        $db = WriteDatabase::connect();

        $stmt = $db->prepare(
            'UPDATE public.student_notes
             SET note_text = :note_text,
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = :id
             AND student_id = :student_id
             AND course_topic_id IS NULL'
        );

        $stmt->execute([
            'note_text' => $noteText,
            'id' => $noteId,
            'student_id' => $studentId
        ]);

        return $stmt->rowCount() === 1;
    }

    // Delete an individual instructor note.
    public static function delete(
        string $noteId,
        int $studentId
    ): bool {
        $db = WriteDatabase::connect();

        $stmt = $db->prepare(
            'DELETE FROM public.student_notes
             WHERE id = :id
             AND student_id = :student_id
             AND course_topic_id IS NULL'
        );

        $stmt->execute([
            'id' => $noteId,
            'student_id' => $studentId
        ]);

        return $stmt->rowCount() === 1;
    }

    // Validate note content before saving.
    private static function validateNote(
        string $noteText
    ): string {
        $noteText = trim($noteText);

        if ($noteText === '') {
            throw new InvalidArgumentException(
                'Instructor note cannot be empty.'
            );
        }

        if (preg_match('//u', $noteText) !== 1) {
            throw new InvalidArgumentException(
                'Instructor note contains invalid text.'
            );
        }

        if (preg_match('/^\s*$/u', $noteText) === 1) {
            throw new InvalidArgumentException(
                'Instructor note cannot be empty.'
            );
        }

        if (preg_match_all('/./us', $noteText) > 4000) {
            throw new InvalidArgumentException(
                'Instructor note cannot exceed 4000 characters.'
            );
        }

        return $noteText;
    }
}
