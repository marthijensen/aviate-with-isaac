<?php

declare(strict_types=1);

/**
 * Loading, validating and saving student information (Edit Student Information).
 */
final class Students
{
    /** Form fields, in the order they appear on the Edit Student form. */
    public const FORM_FIELDS = [
        'first_name', 'last_name', 'email', 'phone',
        'address', 'city', 'state', 'zip',
        'course_id', 'training_goal', 'status',
    ];

    /** Statuses an instructor can pick. A student's current status is always kept selectable. */
    public const STATUSES = ['active', 'inactive'];

    /** Suggestions for the training goal field; any text is allowed. */
    public const TRAINING_GOALS = [
        'Private Pilot',
        'Instrument Rating',
        'Commercial Pilot',
        'Certified Flight Instructor',
    ];

    /** @return array<string, string> Trimmed form values; missing or non-string values become ''. */
    public static function readForm(array $source): array
    {
        $fields = [];

        foreach (self::FORM_FIELDS as $name) {
            $value = $source[$name] ?? '';
            $fields[$name] = is_string($value) ? trim($value) : '';
        }

        return $fields;
    }

    /**
     * Converts a database row into form values.
     *
     * @param array<string, mixed> $student
     * @return array<string, string>
     */
    public static function formValues(array $student): array
    {
        $fields = [];

        foreach (self::FORM_FIELDS as $name) {
            $fields[$name] = trim((string) ($student[$name] ?? ''));
        }

        return $fields;
    }

    /**
     * @param array<string, string> $fields
     * @param list<string>|null $courseIds Valid course IDs, or null if courses couldn't be loaded
     * @return list<string> Error messages; empty when the form is valid.
     */
    public static function validate(array $fields, ?array $courseIds, string $currentStatus = ''): array
    {
        $errors = [];

        if ($fields['first_name'] === '') {
            $errors[] = 'First name is required.';
        }

        if ($fields['last_name'] === '') {
            $errors[] = 'Last name is required.';
        }

        if (!filter_var($fields['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'A valid email address is required.';
        }

        if ($fields['phone'] !== '' && !preg_match('/^[0-9+().\-\s]{7,20}$/', $fields['phone'])) {
            $errors[] = 'Please enter a valid phone number.';
        }

        if ($fields['state'] !== '' && !preg_match('/^[A-Za-z]{2}$/', $fields['state'])) {
            $errors[] = 'State must be a two-letter abbreviation.';
        }

        if ($fields['zip'] !== '' && !preg_match('/^\d{5}(-\d{4})?$/', $fields['zip'])) {
            $errors[] = 'Please enter a valid ZIP code.';
        }

        if ($fields['course_id'] === '') {
            $errors[] = 'Please select a course.';
        } elseif ($courseIds !== null && !in_array($fields['course_id'], $courseIds, true)) {
            $errors[] = 'Please select a valid course.';
        }

        if (mb_strlen($fields['training_goal']) > 100) {
            $errors[] = 'Training goal must be 100 characters or fewer.';
        }

        if (!in_array($fields['status'], self::statusOptions($currentStatus), true)) {
            $errors[] = 'Please select a valid status.';
        }

        return $errors;
    }

    /** @return list<string> STATUSES plus the student's current status if it is something else. */
    public static function statusOptions(string $currentStatus): array
    {
        $options = self::STATUSES;
        $currentStatus = trim($currentStatus);

        if ($currentStatus !== '' && !in_array($currentStatus, $options, true)) {
            $options[] = $currentStatus;
        }

        return $options;
    }

    /**
     * Loads one student for editing, or null if they don't exist.
     *
     * @return array<string, mixed>|null
     */
    public static function find(PDO $db, int $id): ?array
    {
        $statement = $db->prepare(
            'SELECT
                id,
                first_name,
                last_name,
                email,
                phone,
                address,
                city,
                state,
                zip,
                course_id,
                training_goal,
                status
            FROM public.students
            WHERE id = :id
            LIMIT 1'
        );

        $statement->execute(['id' => $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /** @return list<array{course_id: int|string, course: string}> Courses for the course selector. */
    public static function courseOptions(PDO $db): array
    {
        return $db->query(
            'SELECT course_id, course
            FROM public.course
            ORDER BY course_id ASC'
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Saves a student's information. Empty optional fields are stored as NULL.
     * Returns false if no row was updated (the student no longer exists).
     *
     * @param array<string, string> $fields Validated form values
     */
    public static function update(PDO $db, int $id, array $fields): bool
    {
        $statement = $db->prepare(
            'UPDATE public.students
            SET first_name = :first_name,
                last_name = :last_name,
                email = :email,
                phone = :phone,
                address = :address,
                city = :city,
                state = :state,
                zip = :zip,
                course_id = :course_id,
                training_goal = :training_goal,
                status = :status
            WHERE id = :id'
        );

        $optional = static fn(string $value): ?string => $value === '' ? null : $value;

        $statement->execute([
            'first_name' => $fields['first_name'],
            'last_name' => $fields['last_name'],
            'email' => $fields['email'],
            'phone' => $optional($fields['phone']),
            'address' => $optional($fields['address']),
            'city' => $optional($fields['city']),
            'state' => $fields['state'] === '' ? null : strtoupper($fields['state']),
            'zip' => $optional($fields['zip']),
            'course_id' => (int) $fields['course_id'],
            'training_goal' => $optional($fields['training_goal']),
            'status' => $fields['status'],
            'id' => $id,
        ]);

        return $statement->rowCount() === 1;
    }
}
