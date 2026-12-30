<?php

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

        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded   = $source !== '' && $document->loadXML($source, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        // Office files never carry a DTD, so one means somebody is trying something.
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

        $data = stream_get_contents($stream, $limit + 1);
        fclose($stream);
        $this->read += \strlen((string) $data);

        if ($data === false || \strlen($data) > $limit || $this->read > self::MAX_TOTAL) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_TOO_LARGE');
        }

        return $data;
    }
}
