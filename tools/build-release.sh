#!/usr/bin/env bash
#
# Builds the release archives.
#
# Produces exactly what a shop owner installs, and nothing else:
#
#   release/cafe-core-<version>.zip     → upload via Plugins → Add New → Upload
#   release/cafepress-<version>.zip     → upload via Appearance → Themes → Add New
#   release/SHA256SUMS.txt              → checksums to publish beside the files
#   release/MANIFEST.txt                → version, commit and build time
#
# The output directory is `release/`, not `build/`: `build/` is a conventional
# name for throwaway output and is ignored by most tooling, while these two files
# are the deliverable and need to survive a cleanup.
#
# The zips are built from `git ls-files`, not from the working tree, so a stray
# .DS_Store, an editor backup or a half-finished file can never ship. `tests/`
# is excluded from the plugin: it is 420 KB of harness that a customer does not
# need and that would otherwise be reachable over HTTP.
#
# Usage:
#   tools/build-release.sh              # build both archives
#   tools/build-release.sh --check      # verify an existing build is complete
#   VERSION=1.0.1 tools/build-release.sh
#
# Requirements: bash, git, zip. Exit code 0 only when every check passes.

set -u -o pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
BUILD_DIR="${BUILD_DIR:-$ROOT/release}"
ZIP="${ZIP:-zip}"
CHECK_ONLY=0

for arg in "$@"; do
	case "$arg" in
		--check) CHECK_ONLY=1 ;;
		-h|--help)
			sed -n '2,26p' "$0"
			exit 0
			;;
		*)
			echo "Unknown argument: $arg" >&2
			exit 2
			;;
		*)
			;;
	esac
done

PASS=0
FAIL=0
say() { printf '  %s\n' "$*"; }
ok()  { PASS=$((PASS + 1)); printf '  \033[32mok\033[0m   %s\n' "$*"; }
bad() { FAIL=$((FAIL + 1)); printf '  \033[31mFAIL\033[0m %s\n' "$*"; }

command -v "$ZIP" >/dev/null 2>&1 || { echo "zip is required (apt-get install zip)." >&2; exit 1; }
command -v git >/dev/null 2>&1 || { echo "git is required." >&2; exit 1; }

# Version comes from the plugin header unless the caller overrides it. A tag and
# the shipped file disagreeing is a classic release bug, so they are compared.
VERSION="${VERSION:-$(sed -n "s/^ \* Version: *//p" "$ROOT/cafe-core/cafe-core.php" | head -1 | tr -d '[:space:]')}"
THEME_VERSION="$(sed -n "s/^Version: *//p" "$ROOT/cafepress/style.css" | head -1 | tr -d '[:space:]')"

printf '\nVersion\n'
if [ -n "$VERSION" ]; then ok "plugin version $VERSION"; else bad "no Version in the plugin header"; fi
if [ "$VERSION" = "$THEME_VERSION" ]; then
	ok "theme version matches ($THEME_VERSION)"
else
	bad "theme version $THEME_VERSION does not match the plugin's $VERSION"
fi

if [ "$CHECK_ONLY" -eq 1 ]; then
	printf '\nExisting archives\n'
	for pair in "cafe-core:$VERSION" "cafepress:$THEME_VERSION"; do
		slug="${pair%%:*}"
		ver="${pair##*:}"
		archive="$BUILD_DIR/$slug-$ver.zip"

		if [ -f "$archive" ]; then
			ok "$(basename "$archive") exists ($(wc -c <"$archive" | tr -d ' ') bytes)"
		else
			bad "$(basename "$archive") is missing — run without --check"
		fi
	done

	printf '\n'
	[ "$FAIL" -eq 0 ] && { echo "Build check: everything present."; exit 0; }
	echo "Build check: $FAIL problem(s)."
	exit 1
fi

rm -rf "$BUILD_DIR"
mkdir -p "$BUILD_DIR/stage"

# ---------------------------------------------------------------------------
# Stage from git, never from the working tree.
# ---------------------------------------------------------------------------
printf '\nStaging\n'

stage_package() {
	local slug="$1" dest="$2" exclude_re="$3"

	# `git ls-files -z` so a filename with a space cannot split into two paths.
	local listed=0

	while IFS= read -r -d '' file; do
		case "$file" in
			$exclude_re) continue ;;
		esac

		listed=$((listed + 1))

		# `git ls-files -- "$slug"` returns paths that already start with the slug
		# (`cafe-core/includes/...`), and the staging root *is* the slug — so the
		# prefix has to come off or the archive ends up nested `slug/slug/...`,
		# which WordPress reports as "the package could not be installed".
		rel="${file#"$slug"/}"

		mkdir -p "$dest/$(dirname "$rel")"
		cp "$ROOT/$file" "$dest/$rel"
	done < <(cd "$ROOT" && git ls-files -z -- "$slug")

	if [ "$listed" -gt 0 ]; then
		ok "$slug: $listed tracked files staged"
	else
		bad "$slug: nothing staged"
	fi
}

stage_package "cafe-core" "$BUILD_DIR/stage/cafe-core" 'cafe-core/tests/*'
stage_package "cafepress" "$BUILD_DIR/stage/cafepress" '^$'

# The licence has to travel with the code: both headers declare GPL-2.0. The
# release notes travel with it too, so someone who unzips by hand still sees the
# known gaps rather than only the feature list.
for pkg in cafe-core cafepress; do
	if [ -f "$ROOT/LICENSE" ]; then
		cp "$ROOT/LICENSE" "$BUILD_DIR/stage/$pkg/LICENSE"
		ok "$pkg: LICENSE included"
	else
		bad "$pkg: LICENSE missing from the repository root"
	fi

	if [ -f "$ROOT/docs/release-$VERSION.md" ]; then
		cp "$ROOT/docs/release-$VERSION.md" "$BUILD_DIR/stage/$pkg/RELEASE-NOTES.md"
		ok "$pkg: release notes included"
	else
		bad "$pkg: docs/release-$VERSION.md is missing"
	fi
done

# ---------------------------------------------------------------------------
# Package.
# ---------------------------------------------------------------------------
printf '\nPackaging\n'

if [ "$FAIL" -gt 0 ]; then
	echo
	echo "Refusing to build: staging is incomplete."
	exit 1
fi

( cd "$BUILD_DIR/stage" && "$ZIP" -qr "$BUILD_DIR/cafe-core-$VERSION.zip" cafe-core )
ok "cafe-core-$VERSION.zip"

( cd "$BUILD_DIR/stage" && "$ZIP" -qr "$BUILD_DIR/cafepress-$THEME_VERSION.zip" cafepress )
ok "cafepress-$THEME_VERSION.zip"

# ---------------------------------------------------------------------------
# Verify the archives, because a zip that exists is not a zip that works.
# ---------------------------------------------------------------------------
printf '\nVerifying\n'

verify() {
	local archive="$1" slug="$2" required="$3"

	if ! unzip -tq "$archive" >/dev/null 2>&1; then
		bad "$(basename "$archive"): archive is corrupt"
		return
	fi

	# The listing is captured once, deliberately. Piping it into `grep -q` looks
	# tidier but is wrong under `set -o pipefail`: grep exits the moment it finds
	# a match, unzip is killed by SIGPIPE, and the pipeline reports failure for a
	# file that is plainly there. That is exactly what this verifier did on its
	# first run — it flagged three present files as missing.
	local listing
	listing="$(unzip -Z1 "$archive")"

	local top
	top="$(printf '%s\n' "$listing" | head -1 | cut -d/ -f1)"

	if [ "$top" = "$slug" ]; then
		ok "$(basename "$archive"): single top-level $slug/ directory"
	else
		bad "$(basename "$archive"): WordPress expects one $slug/ directory, found $top"
	fi

	local missing=""
	for want in $required; do
		case "$listing" in
			*"$slug/$want"*) : ;;
			*) missing="$missing $want" ;;
		esac
	done

	if [ -z "$missing" ]; then
		ok "$(basename "$archive"): every required file present"
	else
		bad "$(basename "$archive"): missing$missing"
	fi
}

verify "$BUILD_DIR/cafe-core-$VERSION.zip" "cafe-core" "cafe-core.php uninstall.php includes/Core/Plugin.php includes/Core/Diagnostics.php templates/contact.php LICENSE RELEASE-NOTES.md"
verify "$BUILD_DIR/cafepress-$THEME_VERSION.zip" "cafepress" "style.css functions.php index.php theme.json screenshot.png LICENSE RELEASE-NOTES.md"

# A test harness must not be reachable over HTTP on the customer's site.
plugin_files="$(unzip -Z1 "$BUILD_DIR/cafe-core-$VERSION.zip")"

case "$plugin_files" in
	*cafe-core/tests/*) bad "the plugin archive ships tests/ (reachable over HTTP, 420 KB)" ;;
	*) ok "the plugin archive excludes tests/" ;;
esac

# Version consistency inside the archive, not just in the checkout.
shipped="$(unzip -p "$BUILD_DIR/cafe-core-$VERSION.zip" cafe-core/cafe-core.php | sed -n "s/^ \* Version: *//p" | head -1 | tr -d '[:space:]')"
if [ "$shipped" = "$VERSION" ]; then
	ok "the packaged plugin reports $VERSION"
else
	bad "the packaged plugin reports '$shipped', expected '$VERSION'"
fi

# ---------------------------------------------------------------------------
# Checksums and manifest.
# ---------------------------------------------------------------------------
printf '\nChecksums\n'

( cd "$BUILD_DIR" && sha256sum "cafe-core-$VERSION.zip" "cafepress-$THEME_VERSION.zip" > SHA256SUMS.txt )
ok "SHA256SUMS.txt written"

{
	echo "CafePress release $VERSION"
	echo "Commit:   $(cd "$ROOT" && git rev-parse --short HEAD)"
	echo "Tag:      $(cd "$ROOT" && git describe --tags --exact-match 2>/dev/null || echo '(not on a tag)')"
	echo "Built:    $(date -u '+%Y-%m-%d %H:%M UTC')"
	echo "PHP:      >= 7.4"
	echo "WordPress: >= 6.0"
	echo
	echo "cafe-core-$VERSION.zip    companion plugin — install first"
	echo "cafepress-$THEME_VERSION.zip    theme — install after the plugin"
	echo
	cat "$BUILD_DIR/SHA256SUMS.txt"
} > "$BUILD_DIR/MANIFEST.txt"

rm -rf "$BUILD_DIR/stage"

printf '\n'
ls -lh "$BUILD_DIR"/*.zip | awk '{printf "  %-40s %s\n", $9, $5}'

printf '\n----------------------------------------\n'
if [ "$FAIL" -eq 0 ]; then
	echo "Build result: $PASS passed, 0 failed"
	printf 'Archives in %s\n' "$BUILD_DIR"
	printf '%s\n' '----------------------------------------'
	exit 0
fi

echo "Build result: $PASS passed, $FAIL failed"
printf '%s\n' '----------------------------------------'
exit 1
