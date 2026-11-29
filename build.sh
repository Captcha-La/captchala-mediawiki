#!/usr/bin/env bash
#
# Build the release ZIP for the CaptchaLa MediaWiki extension:
# release/mediawiki-<version>.zip containing Captchala/ (extension.json,
# includes/, i18n/, vendor/ with the CaptchaLa PHP SDK), ready to extract
# into extensions/.
#
# The SDK comes from Packagist, or from a local checkout when
# CAPTCHALA_SDK_PATH is set (composer path repository, for pre-release
# builds). The build refuses a captchala-php older than 1.2.8.
#
#   ./build.sh
#   CAPTCHALA_SDK_PATH=/path/to/captchala-php ./build.sh
#
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
VERSION="${VERSION:-$(cat "$HERE/VERSION" 2>/dev/null || cat "$HERE/../VERSION")}"
OUT_DIR="$HERE/release"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT

rm -rf "$OUT_DIR"
mkdir -p "$OUT_DIR" "$STAGE/Captchala"
cp -R "$HERE/extension.json" "$HERE/composer.json" "$HERE/includes" "$HERE/i18n" "$HERE/README.md" "$STAGE/Captchala/"

(
    cd "$STAGE/Captchala"
    if [[ -n "${CAPTCHALA_SDK_PATH:-}" ]]; then
        cp composer.json composer.json.orig
        composer config repositories.captchala-sdk \
            "{\"type\":\"path\",\"url\":\"${CAPTCHALA_SDK_PATH}\",\"options\":{\"symlink\":false,\"versions\":{\"captchala/captchala-php\":\"1.2.9\"}}}"
        composer update --no-dev --no-interaction --no-progress --optimize-autoloader
        mv composer.json.orig composer.json
    else
        composer update --no-dev --no-interaction --no-progress --optimize-autoloader
    fi
)
rm -f "$STAGE/Captchala/composer.lock" "$STAGE/Captchala/vendor/composer/installed.json"
# A local SDK checkout (CAPTCHALA_SDK_PATH) is mirrored whole: keep only the library.
rm -rf "$STAGE/Captchala/vendor/captchala/captchala-php/vendor" "$STAGE/Captchala/vendor/captchala/captchala-php/tests" "$STAGE/Captchala/vendor"/captchala/captchala-php/README*.md "$STAGE/Captchala/vendor"/captchala/captchala-php/CHANGELOG*.md
# Require captchala/captchala-php 1.2.8 or newer in the bundled vendor/.
SDK_VERSION="$(php -r '$i = require $argv[1]; echo ltrim($i["versions"]["captchala/captchala-php"]["pretty_version"] ?? "", "v");' "$STAGE/Captchala/vendor/composer/installed.php")"
if ! php -r 'exit(version_compare($argv[1], "1.2.8", ">=") ? 0 : 1);' "$SDK_VERSION"; then
    echo "bundled captchala-php (${SDK_VERSION:-unknown}) is older than 1.2.8; aborting" >&2
    exit 1
fi
find "$STAGE/Captchala/vendor" -mindepth 3 -maxdepth 3 \
    \( -name tests -o -name phpunit.xml -o -name phpunit.xml.dist -o -name composer.lock \) \
    -exec rm -rf {} +

( cd "$STAGE" && zip -qr "$OUT_DIR/mediawiki-${VERSION}.zip" Captchala )
echo "==> wrote $OUT_DIR/mediawiki-${VERSION}.zip"
ls -lh "$OUT_DIR/mediawiki-${VERSION}.zip"
