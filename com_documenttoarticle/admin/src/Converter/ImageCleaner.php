<?php

/**
 * @package    Document To Article
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Converter;

\defined('_JEXEC') or die;

/**
 * Takes everything out of a JPG or PNG that is not needed to show it, without changing the picture.
 *
 * Phones write in a photo where it was taken, and that does not belong on a website. Text and data
 * behind the picture go as well.
 */
final class ImageCleaner
{
    public static function clean(string $data, string $extension, int $orientation = 1): string
    {
        return match ($extension) {
            'jpg'   => self::jpeg($data, $orientation) ?? $data,
            'png'   => self::png($data) ?? $data,
            default => $data,
        };
    }

    /** How a browser must turn the photo: 1 is not, 2 to 8 are the values of the Exif standard. */
    public static function orientation(string $data): int
    {
        foreach (self::segments($data) ?? [] as [$marker, $segment]) {
            if ($marker !== 0xE1 || substr($segment, 4, 6) !== "Exif\0\0") {
                continue;
            }

            $tiff  = substr($segment, 10);
            $big   = str_starts_with($tiff, 'MM');
            $short = static fn (int $at): int => unpack($big ? 'n' : 'v', substr($tiff, $at, 2) . "\0\0")[1];
            $start = unpack($big ? 'N' : 'V', substr($tiff, 4, 4) . "\0\0\0\0")[1];

            for ($i = 0, $count = min(200, $short($start)); $i < $count; $i++) {
                if ($short($start + 2 + 12 * $i) === 0x0112) {
                    $value = $short($start + 10 + 12 * $i);

                    return $value >= 1 && $value <= 8 ? $value : 1;
                }
            }
        }

        return 1;
    }

    private static function jpeg(string $data, int $orientation): ?string
    {
        $segments = self::segments($data);

        if ($segments === null) {
            return null;
        }

        $clean = "\xFF\xD8";

        if ($orientation > 1) {
            // Exif with one value: how to turn the photo.
            $exif   = "Exif\0\0MM\0*\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0" . \chr($orientation) . "\0\0\0\0\0\0";
            $clean .= "\xFF\xE1" . pack('n', \strlen($exif) + 2) . $exif;
        }

        foreach ($segments as [$marker, $segment]) {
            // Keep the colour profile (APP2) and the colour space (APP14) of the application data, and drop comments.
            $keep = match (true) {
                $marker === 0xE2                     => str_starts_with(substr($segment, 4), "ICC_PROFILE\0"),
                $marker === 0xE0, $marker === 0xEE   => true,
                $marker > 0xE0 && $marker <= 0xEF    => false,
                default                              => $marker !== 0xFE,
            };

            $clean .= $keep ? $segment : '';
        }

        return $clean . "\xFF\xD9";
    }

    /**
     * The parts between the start and the end of the picture. Null when this is not a complete JPG.
     *
     * @return array<int, array{0: int, 1: string}>|null
     */
    private static function segments(string $data): ?array
    {
        $length   = \strlen($data);
        $segments = [];

        for ($at = 2; $at + 4 <= $length || substr($data, $at, 2) === "\xFF\xD9"; $at = $end) {
            if ($data[$at] !== "\xFF") {
                return null;
            }

            $marker = \ord($data[$at + 1]);

            if ($marker === 0xD9) {
                return $segments;
            }

            if ($marker === 0xFF) {
                $end = $at + 1;
                continue;
            }

            $size = unpack('n', $data, $at + 2)[1];
            $end  = $at + 2 + $size;

            if ($size < 2 || $end > $length) {
                return null;
            }

            // The picture itself follows, up to the next marker that is not part of it.
            if ($marker === 0xDA) {
                do {
                    $end = strpos($data, "\xFF", $end);

                    if ($end === false || $end + 1 >= $length) {
                        return null;
                    }

                    $next = \ord($data[$end + 1]);
                    $more = $next === 0 || $next === 0xFF || ($next >= 0xD0 && $next <= 0xD7);
                    $end += $more ? ($next === 0xFF ? 1 : 2) : 0;
                } while ($more);
            }

            $segments[] = [$marker, substr($data, $at, $end - $at)];
        }

        return null;
    }

    private static function png(string $data): ?string
    {
        $clean  = substr($data, 0, 8);
        $length = \strlen($data);

        for ($at = 8; $at + 12 <= $length; $at += $size) {
            $size = unpack('N', $data, $at)[1] + 12;
            $type = substr($data, $at + 4, 4);

            if ($at + $size > $length) {
                return null;
            }

            if (!\in_array($type, ['tEXt', 'zTXt', 'iTXt', 'eXIf', 'tIME'], true)) {
                $clean .= substr($data, $at, $size);
            }

            if ($type === 'IEND') {
                return $clean;
            }
        }

        return null;
    }
}
