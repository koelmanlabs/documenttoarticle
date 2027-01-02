# Manual of DocumentToArticle (DTA)

[Nederlandse versie](nl/handleiding.md) · [Frequently asked questions](faq.md)

- [Installing and updating](#installing-and-updating)
- [The dashboard](#the-dashboard)
- [Making an article](#making-an-article)
- [Several documents at once](#several-documents-at-once)
- [Adding a document to an existing article](#adding-a-document-to-an-existing-article)
- [Updating an article with a new version of the document](#updating-an-article-with-a-new-version-of-the-document)
- [Checking the images](#checking-the-images)
- [What comes along, per file type](#what-comes-along-per-file-type)
- [Scanned PDFs](#scanned-pdfs)
- [Options and permissions](#options-and-permissions)
- [Safety and privacy](#safety-and-privacy)
- [Uninstalling](#uninstalling)

## Installing and updating

1. Download `pkg_documenttoarticle-x.y.z.zip` from [Releases](https://github.com/koelmanlabs/documenttoarticle/releases).
2. Go to System > Install > Extensions and upload the file.

New versions appear under System > Update > Extensions. Versions before 1.3.0 do not look for updates; install the latest version over them by hand once.

## The dashboard

![The dashboard](images/dashboard.png)

Components > DocumentToArticle opens the dashboard. From there you make a new article, add a document to an existing one, or update an article. You also see the last articles made from a document, and the articles in which images are still missing. Articles made before version 1.4.0 are not in the first list.

Administrators also see whether the site is ready: which file types are on, how large a document can be, and whether images can be stored.

## Making an article

![Choosing a document](images/import.png)

1. Go to Components > DocumentToArticle and click **Make a new article**.
2. Choose a document and a category.
3. Leave the title empty to use the title in the document. If it has none, the name of the file is used.
4. Click **Convert document**.

The article opens in the normal edit screen. It is not published yet, so you can check it first.

![The article that was made](images/article.png)

## Several documents at once

![Three documents that became articles](images/many.png)

Choose more than one file on the same form. Hold Ctrl (or Cmd on a Mac) while you click the files, or drag them onto the field. Each document becomes an article in the category you chose, with the title from the document.

The documents are converted one by one. For each one the list shows a link to the article, or why it could not be converted. A document that fails does not stop the others. Keep the page open until it is done. With **Stop after this document** you can end earlier; articles that were already made stay.

## Adding a document to an existing article

**At the start or the end of the article**

1. Go to Components > DocumentToArticle and click **Add to an existing article**.
2. Choose the document and the article, and whether it goes at the start or at the end.
3. Click **Convert document**. The article opens with the document in it.
4. Check it and save. If you choose Close, the article stays as it was.

**In the middle of the text**

1. Open the article in the administrator area.
2. Put the cursor where the document has to go.
3. Click **Insert document** in the editor. In TinyMCE it is under **CMS Content**.
4. Choose the document and click **Insert**.
5. Save the article.

What was already there stays. The title of the document becomes a heading.

The images are stored on the site right away, also when you do not save the article afterwards. In that case, remove them in Media. Both ways only work in the administrator area, not when editing on the site itself.

## Updating an article with a new version of the document

Did the document change? Then you do not have to make a new article.

1. Go to Components > DocumentToArticle and click **Update an existing article**. For an article in the list on the dashboard you can also click **Update with a new version**.
2. Choose the new document and the article.
3. Click **Convert document**. The article opens with the new text instead of the old one.
4. Check it and save. If you choose Close, the old text stays.

- The title, category, tags and other settings of the article stay. So does its address.
- **Changes you made in the old text yourself are not in the new one.** Make them in the document, or make them again. If versions are on in the options of Articles, you can still find the old text under **Versions** after you save.
- Images that did not change are not stored again. Images you added in the screen for checking images with version 1.6.0 or later come back in the same place. Check them, because in a Word document the places of charts can shift.
- Images that are no longer used stay in the folder. Remove them in Media if you want.
- A "Read more" comes after the same number of paragraphs as before.

## Checking the images

![The screen for checking images](images/images.png)

If something is wrong with the images, this screen appears first. It shows images that are missing, whose file is gone, or that come from another website.

- Choose all missing files at once. They find their place by their name.
- Or choose a file for one image.
- Or skip it. The articles in which images are still missing are listed on the dashboard.

If you do not need an image, remove the text between square brackets in the article.

## What comes along, per file type

The article follows the style of your site. Fonts, colours and columns are left out on purpose.

### Word, LibreOffice and OpenOffice (.docx, .docm, .odt)

Headings, bold and italics, lists, tables, links, quotes, footnotes and pictures come along.

- **Headings** come from the styles in the document (Heading 1, Title). Without such styles, lines in larger letters are recognised too. That is a guess, so check them.
- **Formulas** become text on one line, such as x=(-b±√(b²-4ac))/2a.
- **The table of contents** is left out, because page numbers mean nothing on a website.
- **Charts, SmartArt and drawings** a browser cannot show are left out. Their place is marked, so that you can upload a screenshot.
- **Cropped photos** stay cropped if they are JPG or PNG. Other types, very large photos and some rotated photos come along whole, including the part that was cropped away.
- **Old .doc files** do not work. Save them as .docx or .odt first.

### PDF

A PDF only records which letters are where on the page. Headings, paragraphs, lists, tables, columns and footnotes are worked out from that. This usually goes well, but it is less certain than with Word. If you still have the original document, use that.

- Page numbers, page headers and footers, and the table of contents are left out.
- Charts and drawings come along as pictures.
- PDFs with a password, or with more than 1000 pages, are refused.

### Spreadsheets (.xlsx, .xlsm, .ods, .csv)

Every visible sheet becomes a table. With more than one sheet, its name is put above it.

- Of a formula, the last result comes along, written the way the cell shows it.
- Hidden sheets, rows and columns are left out, and so are empty ones.
- Charts, pictures, colours and borders do not come along.
- A table of more than 30,000 cells is refused. Save old .xls files as .xlsx first.

### Text (.txt)

An empty line starts a new paragraph. Lines with a dash, bullet or number become a list, short lines in capitals become headings, and lines with tabs become a table. Web addresses become links.

### Markdown (.md)

A Markdown file usually does not contain its pictures but points to them.

- A picture with a web address stays linked. You are told which websites they come from, because such a site can see who views your page and can remove the picture.
- A picture on the writer's computer cannot come along. You add it in the screen for checking images.

### Web pages (.html)

These are **off by default**, because they need the most care. An administrator can allow them under Options > File types. Scripts, menus, forms, embedded videos and hidden text are always left out. Pictures are usually in a folder next to the page; add them in the screen for checking images.

## Scanned PDFs

A scan is a photo of a page and contains no text. To read it, install `plg_documenttoarticle_ocr-x.y.z.zip` after DocumentToArticle. It is about 7.5 MB and switches itself on. Then choose a scanned PDF like any other.

- Your own browser reads the scan. That takes a few seconds per page.
- **Always check the result.** Letters and figures can be wrong. A message tells you which pages were recognised.
- Dutch and English are included. Handwriting does not work.
- Bold, italics and links are lost. Tables with lines come along; without lines it works from three rows.

If the file is too large for your server, raise `upload_max_filesize` and `post_max_size` in PHP.

## Options and permissions

Go to Components > DocumentToArticle > Options.

| Option | Default | What it does |
|---|---|---|
| File types | All on, except web pages (.html) | Which files people may convert. Other files are refused. |
| Category that is already chosen | None | Filled in on the form. You can still choose another one. |
| Access | Default of the site | Who can see new articles once they are published |
| "Read more" after this many paragraphs | 0 | Puts a "Read more" in new articles. 0 means none. |
| Look of tables | Plain | Stripes, lines or both. Needs a template that uses Bootstrap, such as Cassiopeia. |
| Scroll wide tables on small screens | No | Lets a wide table scroll sideways on a phone. Needs Bootstrap too. |
| Folder for images | `documents` | Folder inside `images`. Every document gets its own folder in it. |
| Largest width in pixels | 1600 | Wider photos are made smaller. 0 keeps every photo as it is. |

New articles are always unpublished. There is no option to change that.

Super Users and Administrators can use the extension right away. To let another group use it, give that group **Access Administration Interface** under Options > Permissions. Users also need the right to create articles in the category they choose.

## Safety and privacy

- The document itself is not kept on your site. For the dashboard, only the type of document, the date and the article are remembered.
- No document is sent to an outside service. A PDF does not even go to your own server: your browser reads it and only sends the text and pictures.
- Macros are never run or copied. You are told when they were left out.
- Damaged files and files made to attack a site are refused.
- Hidden data, such as the place where a photo was taken, is removed from JPG and PNG files. It is not removed from GIF and WebP files.
- Text between braces, such as `{loadposition x}`, can be run by Joomla plugins. You are warned when a document contains it.

This is not a virus scanner.

## Uninstalling

Go to System > Manage > Extensions, search for DocumentToArticle and uninstall the package. If you use the text recognition, uninstall that first. Your articles and their images stay.
