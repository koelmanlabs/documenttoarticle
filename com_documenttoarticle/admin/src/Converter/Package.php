<?php

/**
 * @package    Document To Article
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Converter;

\defined('_JEXEC') or die;

/** Reads parts of a .docx or .odt file, which are both zip archives, without unpacking to disk. */
final class Package
{
    private const MAX_XML   = 20 * 1024 * 1024;
    private const MAX_IMAGE = 25 * 1024 * 1024;
    private const MAX_TOTAL = 200 * 1024 * 1024;

    private \ZipArchive $zip;

    private int $read = 0;

    public function __construct(string $path)
    {
        $this->zip = new \ZipArchive();

        if ($this->zip->open($path, \ZipArchive::RDONLY) !== true) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_NOT_A_DOCUMENT');
        }
    }

    public function has(string $name): bool
    {
        return $this->zip->locateName($name) !== false;
    }

    /** Whether a file in the archive has a name that matches the pattern. */
    public function contains(string $pattern): bool
    {
        for ($i = 0; $i < $this->zip->numFiles; $i++) {
            if (preg_match($pattern, (string) $this->zip->getNameIndex($i))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the file has macros, scripts or ActiveX controls. The converter never reads those,
     * so they cannot do anything, but the user should know that they are gone.
     */
    public function hasMacros(): bool
    {
        for ($i = 0; $i < $this->zip->numFiles; $i++) {
            $name = (string) $this->zip->getNameIndex($i);

            // LibreOffice and OpenOffice also write lists of macros (script-lb.xml, script-lc.xml) when there are none.
            if (
                preg_match('#(^|/)(vbaProject\.bin|vbaData\.xml)$|(^|/)activeX/|^Scripts/.*[^/]$#i', $name)
                || preg_match('#^(Basic|Dialogs)/[^/]+/(?!(script|dialog)-l[bc]\.xml$)[^/]+$#', $name)
            ) {
                return true;
            }
        }

        return false;
    }

    public function image(string $name): ?string
    {
        return $this->read($name, self::MAX_IMAGE);
    }

    public function text(string $name): ?string
    {
        return $this->read($name, self::MAX_XML);
    }

    public function xml(string $name): ?\DOMDocument
    {
        $source = $this->read($name, self::MAX_XML);

        if ($source === null) {
            return null;
        }

        // OpenOffice puts the name of a public DTD above formulas. Nothing in it is needed, so it goes without being read.
        $source = preg_replace('/^(<\?xml[^<>]*\?>\s*)<!DOCTYPE\s+[\w:]+\s+PUBLIC\s+"[^"<>\[\]]*"\s+"[^"<>\[\]]*"\s*>/', '$1', $source) ?? $source;

        // Other Office files never have a DTD, so one means that somebody is trying something. Look before reading it.
        if (stripos($source, '<!DOCTYPE') !== false || stripos($source, '<!ENTITY') !== false) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_DAMAGED');
        }

        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded   = $source !== '' && $document->loadXML($source, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        // Look again, because the text can be in an encoding in which the check above sees nothing.
        if (!$loaded || $document->doctype !== null) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_DAMAGED');
        }

        return $document;
    }

    private function read(string $name, int $limit): ?string
    {
        $stat = $this->zip->statName($name);

        if ($stat === false) {
            return null;
        }

        if (($stat['encryption_method'] ?? 0) !== 0) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_PASSWORD');
        }

        // The size in the archive can lie, so stop reading at the limit as well.
        $stream = $stat['size'] > $limit ? false : $this->zip->getStream($name);

        if ($stream === false) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_TOO_LARGE');
        }

        // PHP warns about a damaged file; the check of the length below handles that.
        $data = @stream_get_contents($stream, $limit + 1);
        fclose($stream);
        $this->read += \strlen((string) $data);

        if ($data === false || \strlen($data) > $limit || $this->read > self::MAX_TOTAL) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_TOO_LARGE');
        }

        if (\strlen($data) !== $stat['size']) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_DAMAGED');
        }

        return $data;
    }
}
