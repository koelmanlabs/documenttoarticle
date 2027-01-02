# For developers

## Building

- `./build.sh` makes `dist/pkg_documenttoarticle.zip` and `dist/plg_documenttoarticle_ocr.zip`.
- `./release.sh` (or `./release.sh ocr`) also makes the files for a release and writes `updates/*.xml`. The order for a new version is at the top of that script.

## Design

- Every converter builds its result through `Converter/Result.php`, which writes each HTML tag itself. HTML in a document is never copied. Joomla's text filters apply as well.
- PDFs are read in the browser with PDF.js, so the server never opens one. The browser sends the text and pictures, and the server checks those as strictly as any other file.
- The server never fetches an address from a document.
- Limits against files made to exhaust a server: expanding XML and zip files, external entities (XXE), expanding tables, very long documents.

## Bundled libraries

| Library | Licence | Where |
|---|---|---|
| [Parsedown 1.8.0](https://github.com/erusev/parsedown) | MIT | `admin/src/Markdown`, only the header and namespace changed |
| [PDF.js 6.5.438](https://github.com/mozilla/pdf.js) | Apache-2.0 | `media/vendor/pdfjs`, from the npm package `pdfjs-dist` (`legacy/build`), renamed from `.mjs` to `.js` because not every web server serves `.mjs` correctly |
| [Tesseract.js 7.0.0](https://github.com/naptha/tesseract.js) | Apache-2.0 | text recognition plugin |
| [Tesseract language files](https://github.com/tesseract-ocr/tessdata_best) | Apache-2.0 | text recognition plugin, from `@tesseract.js-data/nld` and `eng` |

Apache-2.0 fits GPL version 3 but not version 2, so the whole is GPL version 3 or later.

## Tests

`tests/e2e.js`, `tests/dashboard.js` and `tests/ocr.js` go through the screens of a test site with Playwright. What they need is at the top of each file. The test documents are not in this repository, because some belong to others.

Version 1.6.0 was tested on Joomla 5.0.0 with PHP 8.1 in a subfolder, and on 5.4 and 6.2 with PHP 8.3, with the editors TinyMCE, CodeMirror and None.

Conversion was also tested outside Joomla:

- 152 public files saved by Microsoft Word (2007 to 2016 and later), compared word by word with pandoc
- files made by LibreOffice 24.2 and Apache OpenOffice 4.1.17, with and without macros and passwords
- more than 1,100 test PDFs of PDF.js and Apache POI, some damaged on purpose
- 351 Excel files of Apache POI, compared cell by cell with LibreOffice
- 250 generated texts and 200 generated spreadsheets, and files from the test sets of Apache Tika and ODF Toolkit

Not tested: Safari, paper from a real scanner, PostgreSQL.
