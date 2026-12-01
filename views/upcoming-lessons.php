<?php
/**
 * Shared upcoming lessons card. Uses the .field-card / .rows styles from app.css.
 *
 * @var list<array{id: string, student_name: string, date: string, time: string, lesson_type: string, can_edit: bool}> $upcomingLessons
 * @var string|null $upcomingLessonsError
 * @var bool|null $showUpcomingLessonEditLinks Optional; enabled on Schedule only.
 */
?>
<article class="field-card" aria-labelledby="upcoming-lessons-heading">
  <h2 id="upcoming-lessons-heading">Upcoming Lessons</h2>
  <ul class="rows">
    <?php if (!empty($upcomingLessonsError)): ?>
      <li><span>Upcoming lessons are unavailable.</span></li>
    <?php elseif ($upcomingLessons === []): ?>
      <li><span>No upcoming lessons scheduled.</span></li>
    <?php else: foreach ($upcomingLessons as $lesson): ?>
      <?php
        $lessonId = filter_var($lesson['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $canLink = ($showUpcomingLessonEditLinks ?? false) && ($lesson['can_edit'] ?? false) && $lessonId !== false;
      ?>
      <li<?= $canLink ? ' class="upcoming-lesson-editable"' : '' ?>>
        <?php if ($canLink): ?>
          <a class="upcoming-lesson-link" href="/appointments/edit?id=<?= e((string) $lessonId) ?>">
        <?php endif; ?>
        <span><strong><?= e($lesson['student_name']) ?></strong><small><?= e($lesson['lesson_type']) ?></small></span>
        <span class="when"><strong><?= e($lesson['time']) ?></strong><small><?= e($lesson['date']) ?></small><?php if ($canLink): ?><small class="upcoming-lesson-edit-label">Edit lesson &rsaquo;</small><?php endif; ?></span>
        <?php if ($canLink): ?></a><?php endif; ?>
      </li>
    <?php endforeach; endif; ?>
  </ul>
</article>
