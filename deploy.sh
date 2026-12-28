#!/usr/bin/env bash
# Installs a tagged version of this plugin on the site, e.g.: ./deploy.sh v0.1.1
#
# Run it from this private copy of the repo (outside the web folder). It builds a zip of the tag with the
# folder name WordPress expects and installs it with WP-CLI, replacing the current version. The plugin
# stays active. docs/, README.md and this script are left out of the zip (see .gitattributes).
#
# Set WP_PATH if the site isn't at ../public relative to this folder.
set -euo pipefail

TAG="${1:-}"
if [[ -z "$TAG" ]]; then
	echo "Usage: $0 <tag>   (e.g. $0 v0.1.1)" >&2
	exit 1
fi

REPO_DIR="$(cd "$(dirname "$0")" && pwd)"
WP_PATH="${WP_PATH:-$(cd "$REPO_DIR/../../public" 2>/dev/null && pwd || true)}"
SLUG="en-gf-tweaks"

if [[ -z "$WP_PATH" || ! -f "$WP_PATH/wp-config.php" && ! -f "$WP_PATH/../wp-config.php" ]]; then
	echo "Can't find the WordPress site. Run with WP_PATH=/path/to/site $0 $TAG" >&2
	exit 1
fi

cd "$REPO_DIR"
git fetch --tags --quiet origin

if ! git rev-parse -q --verify "refs/tags/$TAG" >/dev/null; then
	echo "Tag $TAG not found. Available: $(git tag --sort=-v:refname | head -5 | tr '\n' ' ')" >&2
	exit 1
fi

# The version in the plugin header must match the tag, so WordPress shows the right version.
HEADER_VERSION="$(git show "$TAG:$SLUG.php" | sed -n 's/^ \* Version:[[:space:]]*//p' | tr -d '[:space:]')"
if [[ "v$HEADER_VERSION" != "$TAG" ]]; then
	echo "Tag $TAG but the plugin header says Version: $HEADER_VERSION. Fix the version before tagging." >&2
	exit 1
fi

ZIP="$(mktemp -d)/$SLUG.zip"
trap 'rm -rf "$(dirname "$ZIP")"' EXIT

git archive --prefix="$SLUG/" -o "$ZIP" "$TAG"

echo "Installing $SLUG $TAG on $WP_PATH"
wp plugin install "$ZIP" --force --path="$WP_PATH"
wp plugin get "$SLUG" --field=version --path="$WP_PATH"
