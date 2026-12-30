#!/bin/sh
# Builds dist/com_documenttoarticle.zip.
set -e
cd "$(dirname "$0")"
rm -rf dist && mkdir dist
(cd com_documenttoarticle && zip -qrX ../dist/com_documenttoarticle.zip .)
