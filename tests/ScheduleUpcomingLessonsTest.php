<?php

declare(strict_types=1);

// Run with: php tests/ScheduleUpcomingLessonsTest.php
require_once dirname(__DIR__) . '/src/bootstrap.php';

// Convert PHP warnings (including undefined view variables) to test failures.
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

function schedule_card_check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function schedule_card_render(array $data): string
{
    ob_start();
    try {
        render('schedule', $data);
        return (string) ob_get_contents();
    } finally {
        ob_end_clean();
    }
}

$base = [
    'title' => 'Schedule Lesson',
    'fields' => [],
    'errors' => [],
    'studentOptions' => [['id' => 1, 'first_name' => 'Sample', 'last_name' => 'Student']],
    'studentOptionsError' => null,
    'lessonOptions' => ['Flight'],
    'lessonOptionsError' => null,
    'csrfToken' => 'test-token',
];

$lesson = [
    'id' => '1',
    'student_name' => 'Upcoming Test Student',
    'date' => 'Wed 12/2',
    'time' => '9:30 AM',
    'lesson_type' => 'Flight',
    'can_edit' => true,
];

$html = schedule_card_render($base + ['upcomingLessons' => [$lesson], 'upcomingLessonsError' => null]);
schedule_card_check(str_contains($html, 'Upcoming Lessons') && str_contains($html, 'Upcoming Test Student'), 'Schedule must display upcoming lessons');
schedule_card_check(str_contains($html, 'action="/schedule"'), 'Schedule form action must remain unchanged');
schedule_card_check(str_contains($html, 'href="/appointments/edit?id=1"') && str_contains($html, 'Edit lesson'), 'Scheduled lesson links to its edit page');

$other = array_replace($lesson, ['id' => '8', 'can_edit' => false]);
$invalid = array_replace($lesson, ['id' => 'bad']);
$html = schedule_card_render($base + ['upcomingLessons' => [$lesson, $other, $invalid], 'upcomingLessonsError' => null]);
schedule_card_check(substr_count($html, 'href="/appointments/edit?id=') === 1, 'Only scheduled lessons with valid IDs are linked');

ob_start();
render('dashboard', ['title' => 'Dashboard', 'upcomingLessons' => [$lesson], 'upcomingLessonsError' => null]);
$dashboardHtml = (string) ob_get_clean();
schedule_card_check(str_contains($dashboardHtml, 'Upcoming Test Student') && !str_contains($dashboardHtml, 'href="/appointments/edit?id='), 'Dashboard card stays read-only');

$html = schedule_card_render($base + ['upcomingLessons' => [], 'upcomingLessonsError' => null]);
schedule_card_check(str_contains($html, 'No upcoming lessons scheduled.'), 'Schedule must display the empty state');

$html = schedule_card_render($base + ['upcomingLessons' => [], 'upcomingLessonsError' => 'Database unavailable']);
schedule_card_check(str_contains($html, 'Upcoming lessons are unavailable.'), 'Schedule must display the load error');

$html = schedule_card_render(array_replace($base, [
    'errors' => ['Choose a valid lesson.'],
    'upcomingLessons' => [$lesson],
    'upcomingLessonsError' => null,
]));
schedule_card_check(str_contains($html, 'Choose a valid lesson.') && str_contains($html, 'Upcoming Test Student'), 'Form validation must retain the card');

$html = schedule_card_render(array_replace($base, [
    'title' => 'Edit Lesson',
    'heading' => 'Edit Lesson',
    'formAction' => '/appointments/edit',
    'submitLabel' => 'Save Changes',
    'hiddenFields' => ['appointment_id' => 7],
]));
schedule_card_check(!str_contains($html, 'id="upcoming-lessons-heading"'), 'Edit Lesson must not render the upcoming card');
schedule_card_check(str_contains($html, 'action="/appointments/edit"') && str_contains($html, 'name="appointment_id" value="7"') && str_contains($html, 'Save Changes'), 'Sang’s edit form must retain its action, hidden ID and submit label');

restore_error_handler();
echo "All schedule upcoming lessons checks passed.\n";
