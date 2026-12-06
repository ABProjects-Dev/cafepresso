#!/usr/bin/env bash
# Build the single installable CafePresso WordPress plugin archive.
#
# Usage:
#   tools/build-release.sh
#   tools/build-release.sh --check
#   VERSION=2.1.0 tools/build-release.sh
#
# The ZIP is created from tracked and non-ignored working-tree plugin files,
# so new source files are included before commit. Tests and development tooling
# are excluded, and the archive contains one WordPress plugin directory.

set -u -o pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
BUILD_DIR="${BUILD_DIR:-$ROOT/release}"
ZIP="${ZIP:-zip}"
CHECK_ONLY=0

for arg in "$@"; do
	case "$arg" in
		--check) CHECK_ONLY=1 ;;
		-h|--help)
			sed -n '1,15p' "$0"
			exit 0
			;;
		*) echo "Unknown argument: $arg" >&2; exit 2 ;;
	esac
done

PASS=0
FAIL=0
ok()  { PASS=$((PASS + 1)); printf '  \033[32mok\033[0m   %s\n' "$*"; }
bad() { FAIL=$((FAIL + 1)); printf '  \033[31mFAIL\033[0m %s\n' "$*"; }

command -v "$ZIP" >/dev/null 2>&1 || { echo "zip is required." >&2; exit 1; }
command -v git >/dev/null 2>&1 || { echo "git is required." >&2; exit 1; }

VERSION="${VERSION:-$(sed -n "s/^ \* Version: *//p" "$ROOT/cafepresso/cafepresso.php" | head -1 | tr -d '[:space:]')}"
ARCHIVE="$BUILD_DIR/cafepresso-$VERSION.zip"

printf '\nCafePresso plugin version\n'
if [ -n "$VERSION" ]; then ok "version $VERSION"; else bad "no plugin version found"; fi

if [ "$CHECK_ONLY" -eq 1 ]; then
	if [ -f "$ARCHIVE" ]; then ok "$(basename "$ARCHIVE") exists ($(wc -c <"$ARCHIVE" | tr -d ' ') bytes)"; else bad "$(basename "$ARCHIVE") is missing"; fi
	if [ -f "$ARCHIVE" ] && unzip -tq "$ARCHIVE" >/dev/null 2>&1; then ok "archive integrity"; else bad "archive is invalid"; fi
	if [ -f "$ARCHIVE" ]; then
		shipped="$(unzip -p "$ARCHIVE" cafepresso/cafepresso.php | sed -n "s/^ \* Version: *//p" | head -1 | tr -d '[:space:]')"
		if [ "$shipped" = "$VERSION" ]; then ok "archive reports version $VERSION"; else bad "archive reports '$shipped', expected '$VERSION'"; fi
	fi
	[ "$FAIL" -eq 0 ] && { echo "Build check: everything present."; exit 0; }
	echo "Build check: $FAIL problem(s)."
	exit 1
fi

mkdir -p "$BUILD_DIR"
rm -rf "$BUILD_DIR/stage"
rm -f "$ARCHIVE"
mkdir -p "$BUILD_DIR/stage/cafepresso"

printf '\nStaging\n'
listed=0
while IFS= read -r -d '' file; do
	case "$file" in
		cafepresso/tests/*) continue ;;
	esac
	rel="${file#cafepresso/}"
	mkdir -p "$BUILD_DIR/stage/cafepresso/$(dirname "$rel")"
	cp "$ROOT/$file" "$BUILD_DIR/stage/cafepresso/$rel"
	listed=$((listed + 1))
done < <(cd "$ROOT" && git ls-files -z -co --exclude-standard -- cafepresso)

if [ "$listed" -gt 0 ]; then ok "cafepresso: $listed tracked files staged"; else bad "plugin source is not tracked"; fi

for file in LICENSE "docs/release-$VERSION.md"; do
	if [ -f "$ROOT/$file" ]; then
		name="$(basename "$file")"
		cp "$ROOT/$file" "$BUILD_DIR/stage/cafepresso/$name"
		ok "$name included"
	else
		bad "$file is required for the release"
	fi
done

if [ "$FAIL" -gt 0 ]; then echo "Refusing to build: incomplete staging."; exit 1; fi

printf '\nPackaging\n'
( cd "$BUILD_DIR/stage" && "$ZIP" -qr "$ARCHIVE" cafepresso )
ok "$(basename "$ARCHIVE")"

printf '\nVerifying\n'
if unzip -tq "$ARCHIVE" >/dev/null 2>&1; then ok "archive is not corrupt"; else bad "archive is corrupt"; fi
listing="$(unzip -Z1 "$ARCHIVE")"
top="$(printf '%s\n' "$listing" | head -1 | cut -d/ -f1)"
if [ "$top" = cafepresso ]; then ok "single top-level cafepresso/ directory"; else bad "unexpected archive root: $top"; fi
for required in cafepresso.php uninstall.php includes/Core/Plugin.php templates/page-menu.php templates/page-reservations.php templates/page-checkout.php assets/css/tokens.css assets/css/frontend.css languages/cafepresso-fa_IR.mo LICENSE "release-$VERSION.md"; do
	case "$listing" in
		*"cafepresso/$required"*) ok "required file $required present" ;;
		*) bad "required file $required missing" ;;
	esac
done
case "$listing" in *cafepresso/tests/*) bad "test files must not ship" ;; *) ok "tests excluded" ;; esac
case "$listing" in *"cafepress/"*) bad "theme files must not ship" ;; *) ok "no CafePress theme bundled" ;; esac
shipped="$(unzip -p "$ARCHIVE" cafepresso/cafepresso.php | sed -n "s/^ \* Version: *//p" | head -1 | tr -d '[:space:]')"
if [ "$shipped" = "$VERSION" ]; then ok "archive version is $VERSION"; else bad "archive version '$shipped' differs"; fi

( cd "$BUILD_DIR" && sha256sum "cafepresso-$VERSION.zip" > SHA256SUMS.txt )
{
	echo "CafePresso plugin $VERSION"
	echo "Commit:   $(cd "$ROOT" && git rev-parse --short HEAD)"
	echo "Tag:      $(cd "$ROOT" && git describe --tags --exact-match 2>/dev/null || echo '(not on a tag)')"
	echo "Built:    $(date -u '+%Y-%m-%d %H:%M UTC')"
	echo "PHP:      >= 7.4"
	echo "WordPress: >= 6.0"
	echo "WooCommerce: >= 7.0 (required)"
	echo
	cat "$BUILD_DIR/SHA256SUMS.txt"
} > "$BUILD_DIR/MANIFEST.txt"
ok "SHA256SUMS.txt and MANIFEST.txt written"

rm -rf "$BUILD_DIR/stage"
printf '\n'
ls -lh "$ARCHIVE"
printf '\nBuild result: %s passed, %s failed\n' "$PASS" "$FAIL"
[ "$FAIL" -eq 0 ]
