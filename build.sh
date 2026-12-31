#!/bin/sh
# Builds dist/pkg_documenttoarticle.zip, and dist/plg_documenttoarticle_ocr.zip with the text recognition.
set -e
cd "$(dirname "$0")"
rm -rf dist && mkdir dist
for part in com_documenttoarticle plg_editors-xtd_documenttoarticle; do
	(cd "$part" && zip -qrX "../dist/$part.zip" .)
done
cp pkg/* LICENSE dist/
(cd dist && zip -qX pkg_documenttoarticle.zip pkg_documenttoarticle.xml script.php LICENSE com_*.zip plg_*.zip)
(cd plg_documenttoarticle_ocr && zip -qrX ../dist/plg_documenttoarticle_ocr.zip .)
(cd dist && zip -qX plg_documenttoarticle_ocr.zip LICENSE)
find dist -type f ! -name pkg_documenttoarticle.zip ! -name plg_documenttoarticle_ocr.zip -delete
