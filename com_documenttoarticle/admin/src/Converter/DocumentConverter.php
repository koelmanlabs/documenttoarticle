<?php

/**
 * @package    Document To Article
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Converter;

\defined('_JEXEC') or die;

/** Finds out what kind of document a file is, and converts it. */
final class DocumentConverter
{
    /**
     * @param string $name      The name that the user gave the file.
     * @param bool   $takeTitle Whether to take a title above the text out of it, for the title of the article.
     * @param bool   $allowHtml Whether the administrator of the site allows web pages.
     */
    public static function convert(string $path, string $name = '', bool $takeTitle = true, ?NumberFormat $numbers = null, bool $allowHtml = false): Result
    {
        $result = self::read($path, $name ?: $path, new SheetConverter($numbers ?? new NumberFormat()), $allowHtml);

        if ($takeTitle) {
            $result->takeTitle();
        }

        return $result;
    }

    private static function read(string $path, string $name, SheetConverter $sheets, bool $allowHtml): Result
    {
        // Markdown is plain text, so only the name tells that it is.
        if (preg_match('/\.(md|markdown)$/i', $name)) {
            return (new MarkdownConverter())->convert((string) file_get_contents($path));
        }

        $start = (string) file_get_contents($path, false, null, 0, 8);

        // The format of Word before 2007, which is also how Word stores documents with a password.
        if ($start === "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_OLD_' . (preg_match('/\.xl\w+$/i', $name) ? 'EXCEL' : 'WORD'));
        }

        // Browsers read a PDF themselves, and send what is in it. A PDF gets here when that did not work.
        if (str_starts_with($start, '%PDF')) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_PDF_BROWSER');
        }

        if (preg_match('/\.csv$/i', $name) && !str_starts_with($start, "PK\x03\x04")) {
            return $sheets->csv((string) file_get_contents($path));
        }

        if (preg_match('/\.(html?|xhtml|txt)$/i', $name, $match) && !str_starts_with($start, "PK\x03\x04")) {
            $isText = strtolower($match[1]) === 'txt';

            if (!$isText && !$allowHtml) {
                throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_HTML_OFF');
            }

            return ($isText ? new TextConverter() : new HtmlConverter())->convert((string) file_get_contents($path));
        }

        $package = new Package($path);

        if ($package->text('mimetype') === PdfConverter::MIMETYPE) {
            $result = (new PdfConverter($package))->convert();
        } elseif (str_starts_with((string) $package->text('mimetype'), 'application/vnd.oasis.opendocument.text')) {
            $result = (new OdtConverter($package))->convert();
        } elseif (str_starts_with((string) $package->text('mimetype'), 'application/vnd.oasis.opendocument.spreadsheet')) {
            $result = $sheets->ods($package);
        } elseif ($package->has('xl/workbook.xml')) {
            $result = $sheets->xlsx($package);
        } elseif ($main = self::mainPart($package)) {
            $result = (new DocxConverter($package, $main))->convert();
        } else {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_NOT_A_DOCUMENT');
        }

        $result->hasMacros = $package->hasMacros();

        return $result;
    }

    private static function mainPart(Package $package): ?string
    {
        $relations = $package->xml('_rels/.rels');

        foreach ($relations ? $relations->documentElement->childNodes : [] as $node) {
            if ($node instanceof \DOMElement && str_ends_with($node->getAttribute('Type'), '/officeDocument')) {
                $target = ltrim($node->getAttribute('Target'), '/');

                // Spreadsheets and presentations are built the same way, but have no Word document inside.
                return str_starts_with($target, 'word/') && $package->has($target) ? $target : null;
            }
        }

        return null;
    }
}
