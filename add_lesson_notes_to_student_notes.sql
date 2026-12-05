-- Lets the existing student_notes table hold notes about a specific lesson.
-- Run once in the Supabase SQL Editor (needs dashboard/owner access). Tell the team first.
--
-- student_notes already has: id (uuid), student_id, note_text, created_at, updated_at.
-- That links a note to a student only. This adds course_topic_id so a note can also point at
-- one checklist item (a row of course_topics). It is optional (NULL = a general student note),
-- so every existing note stays exactly as it is.
--
-- BEFORE RUNNING, check the table's existing rules:
--   SELECT conname, pg_get_constraintdef(oid)
--   FROM pg_constraint WHERE conrelid = 'public.student_notes'::regclass;
-- If you see UNIQUE (student_id) (one note per student), stop: lesson notes would be blocked.
-- Tell whoever is helping with the app before changing anything.

BEGIN;

ALTER TABLE public.student_notes
  ADD COLUMN IF NOT EXISTS course_topic_id BIGINT
  REFERENCES public.course_topics(topic_id) ON DELETE CASCADE;

-- At most one note per student per lesson (general notes are not affected).
CREATE UNIQUE INDEX IF NOT EXISTS student_notes_one_per_lesson
  ON public.student_notes (student_id, course_topic_id)
  WHERE course_topic_id IS NOT NULL;

COMMIT;

-- Additional permissions for the existing restricted
-- database roles used by Aviate with Isaac.

GRANT SELECT (course_topic_id)
ON public.student_notes TO readonly_user;

GRANT SELECT (course_topic_id, note_text, updated_at)
ON public.student_notes TO aviate_writer;

GRANT INSERT (course_topic_id)
ON public.student_notes TO aviate_writer;

-- Existing UPDATE and DELETE permissions and RLS
-- policies are retained.