<?php

declare(strict_types=1);

// Run with: php tests/StudentsTest.php
//
// Runs the Students SQL against an in-memory SQLite database attached as
// "public", so queries on public.students work without a Postgres server.
// Requires the pdo_sqlite extension.

require_once dirname(__DIR__) . '/src/bootstrap.php';

$failures = 0;

function check(bool $condition, string $message): void
{
    global $failures;
    echo ($condition ? 'PASS ' : 'FAIL ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
}

function test_db(): PDO
{
    $db = new PDO('sqlite::memory:', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $db->exec("ATTACH DATABASE ':memory:' AS public");
    $db->exec('CREATE TABLE public.course (course_id INTEGER PRIMARY KEY, course TEXT)');
    $db->exec('CREATE TABLE public.students (
        id INTEGER PRIMARY KEY, first_name TEXT, last_name TEXT, email TEXT, phone TEXT,
        address TEXT, city TEXT, state TEXT, zip TEXT, course_id INTEGER,
        training_goal TEXT, status TEXT, created_at TEXT)');
    $db->exec("INSERT INTO public.course VALUES (1, 'Private Pilot'), (2, 'Instrument Rating')");
    $db->exec("INSERT INTO public.students VALUES
        (1, 'Ava', 'Lee', 'ava@example.test', '555-0100', '1 Main St', 'Denver', 'CO', '80202', 1, 'Private Pilot', 'active', '2026-01-01'),
        (2, 'Ben', 'Ortiz', 'ben@example.test', NULL, NULL, NULL, NULL, NULL, 2, NULL, 'on hold', '2026-01-02')");

    return $db;
}

$valid = [
    'first_name' => 'Ava',
    'last_name' => 'Lee-Smith',
    'email' => 'ava.smith@example.test',
    'phone' => '(555) 010-0199',
    'address' => '2 Oak Ave',
    'city' => 'Boulder',
    'state' => 'co',
    'zip' => '80301',
    'course_id' => '2',
    'training_goal' => 'Instrument Rating',
    'status' => 'inactive',
];
$courseIds = ['1', '2'];

// readForm
$read = Students::readForm(['first_name' => '  Ava ', 'email' => ['x'], 'extra' => 'ignored']);
check($read['first_name'] === 'Ava', 'readForm trims values');
check($read['email'] === '', 'readForm turns non-string values into empty strings');
check(array_keys($read) === Students::FORM_FIELDS, 'readForm returns exactly the form fields');

// validate
check(Students::validate($valid, $courseIds) === [], 'a complete form is valid');
check(Students::validate(['first_name' => '', 'last_name' => ''] + $valid, $courseIds) === ['First name is required.', 'Last name is required.'], 'names are required');
check(Students::validate(['email' => 'not-an-email'] + $valid, $courseIds) === ['A valid email address is required.'], 'email must be valid');
check(Students::validate(['phone' => 'call me'] + $valid, $courseIds) === ['Please enter a valid phone number.'], 'phone must look like a phone number');
check(Students::validate(['phone' => '', 'address' => '', 'city' => '', 'state' => '', 'zip' => '', 'training_goal' => ''] + $valid, $courseIds) === [], 'optional fields may be empty');
check(Students::validate(['state' => 'Colorado'] + $valid, $courseIds) === ['State must be a two-letter abbreviation.'], 'state must be two letters');
check(Students::validate(['zip' => '8030'] + $valid, $courseIds) === ['Please enter a valid ZIP code.'], 'ZIP must be valid');
check(Students::validate(['zip' => '80301-1234'] + $valid, $courseIds) === [], 'ZIP+4 is accepted');
check(Students::validate(['course_id' => ''] + $valid, $courseIds) === ['Please select a course.'], 'course is required');
check(Students::validate(['course_id' => '9'] + $valid, $courseIds) === ['Please select a valid course.'], 'course must exist');
check(Students::validate(['course_id' => '9'] + $valid, null) === [], 'course list check is skipped when courses could not be loaded');
check(Students::validate(['training_goal' => str_repeat('x', 101)] + $valid, $courseIds) === ['Training goal must be 100 characters or fewer.'], 'training goal length is limited');
check(Students::validate(['status' => 'deleted'] + $valid, $courseIds) === ['Please select a valid status.'], 'status must be an allowed value');
check(Students::validate(['status' => 'on hold'] + $valid, $courseIds, 'on hold') === [], 'a student\'s existing status stays valid');
check(Students::statusOptions('on hold') === ['active', 'inactive', 'on hold'], 'status options keep the current status');
check(Students::statusOptions('active') === ['active', 'inactive'], 'status options are not duplicated');

// find / formValues / courseOptions
$db = test_db();
$ava = Students::find($db, 1);
check($ava !== null && $ava['email'] === 'ava@example.test', 'find loads a student');
check(Students::find($db, 99) === null, 'find returns null for a missing student');
$ben = Students::formValues(Students::find($db, 2));
check($ben['phone'] === '' && $ben['course_id'] === '2' && $ben['status'] === 'on hold', 'formValues turns NULLs into empty strings');
check(array_column(Students::courseOptions($db), 'course') === ['Private Pilot', 'Instrument Rating'], 'courseOptions lists courses in order');

// update
check(Students::update($db, 1, $valid), 'update saves the student');
$saved = Students::find($db, 1);
check($saved['last_name'] === 'Lee-Smith' && $saved['email'] === 'ava.smith@example.test', 'update changes name and email');
check($saved['state'] === 'CO', 'update stores the state in upper case');
check((int) $saved['course_id'] === 2 && $saved['status'] === 'inactive', 'update changes course and status');
check(Students::find($db, 2)['first_name'] === 'Ben', 'update leaves other students alone');

check(Students::update($db, 1, ['phone' => '', 'training_goal' => ''] + $valid), 'update accepts empty optional fields');
$cleared = Students::find($db, 1);
check($cleared['phone'] === null && $cleared['training_goal'] === null, 'empty optional fields are stored as NULL');
check(Students::update($db, 1, $valid), 'saving unchanged values still succeeds');
check(!Students::update($db, 99, $valid), 'update reports a missing student');

// Edit form view
$studentId = 2;
$fields = $ben;
$errors = ['Please enter a valid ZIP code.'];
$courseOptions = Students::courseOptions($db);
$courseOptionsError = null;
$statusOptions = Students::statusOptions('on hold');
$csrfToken = 'token<&>';
ob_start();
require dirname(__DIR__) . '/views/edit-student.php';
$html = ob_get_clean();
check(str_contains($html, 'action="/students/edit"'), 'edit form posts to /students/edit');
check(str_contains($html, 'name="student_id" value="2"'), 'edit form carries the student ID');
check(str_contains($html, 'value="token&lt;&amp;&gt;"'), 'edit form escapes the CSRF token');
check(str_contains($html, 'value="Ben"'), 'edit form is filled with saved values');
check((bool) preg_match('/value="2"\s+selected/', $html), 'the saved course is selected');
check((bool) preg_match('/value="on hold"\s+selected/', $html), 'the saved status is selected');
check(str_contains($html, 'Please enter a valid ZIP code.'), 'edit form shows errors');
check(str_contains($html, 'href="/students/profile?id=2"'), 'edit form links back to the profile');

// Profile shows the Edit Student link and the saved confirmation
$student = Students::find($db, 1) + ['created_at' => '2026-01-01'];
$error = null;
$appointmentsError = null;
$recentLessons = [];
$upcomingAppointments = [];
$notice = 'Student information updated.';
$dismissAppointmentToken = 'x';
ob_start();
require dirname(__DIR__) . '/views/student-profile.php';
$html = ob_get_clean();
check(str_contains($html, 'href="/students/edit?id=1"'), 'profile links to Edit Student');
check(str_contains($html, 'Student information updated.'), 'profile shows the saved confirmation');
check(str_contains($html, 'ava.smith@example.test'), 'profile shows the updated information');

echo PHP_EOL . ($failures === 0 ? 'All tests passed.' : "$failures test(s) failed.") . PHP_EOL;
exit($failures === 0 ? 0 : 1);
