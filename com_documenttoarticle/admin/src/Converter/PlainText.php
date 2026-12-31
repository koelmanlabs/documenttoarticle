<?php

/**
 * @package    Document To Article
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Converter;

\defined('_JEXEC') or die;

/** Files that are nothing but text do not say which characters they use. */
final class PlainText
{
    /** @param string $other The encoding of a text that is not Unicode. */
    public static function decode(string $source, string $other = 'Windows-1252'): string
    {
        if (str_starts_with($source, "\xFF\xFE") || str_starts_with($source, "\xFE\xFF")) {
            $source = mb_convert_encoding($source, 'UTF-8', 'UTF-16');
        }

        // Text has no such characters, so this is another kind of file with the wrong name.
        if (str_contains($source, "\0")) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_NOT_A_DOCUMENT');
        }

        if (!mb_check_encoding($source, 'UTF-8')) {
            $source = mb_convert_encoding($source, 'UTF-8', $other);
        }

        return str_replace(["\r\n", "\r"], "\n", preg_replace('/^\x{FEFF}/u', '', $source) ?? $source);
    }
}
