#!/usr/bin/env bash
# Builds an installable zip.
#   bin/build-zip.sh           -> dist/bounce-bridge-for-fluentcrm-<version>.zip         (with GitHub updater)
#   bin/build-zip.sh --wporg   -> dist/bounce-bridge-for-fluentcrm-<version>-wporg.zip   (no updater, with readme.txt)
set -euo pipefail

cd "$(dirname "$0")/.."
SLUG="bounce-bridge-for-fluentcrm"
VERSION="$(grep -m1 '^ \* Version:' "$SLUG.php" | awk '{print $3}')"
WPORG=0
[ "${1:-}" = "--wporg" ] && WPORG=1

if [ "$WPORG" = 1 ]; then OUT="dist/$SLUG-$VERSION-wporg.zip"; else OUT="dist/$SLUG-$VERSION.zip"; fi
STAGE="$(mktemp -d)"
mkdir -p "${STAGE:?}/$SLUG" dist
rm -f "${OUT:?}"

cp -R "$SLUG.php" uninstall.php LICENSE includes "${STAGE:?}/$SLUG/"
if [ "$WPORG" = 1 ]; then
  # WordPress.org forbids plugins that update themselves from another server.
  rm "${STAGE:?}/${SLUG:?}/includes/class-updater.php"
  cp readme.txt "${STAGE:?}/$SLUG/"
else
  cp README.md "${STAGE:?}/$SLUG/"
fi

(cd "${STAGE:?}" && zip -qr "$OLDPWD/$OUT" "$SLUG")
rm -rf "${STAGE:?}"
echo "Built $OUT"
