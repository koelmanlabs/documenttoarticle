<?php

/**
 * @package    DocumentToArticle
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;
use Joomla\Filesystem\Path;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Converter\ConversionException;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Converter\ImageCleaner;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Converter\Result;

/** Puts images in the images folder of Joomla: cut, made smaller, and without hidden data. */
final class ImageStorage
{
    /** Larger pictures need more memory to change than most websites have. */
    private const MAX_PIXELS = 40000000;

    /** Whether new images can be stored. */
    public static function isWritable(): bool
    {
        $root   = JPATH_ROOT . '/' . trim(ComponentHelper::getParams('com_media')->get('image_path', 'images'), '/');
        $base   = trim(preg_replace('#[^\w/-]+#', '', (string) ComponentHelper::getParams('com_documenttoarticle')->get('image_folder', 'documents')) ?? '', '/');
        $folder = $base !== '' && is_dir($root . '/' . $base) ? $root . '/' . $base : $root;

        return is_dir($folder) && is_writable($folder);
    }

    /**
     * Stores the images in a new folder.
     *
     * @param array<int, array{data: string, extension: string, crop?: ?array<string, mixed>}> $images
     *
     * @return array{0: string, 1: array<int, string>} The folder on the server, and the addresses for in the article.
     */
    public static function store(array $images, string $alias): array
    {
        $parameters = ComponentHelper::getParams('com_documenttoarticle');
        $root       = trim(ComponentHelper::getParams('com_media')->get('image_path', 'images'), '/');
        $base       = trim(preg_replace('#[^\w/-]+#', '', (string) $parameters->get('image_folder', 'documents')) ?? '', '/');
        $name       = trim(preg_replace('/[^a-z0-9-]+/', '', strtolower($alias)) ?? '', '-');
        $name       = trim(substr($name, 0, 60), '-') ?: 'document';
        $parent     = $root . ($base === '' ? '' : '/' . $base);
        $folder     = $parent . '/' . $name;

        for ($i = 2; file_exists(JPATH_ROOT . '/' . $folder); $i++) {
            $folder = $parent . '/' . $name . '-' . $i;
        }

        $path = Path::check(JPATH_ROOT . '/' . $folder);

        if (!Folder::create($path)) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_FOLDER');
        }

        $width     = (int) $parameters->get('image_width', 1600);
        $addresses = [];

        foreach ($images as $index => $image) {
            $file        = $name . '-' . ($index + 1) . '.' . $image['extension'];
            $orientation = $image['extension'] === 'jpg' ? ImageCleaner::orientation($image['data']) : 1;
            $data        = self::change($image['data'], $image['extension'], $width, $orientation === 1 ? $image['crop'] ?? null : null);

            if (file_put_contents($path . '/' . $file, ImageCleaner::clean($data, $image['extension'], $orientation)) === false) {
                Folder::delete($path);

                throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_FOLDER');
            }

            $addresses[$index] = $folder . '/' . $file;
        }

        return [$path, $addresses];
    }

    /**
     * Uses images that the website has already, instead of a second copy of them.
     *
     * @param string   $folder The folder on the server with the new images.
     * @param string[] $files  Images that are in the article now.
     */
    public static function reuse(string $html, string $folder, array $files): string
    {
        $known = [];

        foreach ($files as $file) {
            $known[sha1_file(JPATH_ROOT . '/' . $file)] ??= $file;
        }

        $address = trim(str_replace('\\', '/', substr($folder, \strlen(Path::clean(JPATH_ROOT)))), '/');

        foreach (Folder::files($folder) as $file) {
            $same = $known[sha1_file($folder . '/' . $file)] ?? null;

            if ($same !== null) {
                $html = str_replace('src="' . $address . '/' . $file . '"', 'src="' . Result::escape(str_replace('%2F', '/', rawurlencode($same))) . '"', $html);
                File::delete($folder . '/' . $file);
            }
        }

        if (!Folder::files($folder)) {
            Folder::delete($folder);
        }

        return $html;
    }

    /**
     * Cuts a picture like the document does, and makes a large one smaller. Gives back the original when that is not
     * possible or not needed.
     *
     * @param ?array<string, mixed> $crop
     */
    private static function change(string $data, string $extension, int $width, ?array $crop): string
    {
        $size  = getimagesizefromstring($data);
        $large = $width > 0 && $size[0] > $width;

        if (
            (!$large && !$crop) || $size[0] * $size[1] > self::MAX_PIXELS || !self::fits($size[0] * $size[1])
            || !\in_array($extension, ['jpg', 'png'], true) || !\function_exists('imagecreatefromstring')
        ) {
            return $data;
        }

        $image = @imagecreatefromstring($data);

        if (!$image) {
            return $data;
        }

        $cut  = $crop ? self::cut($image, $crop) : null;
        $image = $cut ?? $image;

        if ($width > 0 && imagesx($image) > $width) {
            $image = imagescale($image, $width, -1, IMG_BICUBIC) ?: $image;
        }

        ob_start();

        if ($extension === 'jpg') {
            imagejpeg($image, null, 85);
        } else {
            imagesavealpha($image, true);
            imagepng($image);
        }

        $changed = (string) ob_get_clean();

        // A picture that is cut must stay so, because what was cut off may not be meant for others.
        return $changed !== '' && ($cut || \strlen($changed) < \strlen($data)) ? $changed : $data;
    }

    /** Whether there is memory for a picture and a changed copy of it. Without, PHP would stop halfway. */
    private static function fits(int $pixels): bool
    {
        $limit = (int) HTMLHelper::_('number.bytes', (string) \ini_get('memory_limit'), '');

        return $limit <= 0 || memory_get_usage(true) + $pixels * 10 < $limit;
    }

    /** @param array<string, mixed> $crop How much to take from each side: a part of the picture, or a number of inches. */
    private static function cut(\GdImage $image, array $crop): ?\GdImage
    {
        [$x, $y]   = [imagesx($image), imagesy($image)];
        $density   = imageresolution($image) ?: [96, 96];
        $horizontal = $crop['inches'] ? $density[0] : $x;
        $vertical   = $crop['inches'] ? $density[1] : $y;

        $left   = (int) round($crop['left'] * $horizontal);
        $top    = (int) round($crop['top'] * $vertical);
        $width  = $x - $left - (int) round($crop['right'] * $horizontal);
        $height = $y - $top - (int) round($crop['bottom'] * $vertical);

        if ($width < 1 || $height < 1 || ($width === $x && $height === $y)) {
            return null;
        }

        imagealphablending($image, false);

        return imagecrop($image, ['x' => $left, 'y' => $top, 'width' => $width, 'height' => $height]) ?: null;
    }
}
