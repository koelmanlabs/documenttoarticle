# Frequently asked questions about DocumentToArticle (DTA)

[Nederlandse versie](nl/veelgestelde-vragen.md) · [Manual](manual.md)

## Before you install

**Is my document sent to another company?**
No. Everything happens on your own site and in your own browser. The only outside contact is the update check that Joomla does for extensions.

**Do I need an account or a key?**
No.

**Does it need Word or LibreOffice on the server?**
No. Ordinary web hosting with PHP 8.1 is enough.

**Does it work on Joomla 3 or 4?**
No, on Joomla 5 and 6.

**Is there a risk for my existing articles?**
A new article is never published by itself. When you insert a document, what was already there stays, and nothing changes until you save.

## Using it

**Which file gives the best result?**
The original Word, LibreOffice or OpenOffice file. Use a PDF only when you no longer have the original.

**The title of my article is the name of the file. Why?**
The document has no title that could be recognised. Fill in a title yourself when you import, or give the first line the style Title or Heading 1.

**My headings became ordinary text.**
Give them the style Heading 1, 2 or 3 in the document. As soon as a document has one real heading, lines in larger letters are no longer turned into headings.

**Why did my fonts and colours disappear?**
On purpose. The article follows the style of your site, so that all your articles look alike.

**An image is missing.**
Go to Components > DocumentToArticle and click the article in the list of missing images. There you can still add it.

**Can I convert several documents at once?**
Yes. Choose more than one file, and each document becomes an article. To an existing article you add one document at a time.

**Can I move an old website made of HTML pages to Joomla?**
DocumentToArticle is made for documents. It can read a single web page, but that is off by default and has to be allowed by an administrator. For a whole website, have a look at [HTML 2 Articles](https://extensions.joomla.org/extension/html-2-articles/) by Barnaby Dixon. That paid extension for Joomla 5 and 6 is made for this and imports many pages at once. We have no ties with it and have not tested it.

**Can visitors or authors use it on the front of the site?**
No, only in the administrator area.

**How do I put a document in an article that already exists?**
Go to Components > DocumentToArticle and click Add to an existing article. To put it in the middle of the text, use the button Insert document in the editor.

**My document has changed. Do I have to make a new article?**
No. Choose Update an existing article on the dashboard. The article gets the new text and keeps its title, address and settings. Changes you made in the old text yourself are lost.

**I do not see the button Insert document.**
In TinyMCE it is under CMS Content. If it is not there, check that you have permission to use DocumentToArticle, and that the plugin "Button - DocumentToArticle" is enabled under System > Manage > Plugins.

**Where are the images?**
In `images/documents`, in a folder with the name of the article. You can choose another folder under Options.

## Messages

**The file is too large.**
Your server sets this limit. Ask your host to raise `upload_max_filesize` and `post_max_size`, or make the photos in the document smaller.

**This is an old Word document (.doc).**
Open it in Word or LibreOffice and save it as .docx.

**The document has a password.**
Save it without a password first.

**Files of this type are switched off on this website.**
An administrator can allow them under Options > File types. Web pages (.html) are off by default.

**This PDF probably is a scan.**
Install [Text Recognition for DocumentToArticle](manual.md#scanned-pdfs), or use the original document.

**The document contains text between braces.**
Joomla plugins can act on text such as `{loadposition x}`. Check that it is meant to be there.

## Scans

**Which languages can it read?**
Dutch and English. You can add another language by putting its file, such as `deu.traineddata.gz`, in `media/plg_documenttoarticle_ocr/languages`. This has not been tested, and every language makes it slower.

**The text is full of mistakes.**
Scan again at 300 dpi, straight and with enough contrast. Handwriting cannot be read.

**It is slow.**
Your own computer does the work. Keep the tab open until it is done.

## Problems

**My document does not convert well. What can I do?**
[Open an issue](https://github.com/koelmanlabs/documenttoarticle/issues) and say which program made the document and what goes wrong. If you can, add a small example. Issues are public, so do not attach anything private.

**Joomla says it cannot check for updates.**
Your server must be able to reach raw.githubusercontent.com and github.com. You can always download a new version from [Releases](https://github.com/koelmanlabs/documenttoarticle/releases) and install it over the old one.

**I found a security problem.**
Do not open an issue. See [Reporting a security problem](../SECURITY.md).
