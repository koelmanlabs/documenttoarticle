#!/bin/sh
# Builds dist/pkg_documenttoarticle.zip.
set -e
cd "$(dirname "$0")"
rm -rf dist && mkdir dist
for part in com_documenttoarticle plg_editors-xtd_documenttoarticle; do
	(cd "$part" && zip -qrX "../dist/$part.zip" .)
done
cp pkg/* dist/
(cd dist && zip -qX pkg_documenttoarticle.zip pkg_documenttoarticle.xml script.php com_*.zip plg_*.zip)
find dist -type f ! -name pkg_documenttoarticle.zip -delete
