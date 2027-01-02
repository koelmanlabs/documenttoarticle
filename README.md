# DocumentToArticle

DocumentToArticle (DTA) is an extension for Joomla 5 and 6 that turns a document into an article. Choose a Word, LibreOffice or OpenOffice file, a PDF, a spreadsheet or a text file, and you get a clean Joomla article with headings, lists, tables, links and pictures.

![The dashboard](docs/images/dashboard.png)

## What it does

- Converts several documents at once, each into its own article.
- Makes a new article, or adds the document to an article that already exists.
- Updates an article when the document has changed.
- Reads `.docx`, `.docm`, `.odt`, `.pdf`, `.xlsx`, `.xlsm`, `.ods`, `.csv`, `.txt` and `.md`. Web pages (`.html`) work too, once an administrator allows them.
- Lets an administrator choose which file types are allowed.
- Saves the pictures from the document on your site, and helps you add the ones that are missing.
- Does the work on your own site and in your own browser. No document is sent to an outside service, and no account is needed.
- Speaks English and Dutch.

Text in scanned PDFs needs a separate add-on, [Text Recognition for DocumentToArticle](docs/manual.md#scanned-pdfs).

## Documentation

| English | Nederlands |
|---|---|
| [Manual](docs/manual.md) | [Handleiding](docs/nl/handleiding.md) |
| [Frequently asked questions](docs/faq.md) | [Veelgestelde vragen](docs/nl/veelgestelde-vragen.md) |

[Changes per version](CHANGELOG.md) · [For developers](docs/development.md) · [Reporting a security problem](SECURITY.md)

## Requirements

- Joomla 5.0 or later, or Joomla 6
- PHP 8.1 or later with the extensions zip and dom. With gd, large photos are made smaller.
- MySQL or MariaDB. PostgreSQL has not been tested.
- For PDFs: a recent browser. Tested in Chromium and Firefox, not in Safari.

## Installing

1. Download `pkg_documenttoarticle-x.y.z.zip` from [Releases](https://github.com/koelmanlabs/documenttoarticle/releases).
2. In Joomla, go to System > Install > Extensions and upload the file.
3. Go to Components > DocumentToArticle.

Later versions appear under System > Update > Extensions.

## Help

Look in the [frequently asked questions](docs/faq.md) first. Found a bug, or a document that does not convert well? [Open an issue](https://github.com/koelmanlabs/documenttoarticle/issues). Do not attach documents with private information: issues are public.

## Licence

GNU General Public License version 3 or later, see [LICENSE](LICENSE). The bundled libraries keep their own licences: [PDF.js](https://github.com/mozilla/pdf.js) (Apache-2.0), [Parsedown](https://github.com/erusev/parsedown) (MIT) and, in the text recognition, [Tesseract.js](https://github.com/naptha/tesseract.js) (Apache-2.0).
