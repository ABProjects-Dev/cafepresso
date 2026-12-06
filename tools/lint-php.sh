#!/usr/bin/env bash
# Syntax-lint every PHP file of the product with any PHP binary available.
# Usage: bash tools/lint-php.sh
#   PHP_BIN=/path/to/php bash tools/lint-php.sh
# Fallback in this sandbox: PHP_BIN=/tmp/phpwasm/node_modules/.bin/php-wasm-cli
#
# Exit codes are NOT trusted: the WASM PHP build returns 0 even for a parse error,
# so the output is matched for "No syntax errors detected" instead. That mistake
# once let a broken admin screen pass CI.
set -uo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PHP_BIN="${PHP_BIN:-${PHP:-php}}"

if ! command -v "$PHP_BIN" >/dev/null 2>&1; then
    echo "ERROR: no PHP binary found. Set PHP_BIN=/path/to/php (see docs/development.md §1)."
    exit 127
fi

# The wasm CLI reads $PHP as a *version*, so it must not leak into the child env
# as the binary path; real php binaries are unaffected.
case "$(basename "$PHP_BIN")" in
    php-wasm-cli) LINT_ENV=(env -u PHP) ;;
    *)            LINT_ENV=(env) ;;
esac

echo "PHP: $("${LINT_ENV[@]}" "$PHP_BIN" -r 'echo PHP_VERSION;' 2>/dev/null)"
echo "Scanning: $ROOT"

# Fail loudly when the runtime cannot lint at all, rather than reporting success.
probe="$("${LINT_ENV[@]}" "$PHP_BIN" -l "$ROOT/tools/lint-php.sh" 2>&1 | head -1)"
if ! printf '%s' "$probe" | grep -q "No syntax errors detected"; then
    echo "ERROR: this PHP binary does not implement -l correctly:"
    echo "       $probe"
    exit 2
fi

errors=0
count=0
while IFS= read -r -d '' file; do
    count=$((count + 1))
    out="$("${LINT_ENV[@]}" "$PHP_BIN" -l "$file" 2>&1)"
    if ! printf '%s' "$out" | grep -q "No syntax errors detected"; then
        errors=$((errors + 1))
        echo "FAIL ${file#"$ROOT"/}"
        echo "$out" | sed 's/^/      /'
    fi
done < <(find "$ROOT/cafepress" "$ROOT/cafe-core" "$ROOT/tools" "$ROOT/dev" \
            -type f -name '*.php' -print0 2>/dev/null)

if [ "$count" -eq 0 ]; then
    echo "WARN: no PHP files found yet (Phase 0 has no source code)."
    exit 0
fi

echo "----"
if [ "$errors" -eq 0 ]; then
    echo "OK: ${count} files linted, 0 errors"
    exit 0
fi
echo "FAILED: ${count} files linted, ${errors} errors"
exit 1
