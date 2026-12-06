#!/usr/bin/env bash
#
# One command for the whole QA gate set.
#
# Runs, in order, and stops at the first hard failure:
#   1. PHP lint ............ every product file parses (PHP_BIN aware)
#   2. Standards .......... escaping, nonce, SQL, i18n, PHP 7.4 constructs
#   3. Translations ....... catalogues current, placeholders intact, MOs load
#   4. Unit suite ......... tools/run-tests.php
#   5. Accessibility ...... labels, alt text, heading order, roles, tabindex
#   6. Contrast ........... WCAG 2.1 AA on the design tokens (measured)
#   7. Responsive ......... nothing forces a horizontal scrollbar at 320px
#   8. Behaviour .......... the menu/booking scripts in a real DOM (jsdom, if installed)
#
# Every step prints its own summary line, so a CI log names the failing gate.
#
# Usage:
#   bash tools/qa.sh                 # full run
#   bash tools/qa.sh --no-js         # skip the jsdom pass (no node_modules)
#   PHP_BIN=/path/to/php bash tools/qa.sh
#
# Exit code: 0 when every gate passed, 1 otherwise.

set -uo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PHP_BIN="${PHP_BIN:-${PHP:-php}}"
RUN_JS=1
STATUS=0

for arg in "$@"; do
	case "$arg" in
		--no-js) RUN_JS=0 ;;
		-h|--help) sed -n '2,26p' "$0"; exit 0 ;;
		*) echo "Unknown argument: $arg" >&2; exit 2 ;;
	esac
done

if ! command -v "$PHP_BIN" >/dev/null 2>&1; then
	echo "ERROR: no PHP binary found. Set PHP_BIN=/path/to/php (see docs/development.md §1)." >&2
	exit 127
fi

# The WASM CLI reads $PHP as a version, so it must not leak into child processes.
case "$(basename "$PHP_BIN")" in
	php-wasm-cli) PHP_ENV=(env -u PHP) ;;
	*)            PHP_ENV=(env) ;;
esac

step() { printf '\n\033[1m== %s\033[0m\n' "$*"; }
fail() { STATUS=1; printf '\033[31m%s\033[0m\n' "$*"; }

step "1/8 Lint"
if PHP_BIN="$PHP_BIN" bash "$ROOT/tools/lint-php.sh"; then
	:
else
	fail "lint failed"
fi

# The WASM PHP build exits 0 whatever the script does — tools/lint-php.sh says
# the same about `-l` — so a gate's exit code alone is not trusted here either.
# A gate passes only when it exits 0 *and* prints its own verdict line. Keep the
# pattern in step with the tool when a gate is added.
php_gate() {
	local label="$1" verdict="$2"
	shift 2

	local out status
	out="$("${PHP_ENV[@]}" "$PHP_BIN" "$@" 2>&1)"
	status=$?
	printf '%s\n' "$out"

	if [ "$status" -ne 0 ] || ! printf '%s\n' "$out" | grep -qE "$verdict"; then
		fail "$label failed"
	fi
}

step "2/8 Standards"
php_gate "standards" '^OK: [0-9]+ files, [0-9]+ rule groups, 0 findings$' "$ROOT/tools/check-standards.php"

step "3/8 Translations"
# A dropped %s or a renamed catalogue turns a page into English or a price into
# "Array" and no lint catches it, so both halves are checked here: the committed
# .po must match the source strings (tools/build-fa.php --check), and every
# translation must carry the same format specifiers as its original.
php_gate "translation catalogues" '^Persian check: catalogues are current and complete\.$' "$ROOT/tools/build-fa.php" --check
php_gate "translations" '^Translation check passed: [0-9]+ strings\.$' "$ROOT/tools/check-i18n.php"

step "4/8 Unit suite"
php_gate "tests" '^Result: [0-9]+ passed, 0 failed, [0-9]+ assertions$' "$ROOT/tools/run-tests.php"

step "5/8 Accessibility"
php_gate "accessibility" '^OK: [0-9]+ screens, [0-9]+ stylesheets, 0 findings$' "$ROOT/tools/check-accessibility.php" --self-test

step "6/8 Contrast"
php_gate "contrast" '^OK: [0-9]+ colour pairs meet WCAG 2\.1 AA' "$ROOT/tools/check-contrast.php"

step "7/8 Responsive"
php_gate "responsive" '^OK: [0-9]+ stylesheets, [0-9]+ declarations, nothing forces a [0-9]+px viewport wider$' "$ROOT/tools/check-responsive.php" --self-test

step "8/8 Behaviour (jsdom)"
if [ "$RUN_JS" -eq 0 ]; then
	echo "skipped (--no-js)"
elif ! command -v node >/dev/null 2>&1; then
	echo "skipped (node not installed; the jsdom pass is a dev-machine gate)"
elif ! node -e "require.resolve('jsdom')" >/dev/null 2>&1; then
	echo "skipped (jsdom not installed: npm i jsdom)"
else
	# The behaviour pass needs the renderers' output; regenerate it so a stale
	# preview cannot make the pass look green.
	php_gate "menu preview" '^Wrote .*/index\.html \([0-9]+ bytes\)' "$ROOT/dev/render-menu-preview.php" "$ROOT/dev/menu-preview"
	php_gate "reservations preview" '^Wrote .*\.html' "$ROOT/dev/render-reservations-preview.php" "$ROOT/dev/reservations-preview"
	if node "$ROOT/tools/check-behaviour.js"; then :; else fail "behaviour failed"; fi
fi

echo
if [ "$STATUS" -eq 0 ]; then
	echo "----------------------------------------"
	echo "QA: all gates passed"
	echo "----------------------------------------"
else
	echo "----------------------------------------"
	echo "QA: FAILED — see the gate named above"
	echo "----------------------------------------"
fi

exit "$STATUS"
