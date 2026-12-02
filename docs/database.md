# Database Design

Aviate with Isaac uses Supabase PostgreSQL.

This document tracks the application's planned tables, relationships, and database decisions.

## Database Principles

- Use primary keys for all tables.
- Use foreign keys to connect related records.
- Use Row Level Security where appropriate.
- Protect student, financial, document, and account information.
- Major database changes should be coordinated with the team.

## Planned Core Tables

### profiles
Application user and instructor information.

### students
Student contact, training, goal, and status information.

### lessons
Planned and completed flight or ground lessons.

### appointments
Scheduled lessons and calendar events.

### training_records
Student training progress and completed requirements.

### invoices
Invoices issued to students.

### invoice_items
Individual instructional charges included on invoices.

### payments
Payments associated with invoices.

### documents
Student and instructional files.

### templates
Reusable lesson plans, documents, checklists, invoices, and other materials.

## Planned Relationships

Instructor
- Students
  - Lessons
  - Appointments
  - Training Records
  - Documents
  - Invoices
    - Invoice Items
    - Payments
- Templates

## Row Level Security

Application tables should use Supabase Row Level Security so users only access information they are authorized to view or modify.

## Sprint 1

The initial database schema will be finalized as part of Sprint 1.

The team should prioritize the tables required by the first Sprint 1 stories before creating the complete application schema.

## Upcoming Lessons (Story 19)

The dashboard's **Upcoming Lessons** card reads existing tables. It doesn't add any.

### appointments

| Column | Used for |
| --- | --- |
| id | Row key |
| student_id | Looks up the student's name in `students` |
| apointment_date | Lesson date (local date, no time zone) |
| start_time | Lesson time (local time, no time zone) |
| apointment_type | Lesson label shown under the student's name |
| status | `cancelled`, `canceled` and `completed` are hidden |

The `apointment_*` spelling matches the column names in Supabase.

### students

| Column | Used for |
| --- | --- |
| id | Matched to `appointments.student_id` |
| first_name, last_name | Student name |

### Rules

- Shows appointments from today on whose start time hasn't passed yet, in `APP_TIMEZONE`.
- Hides cancelled and completed appointments. Appointments with no status are shown.
- Appointments with no `start_time` stay listed for their whole day, after the timed ones, and show "Time TBD".
- Sorted by date, then time. Shows up to 10.

## Student Progress Checklist (PR #13 / #16)

The shared checklist displays all rows in `public.course_topics` for every student, regardless of their assigned course. Completion is stored independently by `student_id` and `course_topic_id` in `public.student_progress`. Checking a task records a completion timestamp; unchecking sets `is_completed` to false and clears that timestamp. The upsert requires a unique constraint or suitable unique index on the student/topic pair.

### Restricted database roles

During local integration testing on November 24, 2026, the team configured the following permissions and role-specific RLS policies on the shared Supabase database. The SQL below records the setup used during troubleshooting; it is not an automatically executed migration. Review existing policies and grants before applying to another environment. Policy creation is not idempotent.

```sql
GRANT SELECT ON public.course_topics, public.student_progress TO readonly_user;

CREATE POLICY "readonly_user_read_course_topics"
ON public.course_topics FOR SELECT TO readonly_user USING (true);

CREATE POLICY "readonly_user_read_student_progress"
ON public.student_progress FOR SELECT TO readonly_user USING (true);

GRANT SELECT, INSERT ON public.student_progress TO aviate_writer;
GRANT UPDATE (is_completed, completed_at)
ON public.student_progress TO aviate_writer;
GRANT SELECT ON public.course_topics TO aviate_writer;
GRANT SELECT (id) ON public.students TO aviate_writer;
GRANT USAGE ON SEQUENCE public.student_progress_progress_id_seq TO aviate_writer;

CREATE POLICY "aviate_writer_read_topics"
ON public.course_topics FOR SELECT TO aviate_writer USING (true);

CREATE POLICY "aviate_writer_read_progress"
ON public.student_progress FOR SELECT TO aviate_writer USING (true);

CREATE POLICY "aviate_writer_insert_progress"
ON public.student_progress FOR INSERT TO aviate_writer WITH CHECK (true);

CREATE POLICY "aviate_writer_update_progress"
ON public.student_progress FOR UPDATE TO aviate_writer
USING (true) WITH CHECK (true);

CREATE POLICY "aviate_writer_read_student_ids"
ON public.students FOR SELECT TO aviate_writer USING (true);
```

These policies are for the dedicated server-side roles, not anonymous or authenticated public API clients. They permit access across students for the current internal development model. RLS remains enabled on the checklist tables; the writer only requires the student ID for existence validation. Keep credentials server-side and never commit them. Writes remain gated by `AVIATE_LOCAL_WRITES=1`, loopback address, and CSRF validation. Before any public deployment, implement appropriate per-user authentication and authorization and review role permissions.

### Verification

Manual testing confirmed that the universal checklist displays, checking and unchecking save to Supabase, completion timestamps are set/cleared appropriately, and progress persists across refreshes and PHP restarts. The saved rows were independently inspected in Supabase SQL Editor. Offline regression tests are provided in `tests/StudentProgressTest.php`; run those and the existing test suite before deployment. The student-profile aggregate counters remain placeholders outside this PR.

## Editing and Cancelling Lessons (Stories 31 and 32)

- **Edit** updates `student_id`, `apointment_date`, `start_time` and `apointment_type` on one `appointments` row.
- **Cancel** sets `status = 'cancelled'`. The row is kept, so the lesson stays on the student's record, labelled "Cancelled".
- Both only change rows where `status = 'scheduled'` and the date is today or later. Cancelled, completed and past lessons are left alone.
- Both write through `WriteDatabase` as `aviate_writer`. The update statements filter on `id` and `status`, so besides `UPDATE` on the changed columns, Postgres also needs `SELECT` on those two columns. Granting only these columns keeps the role restricted:

```sql
GRANT SELECT (id, status) ON public.appointments TO aviate_writer;
GRANT UPDATE (student_id, apointment_date, start_time, apointment_type, status)
ON public.appointments TO aviate_writer;
```

If RLS is enabled on `public.appointments`, `aviate_writer` also needs policies like the checklist ones above. An `UPDATE` with a `WHERE` clause only sees rows allowed by a `SELECT` policy, so it needs both:

```sql
CREATE POLICY "aviate_writer_read_appointments"
ON public.appointments FOR SELECT TO aviate_writer USING (true);

CREATE POLICY "aviate_writer_update_appointments"
ON public.appointments FOR UPDATE TO aviate_writer
USING (true) WITH CHECK (true);
```

As with the checklist SQL, this isn't an automatically run migration. Review existing grants and policies first. Without these, saving an edit or cancellation fails with a "could not be saved" or "could not be cancelled" message, and the details are logged on the server.

## Remove cancelled appointments from the upcoming view (PR #17)

The student profile's **Delete** action dismisses only upcoming cancelled appointments. The original appointment remains unchanged and may still appear in Recent Lessons after its date passes. Dismissals are shared across the current internal application, not per-instructor; there is no instructor identity in this local model. The list filters dismissed cancelled appointments before its five-row limit. No DELETE grant on appointments is needed. The POST route uses the existing local-write and CSRF guards, checks appointment status and date, and inserts a single dismissal row. Dashboard and Schedule lists already exclude cancelled appointments.

**Required before testing/deploying PR #17:** Run the following setup in the shared Supabase SQL Editor as an authorized administrator. This is documented SQL, not an automatically executed migration. Assumes the existing appointment key is an integer-compatible primary key and the edit/cancel permissions have already been configured. It adds a separate RLS-protected table; does not change or remove existing appointment rows, and does not widen the UPDATE policy on appointments.

```sql
BEGIN;

CREATE TABLE IF NOT EXISTS public.dismissed_appointments (
    appointment_id bigint PRIMARY KEY REFERENCES public.appointments(id) ON DELETE CASCADE
);

ALTER TABLE public.dismissed_appointments ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON public.dismissed_appointments FROM PUBLIC, anon, authenticated;
GRANT SELECT ON public.dismissed_appointments TO readonly_user;
GRANT INSERT (appointment_id) ON public.dismissed_appointments TO aviate_writer;
GRANT SELECT (id, status) ON public.appointments TO aviate_writer;

DROP POLICY IF EXISTS "readonly_user_read_dismissed_appointments" ON public.dismissed_appointments;
CREATE POLICY "readonly_user_read_dismissed_appointments"
ON public.dismissed_appointments FOR SELECT TO readonly_user USING (true);

DROP POLICY IF EXISTS "aviate_writer_read_cancelled_for_dismissal" ON public.appointments;
CREATE POLICY "aviate_writer_read_cancelled_for_dismissal"
ON public.appointments FOR SELECT TO aviate_writer
USING (status IN ('cancelled', 'canceled'));

DROP POLICY IF EXISTS "aviate_writer_dismiss_cancelled" ON public.dismissed_appointments;
CREATE POLICY "aviate_writer_dismiss_cancelled"
ON public.dismissed_appointments FOR INSERT TO aviate_writer
WITH CHECK (EXISTS (
    SELECT 1 FROM public.appointments a
    WHERE a.id = dismissed_appointments.appointment_id
      AND a.status IN ('cancelled', 'canceled')
));

COMMIT;
```

Verify by removing a test cancellation through the app and querying `public.dismissed_appointments` joined to `public.appointments`. The appointment should still have cancelled status and disappear from the upcoming list after reload. Run `php tests/AppointmentsTest.php` for offline checks. Review all grants and policies before public deployment.

## Editing Student Information (Story 25)

`/students/edit?id=N` opens a form filled with the student's saved information. Saving it updates that row in `public.students` and returns to the profile with an "updated" message.

- Editable fields: `first_name`, `last_name`, `email`, `phone`, `address`, `city`, `state`, `zip`, `course_id`, `training_goal` and `status`.
- Name, email and course are required. The course must exist in `public.course`. Empty optional fields are saved as `NULL`, and the state is saved in upper case.
- Status can be `active` or `inactive`. If a student already has some other status, it stays selectable so saving doesn't change it by accident.
- The form is loaded through `ReadOnlyDatabase` and saved through `WriteDatabase` as `aviate_writer`, with the same local-write and CSRF guards as the other forms.

The writer role needs `UPDATE` on those columns. Because the statement filters on `id`, it also needs `SELECT` on `id` (already granted for the checklist). With RLS enabled on `students`, it needs `SELECT` and `UPDATE` policies:

```sql
GRANT SELECT (id) ON public.students TO aviate_writer;
GRANT UPDATE (first_name, last_name, email, phone, address, city, state, zip,
              course_id, training_goal, status)
ON public.students TO aviate_writer;

DROP POLICY IF EXISTS "aviate_writer_update_students" ON public.students;
CREATE POLICY "aviate_writer_update_students"
ON public.students FOR UPDATE TO aviate_writer
USING (true) WITH CHECK (true);
```

The `SELECT` policy `"aviate_writer_read_student_ids"` from the checklist section above is also required. This isn't an automatically run migration, so review existing grants and policies first. Without these, saving shows "Student information could not be saved" and the details are logged on the server. Run `php tests/StudentsTest.php` for offline checks.
