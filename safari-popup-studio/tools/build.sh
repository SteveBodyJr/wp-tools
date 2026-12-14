#!/usr/bin/env bash
# Builds the minified front-end assets, the translation template and the release zip.
# Usage: tools/build.sh /path/to/esbuild   (zip lands beside the plugin folder)
set -euo pipefail
ESBUILD="${1:?path to esbuild}"
cd "$(dirname "$0")/.."
SLUG=safari-popup-studio
VERSION=$(sed -n "s/^ \* Version: *//p" $SLUG.php | tr -d '[:space:]')

"$ESBUILD" public/js/popup.js --minify --target=es2017 --outfile=public/js/popup.min.js --log-level=warning
"$ESBUILD" public/css/popup.css --minify --loader:.css=css --outfile=public/css/popup.min.css --log-level=warning

find . -name '*.php' -not -path './tools/*' | sort | xgettext --language=PHP --from-code=UTF-8 --files-from=- \
	--keyword=__ --keyword=_e --keyword=esc_html__ --keyword=esc_html_e --keyword=esc_attr__ --keyword=esc_attr_e \
	--keyword=_x:1,2c --keyword=_n:1,2 --add-comments=translators: --package-name="Safari Popup Studio" \
	--package-version="$VERSION" --msgid-bugs-address="https://digitalbeavertz.com/" -o languages/$SLUG.pot

cd ..
rm -f $SLUG-$VERSION.zip
zip -rq -X $SLUG-$VERSION.zip $SLUG -x "$SLUG/tools/*" "$SLUG/docs/*" "$SLUG/.*" "*/.DS_Store"
unzip -tq $SLUG-$VERSION.zip
echo "Built $SLUG-$VERSION.zip ($(du -h $SLUG-$VERSION.zip | cut -f1))"
