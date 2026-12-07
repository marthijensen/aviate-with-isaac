<?php
/** @var string $title */
/** @var int $selectedStudentId */
/** @var ?array $selectedStudent */
/** @var array $progress */
/** @var array $topics */
/** @var array<int, string> $notes */
/** @var bool $notesAvailable */

// Accept the variable names from either version of the route (progress / canWrite / csrfToken,
// or completed / writesEnabled / csrf), and fall back safely when a value is not passed in.
$error = $error ?? null;
$selectedStudent = $selectedStudent ?? null;
$selectedStudentId = (int) ($selectedStudentId ?? 0);
$topics = $topics ?? [];
$progress = $progress ?? [];
$completed = $completed ?? [];
$canWrite = (bool) ($canWrite ?? ($writesEnabled ?? false));
$csrfToken = (string) ($csrfToken ?? ($csrf ?? ''));
$notes = $notes ?? [];
$notesAvailable = (bool) ($notesAvailable ?? false);

// Notes can be added or edited only when saving is on and the notes column exists.
$canEditNotes = $canWrite && $notesAvailable;

// Process progress map safely filtered for this student
$completedSubtopics = [];

foreach ((array) $completed as $completedId => $isDone) {
    if ($isDone) {
        $completedSubtopics[(int) $completedId] = true;
    }
}

foreach ($progress as $p) {
    if (((int)($p['student_id'] ?? 0)) === $selectedStudentId) {
        if (in_array($p['is_completed'] ?? null, [true, 1, '1', 't', 'true'], true)) {
            $completedSubtopics[(int)$p['course_topic_id']] = true;
        }
    }
}

// Group topics by parent topic name
$groupedTopics = [];
foreach ($topics as $topic) {
    $topicName = trim((string)($topic['topic'] ?? 'General Topic'));
    $groupedTopics[$topicName][] = $topic;
}

$courseTitle = 'Training Topics';
?>
<style>
  .pt-note { margin: 0.4rem 0 0.2rem 0; }
  .pt-note-text { white-space: pre-wrap; font-size: 0.85rem; color: #3f3f46; background: #fff; border: 1px solid #e4e4e7; border-left: 3px solid #161616; padding: 0.4rem 0.6rem; margin-bottom: 0.3rem; }
  .pt-note button { font: inherit; font-size: 0.8rem; font-weight: 600; cursor: pointer; border: 1px solid #161616; background: #fff; color: #161616; padding: 0.2rem 0.6rem; }
  .pt-note button.pt-note-save { background: #161616; color: #fff; }
  .pt-note textarea { display: block; width: 100%; box-sizing: border-box; font: inherit; font-size: 0.9rem; padding: 0.4rem 0.5rem; border: 1px solid #161616; margin-bottom: 0.4rem; resize: vertical; }
  .pt-note-actions { display: flex; gap: 8px; align-items: center; }
  .pt-note-error { color: #b91c1c; font-size: 0.8rem; }
</style>

<p><a href="<?= $selectedStudent ? '/students/profile?id=' . (int) $selectedStudentId : '/students' ?>">← Back</a></p>
<?php if ($error !== null): ?>
  <h1>Student Progress Checklist</h1>
  <p><?= e($error) ?></p>
<?php elseif ($selectedStudentId > 0 && $selectedStudent): ?>
  <h1 id="page-title">Progress Checklist for <?= e(trim((string) ($selectedStudent['first_name'] ?? '') . ' ' . (string) ($selectedStudent['last_name'] ?? ''))) ?></h1>
  <p class="lead" id="page-lead">Viewing training checklist and topic completion status.</p>
  <?php if (!$canWrite): ?><p>Progress is read-only in this environment.</p><?php endif; ?>
  <?php if (!$notesAvailable): ?><p>Lesson notes are not set up yet: the course_topic_id column has not been added to the student_notes table.</p><?php endif; ?>

  <section class="fields-grid single" aria-label="Student Progress">
    <article class="field-card">
      <h2><?= e($courseTitle) ?></h2>
      <ul class="rows" style="list-style: none; padding: 0;">
      <?php if (!empty($groupedTopics)): ?>
        <?php foreach ($groupedTopics as $topicName => $subtopics): 
            $count = count($subtopics);
            $label = $count === 1 ? 'subtopic' : 'subtopics';
        ?>
          <li style="padding: 0.75rem 0; border-bottom: 1px solid #eaeaea;">
            <details style="cursor: pointer;">
              <summary style="font-weight: 600; display: flex; justify-content: space-between; align-items: center; outline: none;">
                <span style="font-size: 1.05rem; color: #222;"><?= e($topicName) ?></span>
                <span style="font-size: 0.85rem; color: #666; font-weight: 500; background: #f4f4f5; padding: 0.2rem 0.6rem; border-radius: 4px;">
                  <?= $count ?> <?= $label ?> ▾
                </span>
              </summary>
              <ul style="list-style: none; padding-left: 1rem; margin-top: 0.75rem; display: grid; gap: 0.5rem; border-left: 2px solid #e4e4e7;">
                <?php foreach ($subtopics as $sub): 
                    $topicId = (int)($sub['topic_id'] ?? 0);
                    $isCompleted = isset($completedSubtopics[$topicId]);
                    $itemName = (string) ($sub['subtopic'] ?? 'General');
                    $note = (string) ($notes[$topicId] ?? '');
                ?>
                  <li style="padding: 0.35rem 0.5rem; background: #fafafa; border-radius: 4px;">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                      <span style="color: #444; font-weight: 500;"><?= e($itemName) ?></span>
                      <span class="when" style="display: flex; align-items: center; gap: 0.4rem;">
                        <label style="cursor: pointer; display: flex; align-items: center; gap: 0.3rem; font-size: 0.9rem; color: <?= $isCompleted ? '#16a34a' : '#52525b' ?>;">
                          <input type="checkbox" 
                                 class="progress-checkbox" 
                                 data-student-id="<?= $selectedStudentId ?>" 
                                 data-topic-id="<?= $topicId ?>" 
                                 <?= $isCompleted ? 'checked' : '' ?>
                                 <?= $canWrite ? '' : 'disabled' ?>
                                 style="cursor: pointer; width: 1rem; height: 1rem;">
                          <span class="status-text"><?= $isCompleted ? 'Completed' : 'Pending' ?></span>
                        </label>
                      </span>
                    </div>

                    <?php if ($notesAvailable): ?>
                      <div class="pt-note">
                        <div class="pt-note-text" <?= $note === '' ? 'hidden' : '' ?>><?= e($note) ?></div>

                        <?php if ($canEditNotes): ?>
                          <button type="button" class="pt-note-edit"><?= $note === '' ? 'Add note' : 'Edit note' ?></button>

                          <div class="pt-note-editor" hidden>
                            <textarea rows="3" maxlength="<?= ProgressNote::MAX_LENGTH ?>"
                                      aria-label="Instructor note for <?= e($itemName) ?>"
                                      placeholder="Instructor note about this lesson"></textarea>
                            <div class="pt-note-actions">
                              <button type="button" class="pt-note-save">Save note</button>
                              <button type="button" class="pt-note-cancel">Cancel</button>
                              <span class="pt-note-error" role="alert"></span>
                            </div>
                          </div>
                        <?php endif; ?>
                      </div>
                    <?php endif; ?>
                  </li>
                <?php endforeach; ?>
              </ul>
            </details>
          </li>
        <?php endforeach; ?>
      <?php else: ?>
        <li><span>No training topics found.</span></li>
      <?php endif; ?>
      </ul>
    </article>
  </section>
<?php endif; ?>

<script>
  const SAVE_URL = '/students/student-progress';
  const CSRF_TOKEN = <?= json_encode($csrfToken, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const NOTES_ENABLED = <?= $canEditNotes ? 'true' : 'false' ?>;

  // ---- Completed / pending checkboxes ----
  document.addEventListener('change', async (event) => {
    if (!event.target.classList.contains('progress-checkbox')) return;

    const checkbox = event.target;
    const studentId = checkbox.dataset.studentId;
    const topicId = checkbox.dataset.topicId;
    const isCompleted = checkbox.checked;
    checkbox.disabled = true;
    const statusLabel = checkbox.closest('label').querySelector('.status-text');

    try {
      const formData = new FormData();
      formData.append('csrf_token', CSRF_TOKEN);
      formData.append('student_id', studentId);
      formData.append('topic_id', topicId);
      formData.append('is_completed', isCompleted ? '1' : '0');

      const response = await fetch(SAVE_URL, {
        method: 'POST',
        body: formData
      });

      const result = await response.json();

      if (response.ok && result.success) {
        statusLabel.textContent = isCompleted ? 'Completed' : 'Pending';
        checkbox.closest('label').style.color = isCompleted ? '#16a34a' : '#52525b';

        // Marking a lesson done: offer to add a note about it.
        if (isCompleted && NOTES_ENABLED) {
          const li = checkbox.closest('li');
          if (li.querySelector('.pt-note-text').textContent === '') {
            openEditor(li);
          }
        }
      } else {
        checkbox.checked = !isCompleted;
        alert('Failed to update progress: ' + (result.error || 'Unknown server error'));
      }
    } catch (err) {
      checkbox.checked = !isCompleted;
      alert('Network error while updating progress.');
      console.error(err);
    } finally {
      checkbox.disabled = false;
    }
  });

  // ---- Instructor notes ----
  function noteParts(li) {
    return {
      text: li.querySelector('.pt-note-text'),
      edit: li.querySelector('.pt-note-edit'),
      editor: li.querySelector('.pt-note-editor'),
      area: li.querySelector('.pt-note-editor textarea'),
      error: li.querySelector('.pt-note-error')
    };
  }

  function openEditor(li) {
    const p = noteParts(li);
    if (!p.editor) return;
    p.area.value = p.text.textContent;
    p.error.textContent = '';
    p.editor.hidden = false;
    p.edit.hidden = true;
    p.area.focus();
  }

  function closeEditor(li) {
    const p = noteParts(li);
    p.editor.hidden = true;
    p.edit.hidden = false;
  }

  function showNote(li, note) {
    const p = noteParts(li);
    p.text.textContent = note;
    p.text.hidden = note === '';
    p.edit.textContent = note === '' ? 'Add note' : 'Edit note';
  }

  async function saveNote(li, button) {
    const p = noteParts(li);
    const checkbox = li.querySelector('input.progress-checkbox');
    button.disabled = true;
    p.error.textContent = 'Saving...';

    try {
      const formData = new FormData();
      formData.append('csrf_token', CSRF_TOKEN);
      formData.append('student_id', checkbox.dataset.studentId);
      formData.append('topic_id', checkbox.dataset.topicId);
      formData.append('note', p.area.value);

      const response = await fetch(SAVE_URL, { method: 'POST', body: formData });
      const result = await response.json().catch(() => ({}));

      if (!response.ok || !result.success) {
        throw new Error(result.error || 'Unknown server error');
      }

      showNote(li, result.note || '');
      closeEditor(li);
      p.error.textContent = '';
    } catch (err) {
      p.error.textContent = 'Could not save note: ' + err.message;
    } finally {
      button.disabled = false;
    }
  }

  document.addEventListener('click', (event) => {
    const button = event.target.closest('button');
    if (!button) return;

    const li = button.closest('li');
    if (!li) return;

    if (button.classList.contains('pt-note-edit')) {
      openEditor(li);
    } else if (button.classList.contains('pt-note-cancel')) {
      closeEditor(li);
    } else if (button.classList.contains('pt-note-save')) {
      saveNote(li, button);
    }
  });
</script>
