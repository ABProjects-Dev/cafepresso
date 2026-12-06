<?php
/**
 * Persian (fa_IR) translations for CafePresso.
 *
 * Keyed by the English source string. A "context\4msgid" key is used only where
 * WordPress calls the same English word with a msgctxt and the Persian differs.
 *
 * Persian has no grammatical plural, so every _n() entry carries one form.
 *
 * Numbers: counters use Persian digits ("۳ میز"). Values that are data rather
 * than interface — prices, phone numbers, dates, times, order numbers — keep
 * their Latin digits, because a guest may need to read them out or type them.
 *
 * @package CafePresso\Tools
 */

declare(strict_types=1);

require_once __DIR__ . '/normalize.php';

return fa_normalize(
array_merge(
	require __DIR__ . '/parts/core-1.php',
	require __DIR__ . '/parts/core-2.php',
	require __DIR__ . '/parts/core-3.php',
	require __DIR__ . '/parts/core-4.php'
)
);
