#!/bin/sh
# Builds the package and writes updates/*.xml, which Joomla reads to find new versions.
#
# ./release.sh      only Document To Article
# ./release.sh ocr  the text recognition too; give it the same version number, as it goes in the same release
#
# Order for a new version: raise the <version> in the manifests, run this script, publish the GitHub release
# with exactly the files in dist/release, and only then push updates/*.xml to main. Joomla refuses a download
# whose checksum differs from the one in updates/*.xml.
set -e
cd "$(dirname "$0")"
./build.sh
mkdir -p dist/release updates

version() { sed -n 's:.*<version>\(.*\)</version>.*:\1:p' "$1"; }

# file, element, type, name, version, tag of the release, description, extra lines
write() {
	file="$1-$5.zip"
	cp "dist/$1.zip" "dist/release/$file"
	sum=$(sha256sum "dist/release/$file" | cut -d' ' -f1)
	cat > "updates/$1.xml" <<XML
<?xml version="1.0" encoding="UTF-8"?>
<updates>
	<update>
		<name>$4</name>
		<description>$7</description>
		<element>$2</element>
		<type>$3</type>
$8		<version>$5</version>
		<client>site</client>
		<infourl title="$4 $5">https://github.com/koelmanlabs/documenttoarticle/releases/tag/$6</infourl>
		<downloads>
			<downloadurl type="full" format="zip">https://github.com/koelmanlabs/documenttoarticle/releases/download/$6/$file</downloadurl>
		</downloads>
		<sha256>$sum</sha256>
		<tags>
			<tag>stable</tag>
		</tags>
		<maintainer>Koelmanlabs</maintainer>
		<maintainerurl>https://github.com/koelmanlabs</maintainerurl>
		<targetplatform name="joomla" version="[56]\.[0-9]+"/>
		<php_minimum>8.1</php_minimum>
	</update>
</updates>
XML
}

main=$(version pkg/pkg_documenttoarticle.xml)
write pkg_documenttoarticle pkg_documenttoarticle package 'Document To Article' "$main" "v$main" \
	'Turns a document, a PDF or a spreadsheet into a Joomla article.' ''

if [ "$1" = ocr ]; then
	[ "$(version plg_documenttoarticle_ocr/ocr.xml)" = "$main" ] || { echo "The versions differ" >&2; exit 1; }
	write plg_documenttoarticle_ocr ocr plugin 'Text Recognition for Document To Article' "$main" "v$main" \
		'Recognises the text in scanned PDFs.' '		<folder>documenttoarticle</folder>
'
fi
