<?php

declare(strict_types=1);

// Run with: php tests/ProgressNoteTest.php
// Checks how notes are cleaned before saving. Does not touch the database.

require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__) . '/src/ProgressNote.php';

$failures = 0;
$results = [];

function check(bool $condition, string $message): void
{
    global $failures, $results;
    $results[] = ($condition ? 'PASS ' : 'FAIL ') . $message;
    if (!$condition) {
        $failures++;
    }
}

function rejects(mixed $value): bool
{
    try {
        ProgressNote::clean($value);
        return false;
    } catch (InvalidArgumentException) {
        return true;
    }
}

check(ProgressNote::clean('Good landings today.') === 'Good landings today.', 'plain note is kept');
check(ProgressNote::clean("  spaced out \n") === 'spaced out', 'surrounding whitespace is trimmed');
check(ProgressNote::clean('') === null, 'empty note clears the saved note');
check(ProgressNote::clean("  \n\t ") === null, 'whitespace-only note clears the saved note');
check(ProgressNote::clean("line one\r\nline two") === "line one\nline two", 'line breaks are normalized');
check(ProgressNote::clean("a\x00b\x07c") === 'abc', 'control characters are removed');
check(ProgressNote::clean("tab\there") === "tab\there", 'tabs are kept');
check(ProgressNote::clean('Crosswind 10kt ✈ 👍') === 'Crosswind 10kt ✈ 👍', 'symbols and emoji are kept');
check(ProgressNote::clean('<b>bold</b> & "quotes"') === '<b>bold</b> & "quotes"', 'markup is stored as typed (escaped when displayed)');
check(ProgressNote::clean(str_repeat('a', ProgressNote::MAX_LENGTH)) === str_repeat('a', ProgressNote::MAX_LENGTH), 'a note at the maximum length is accepted');
check(rejects(str_repeat('a', ProgressNote::MAX_LENGTH + 1)), 'a note over the maximum length is rejected');
check(rejects(123), 'a non-text note is rejected');
check(rejects(['a']), 'an array is rejected');
check(rejects("\xC3\x28"), 'invalid UTF-8 is rejected');

echo implode(PHP_EOL, $results) . PHP_EOL;
echo PHP_EOL . ($failures === 0 ? 'All tests passed.' : "{$failures} test(s) failed.") . PHP_EOL;
exit($failures === 0 ? 0 : 1);
