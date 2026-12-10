#!/usr/bin/env bash
# Hardened unified WordPress plugin release script.
# Validates version/readme parity, lint, and .distignore packaging, commits cleanly,
# tags vX.Y.Z, pushes branch + tag, and lets GitHub Actions deploy.yml publish BOTH
# WordPress.org SVN and the GitHub Release (byte-identical ZIP, zero race conditions).

set -euo pipefail

DRY_RUN=false
if [[ "${1:-}" == "--dry-run" ]]; then
  DRY_RUN=true
fi

if [[ ! -f "readme.txt" ]]; then
  echo "ERROR: readme.txt not found in $(pwd)" >&2
  exit 1
fi

if [[ ! -f ".distignore" ]]; then
  echo "ERROR: .distignore missing — refusing to release without packaging exclusions." >&2
  exit 1
fi

# 1. Privacy email guard
GIT_EMAIL="$(git config user.email || true)"
if [[ "$GIT_EMAIL" != *"@users.noreply.github.com" ]]; then
  echo "ERROR: git user.email is '$GIT_EMAIL'. Set repo-local noreply email first:" >&2
  echo "  git config user.email '454862+MervinPraison@users.noreply.github.com'" >&2
  exit 1
fi

# 2. Detect main plugin PHP file & version
MAIN_FILE=""
for f in *.php; do
  if grep -qE '^[[:space:]]*\*?[[:space:]]*Plugin Name:' "$f" 2>/dev/null; then
    MAIN_FILE="$f"
    break
  fi
done
if [[ -z "$MAIN_FILE" ]]; then
  echo "ERROR: Could not locate main plugin PHP file with 'Plugin Name:' header." >&2
  exit 1
fi

VERSION="$(grep -m1 -E '^[[:space:]]*\*?[[:space:]]*Version:' "$MAIN_FILE" | sed -E 's/.*Version:[[:space:]]*([0-9]+\.[0-9]+\.[0-9]+).*/\1/' | tr -d '\r')"
if [[ ! "$VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
  echo "ERROR: Version '$VERSION' in $MAIN_FILE is not strict 3-segment semver (X.Y.Z)." >&2
  exit 1
fi

STABLE_TAG="$(grep -m1 -E '^Stable tag:' readme.txt | sed -E 's/^Stable tag:[[:space:]]*//' | tr -d '\r')"
if [[ "$STABLE_TAG" != "$VERSION" ]]; then
  echo "ERROR: readme.txt Stable tag ($STABLE_TAG) != $MAIN_FILE Version ($VERSION). Align before releasing." >&2
  exit 1
fi

CHANGELOG_HEADINGS="$(grep -ciE '^==[[:space:]]*Changelog[[:space:]]*==' readme.txt || true)"
if [[ "$CHANGELOG_HEADINGS" -ne 1 ]]; then
  echo "ERROR: Expected exactly 1 '== Changelog ==' heading in readme.txt, found $CHANGELOG_HEADINGS." >&2
  exit 1
fi

if ! grep -qE "^=[[:space:]]*${VERSION}[[:space:]]*=" readme.txt; then
  echo "ERROR: Missing '= ${VERSION} =' changelog entry in readme.txt." >&2
  exit 1
fi

# 3. Clean working tree check & branch check
BRANCH="$(git rev-parse --abbrev-ref HEAD)"
if [[ "$BRANCH" != "main" && "$BRANCH" != "master" ]]; then
  echo "ERROR: Must release from main/master (currently on '$BRANCH')." >&2
  exit 1
fi

if [[ -n "$(git status --porcelain)" ]]; then
  echo "ERROR: Working tree is dirty. Commit or stash all changes before running release.sh." >&2
  git status --short >&2
  exit 1
fi

TAG="v${VERSION}"
if git rev-parse "$TAG" >/dev/null 2>&1; then
  echo "ERROR: Tag '$TAG' already exists locally. Never re-tag a published version; bump to a new patch version." >&2
  exit 1
fi

# 4. PHP syntax lint
echo "Running PHP syntax lint..."
while IFS= read -r -d '' phpfile; do
  php -l "$phpfile" >/dev/null
done < <(find . -name '*.php' -not -path './.git/*' -not -path './vendor/*' -not -path './node_modules/*' -print0)

# 5. Staging & .distignore leak check (non-mutating temp dir)
STAGE_DIR="$(mktemp -d)"
trap 'rm -rf "$STAGE_DIR"' EXIT
rsync -rc --exclude-from=.distignore ./ "$STAGE_DIR/"

LEAKS="$(find "$STAGE_DIR" -maxdepth 2 \( -name '.*' -o -name '*.sh' -o -name 'AGENTS.md' -o -name 'mkdocs.yml' -o -name 'aiui*.yaml' -o -name 'docs' -o -name 'tests' \) ! -path "$STAGE_DIR" || true)"
if [[ -n "$LEAKS" ]]; then
  echo "ERROR: Forbidden dev/hidden files leaked through .distignore:" >&2
  echo "$LEAKS" >&2
  exit 1
fi

# 6. Check empty .wordpress-org trap
if [[ -d ".wordpress-org" ]]; then
  IMG_COUNT="$(find .wordpress-org -maxdepth 1 -type f \( -name '*.png' -o -name '*.jpg' -o -name '*.svg' \) | wc -l | tr -d ' ')"
  if [[ "$IMG_COUNT" -eq 0 ]]; then
    echo "ERROR: .wordpress-org/ exists with 0 image files — 10up rsync --delete would wipe live SVN assets!" >&2
    exit 1
  fi
fi

echo "Pre-flight PASSED: $MAIN_FILE v$VERSION on branch '$BRANCH' (tag $TAG)."
if [[ "$DRY_RUN" == true ]]; then
  echo "[DRY RUN] Staged file count: $(find "$STAGE_DIR" -type f | wc -l | tr -d ' ')"
  echo "[DRY RUN] No git tags created and nothing pushed."
  exit 0
fi

git tag -a "$TAG" -m "Release $TAG"
git push origin "$BRANCH"
git push origin "$TAG"

echo "Pushed $BRANCH and tag $TAG. GitHub Actions deploy.yml now handles WordPress.org SVN + GitHub Release."
if command -v gh >/dev/null 2>&1; then
  echo "Monitor deployment with: gh run watch"
fi
