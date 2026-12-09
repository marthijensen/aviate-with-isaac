# Student Profile, Progress Checklist and Lesson Notes

This document describes the student profile page, the training progress checklist it links to, and the instructor notes that can be attached to each lesson on that checklist.

## Overview

| Feature | Page | Purpose |
| --- | --- | --- |
| Student profile | `/students/profile?id=` | One place to see a student's details, training goal, status, recent lessons and upcoming appointments |
| Progress checklist | `/students/progress?id=` | Check off the topics and subtopics a student has completed, with an Overall Progress summary |
| Lesson notes | Same page as the checklist | Add, view and edit an instructor note about a specific lesson for a specific student |

Typical flow: **Students list → View a student → Progress Tracker card → checklist → mark a lesson done → add a note.**

## Student profile

**Route:** `GET /students/profile?id=<student id>` (defined in `src/routes.php`, view in `views/student-profile.php`).

**What the route loads**

- The student's details from `public.students`: `id`, `first_name`, `last_name`, `email`, `phone`, `training_goal`, `status`, `created_at`.
- The student's five most recent past appointments from `public.appointments`.
- The student's upcoming appointments.

**What the page offers**

- The student's name, training goal and status.
- Contact information and a training overview.
- A **Progress Tracker** card with a link to the progress checklist.
- Recent lessons and upcoming appointments, with links to edit or cancel a scheduled lesson and to remove a cancelled one from the upcoming list.
- A confirmation message after a change (`?notice=` values such as `lesson-updated`, `lesson-cancelled`, `lesson-dismissed`, `student-updated`).

**Error handling**

| Situation | Result |
| --- | --- |
| Missing or non-numeric `id` | 400, "A valid student ID is required." |
| Student does not exist | 404, "Student not found." |
| Database unavailable | 503, "Student information is currently unavailable." |
| Appointments cannot be loaded | The profile still shows; the appointments section shows "Appointments could not be loaded." |

The link on the Progress Tracker card must point to the checklist route: `/students/progress?id=<student id>`.

## Progress checklist

**Routes** (in `src/StudentProgress.php`, view in `views/student-progress.php`)

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/students/progress?id=` | Show the checklist for one student |
| POST | `/students/student-progress` | Save a checkbox change or a note |

**What the page shows**

- **Overall Progress** at the top: percentage completed, subtopics complete (for example `12 / 235`), topics complete, and a progress bar. It updates as boxes are ticked.
- Topics, grouped by `course_topics.topic`, each expandable to its subtopics.
- A checkbox per subtopic. Checking creates or updates the student's record in `student_progress` (`is_completed`, `completed_at`).

**Data used**

| Table | Columns used |
| --- | --- |
| `course_topics` | `topic_id`, `topic`, `subtopic`, `display_order`, `course_id` |
| `student_progress` | `student_id`, `course_topic_id`, `is_completed`, `completed_at` |

## Lesson notes

### What they are

An instructor can attach one note to a lesson (a checklist subtopic) for a student, for example "Good crosswind landings, work on the flare." Notes are shown under the lesson on the checklist page.

### How to use them

1. Open a student's checklist.
2. Tick a lesson as completed. A note box opens under it. (You can also click **Add note** on any lesson at any time.)
3. Type the note and click **Save note**. The note appears under the lesson.
4. To change it, click **Edit note**, change the text and save again.
5. To remove a note, edit it, delete all the text and save. An empty note clears it.

Notes are plain text up to 2000 characters. Line breaks are kept. Characters such as `<` and `&` are shown as typed, not interpreted as formatting.

### How they are stored

Notes use the existing `student_notes` table, with one added column that ties a note to a lesson.

| Column | Meaning |
| --- | --- |
| `id` | Row key (uuid) |
| `student_id` | The student the note is about |
| `note_text` | The note |
| `created_at` / `updated_at` | When the note was created / last edited |
| `course_topic_id` | **Added for this feature.** The lesson (`course_topics.topic_id`) the note is about. Empty for general student notes. |

- A lesson note is a row with both `student_id` and `course_topic_id` set, so it is connected to one student and one lesson.
- There is at most one note per student per lesson. Editing updates the same row and refreshes `updated_at`.
- Rows without a `course_topic_id` are general student notes. The checklist never reads, changes or deletes them.
- Clearing a note empties its text. The row remains and is ignored by the page.

### How saving works

The checklist page sends the note to `POST /students/student-progress` with these form fields: `csrf_token`, `student_id`, `topic_id` and `note`. A request that has a `note` field and no `is_completed` field is treated as a note save.

The server:

1. Confirms saving is allowed (see Security).
2. Checks the session token.
3. Validates the student and lesson IDs and confirms both exist.
4. Cleans the note: normalizes line breaks, removes control characters, trims whitespace, and rejects text over 2000 characters or invalid UTF-8.
5. Updates the existing note row, or creates one, in a transaction.
6. Replies with JSON: `{"success": true, "note": "..."}` or `{"success": false, "error": "..."}`.

The note logic lives in `src/ProgressNote.php` (`clean()`, `save()`, `find()`). The route handling is in `src/StudentProgress.php` (`save_progress_note()`).

### Security

- Saving requires `AVIATE_LOCAL_WRITES=1` in `.env` and a request from the local machine, the same rule as the other write pages. Otherwise the checkboxes and note buttons are hidden or read-only and the server replies 403.
- Every save requires the session's CSRF token (`student_progress_csrf`).
- IDs are validated as positive integers, and all database calls use prepared statements.
- Notes are escaped when displayed, so they cannot inject markup.
- The app has no login yet. Anyone who can reach a page with writes enabled can add or edit notes, so keep write mode for local testing and demos.

## Setup

1. **Add the lesson link column.** Run `add_lesson_notes_to_student_notes.sql` once in the Supabase SQL Editor (needs dashboard access). Before running, read its header: it explains how to check that `student_notes` has no rule allowing only one note per student. Tell the team first, since it changes a shared table.
2. **Check permissions.** The read-only database account needs `SELECT` on `student_notes`. The writer account needs `SELECT`, `INSERT` and `UPDATE` on it.
3. **Enable saving locally.** Set `AVIATE_LOCAL_WRITES=1` in `.env` and restart the server (`php -S localhost:8000 -t public public/index.php`).

Until step 1 is done, the checklist works as before and shows "Lesson notes are not set up yet." Until step 3 is done, the page is read-only.

## Testing

**Automated**

| Command | Checks |
| --- | --- |
| `php tests/ProgressNoteTest.php` | Note cleaning rules: trimming, empty notes, line breaks, control characters, emoji, 2000-character limit, invalid input. No database needed. |
| `php tests/ProgressNotePersistenceTest.php` | Saves, reads back, edits and clears a note on a real student and lesson, confirms no duplicate row is created and that general notes are untouched. Runs inside a transaction that is rolled back, so nothing is left behind. |

**Manual persistence check**

1. Open a student's checklist, tick a lesson and save a note.
2. Reload the page. The note is still shown.
3. Restart the PHP server and reload. The note is still shown.
4. In Supabase Table Editor, open `student_notes`. There is one row with that `student_id`, the lesson's `course_topic_id` and the note text.
5. Edit the note. The same row changes and `updated_at` moves forward. No second row appears.
6. Clear the note. The page shows "Add note" again.

## Troubleshooting

| Symptom | Likely cause |
| --- | --- |
| "Lesson notes are not set up yet" | The `course_topic_id` column has not been added, or the read-only account cannot read `student_notes`. |
| "Could not save note" with a server error | The writer account lacks permission on `student_notes`, or the column is missing. The PHP error log names the cause. |
| Checkboxes and note buttons are not usable | Saving is off. Set `AVIATE_LOCAL_WRITES=1` and restart the server. |
| "Invalid form token" | The page has been open since before the session changed. Reload and try again. |
| A note is rejected as too long | The limit is 2000 characters. |

## Limitations

- Notes are not attributed to an instructor: `student_notes` has no author column.
- Only the latest text is kept. There is no edit history beyond `updated_at`.
- One note per student per lesson. Several notes on one lesson are not supported.
- Notes cannot be searched or reviewed across students.
