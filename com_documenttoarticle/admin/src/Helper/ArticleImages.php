<?php

/**
 * @package    DocumentToArticle
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Helper;

\defined('_JEXEC') or die;

use Koelmanlabs\Component\Documenttoarticle\Administrator\Converter\Result;

/** Finds images in the text of an article that are missing or that come from another website, and replaces them. */
final class ArticleImages
{
    private const MARKED = '#<span\b[^>]*\bdata-document-image="([^"]*)"[^>]*>(.*?)</span>#s';
    private const IMAGE  = '#<img\b[^>]*\bsrc="([^"]*)"[^>]*>#';
    private const SOURCE = '#\bdata-document-source="(\w+)"#';

    /**
     * @return array<string, array{type: string, name: string, address: string}> The type is missing (never was there),
     *                                                                           broken (file is gone) or remote.
     */
    public static function find(string $html): array
    {
        $found = [];

        preg_match_all(self::MARKED, $html, $marked);
        preg_match_all(self::IMAGE, $html, $images);

        foreach ($marked[1] as $value) {
            $name                          = self::decode($value);
            $found[self::key('m', $value)] = ['type' => 'missing', 'name' => $name, 'address' => ''];
        }

        foreach ($images[1] as $value) {
            $address = self::decode($value);
            // Joomla writes the size of an image behind a #.
            $path    = explode('?', explode('#', $address)[0])[0];

            if (preg_match('#^(https?:)?//#i', $address)) {
                $found[self::key('i', $value)] = ['type' => 'remote', 'name' => basename($path), 'address' => $address];
            } elseif (preg_match('#^/?([\w-][^:]*)$#', $path, $match) && !str_contains($path, '..') && !is_file(JPATH_ROOT . '/' . rawurldecode($match[1]))) {
                $found[self::key('i', $value)] = ['type' => 'broken', 'name' => basename(rawurldecode($path)), 'address' => ''];
            }
        }

        return $found;
    }

    /** @param array<string, array{src: string, width: int, height: int}> $new The new images, by the key that find() gave. */
    public static function replace(string $html, array $new): string
    {
        $html = preg_replace_callback(self::MARKED, static function (array $match) use ($new): string {
            $image = $new[self::key('m', $match[1])] ?? null;

            if (!$image) {
                return $match[0];
            }

            // The mark reads [description (name)].
            $text = trim(html_entity_decode(strip_tags($match[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $alt  = preg_match('/^\[(.*?)\s*\([^()]*(?:\([^()]*\)[^()]*)*\)\]$/s', $text, $part) ? $part[1] : '';

            return self::tag($image, $alt, self::key('m', $match[1]));
        }, $html) ?? $html;

        return preg_replace_callback(self::IMAGE, static function (array $match) use ($new): string {
            $image = $new[self::key('i', $match[1])] ?? null;
            $alt   = preg_match('/\balt="([^"]*)"/', $match[0], $part) ? self::decode($part[1]) : '';

            // Remember the first place, so that a new version of the document can get the same image.
            $source = preg_match(self::SOURCE, $match[0], $part) ? $part[1] : self::key('i', $match[1]);

            return $image ? self::tag($image, $alt, $source) : $match[0];
        }, $html) ?? $html;
    }

    /**
     * Gives the text of a new version of a document the images that somebody added to the old one by hand.
     *
     * @return array{0: string, 1: array<int, array{type: string, name: string, address: string}>} The text, and what was placed.
     */
    public static function keep(string $new, string $old): array
    {
        $added = [];

        preg_match_all(self::IMAGE, $old, $images);

        foreach ($images[0] as $index => $tag) {
            $path = self::localPath($images[1][$index]);
            $size = $path !== null && preg_match(self::SOURCE, $tag, $source) ? @getimagesize(JPATH_ROOT . '/' . $path) : false;

            if ($size) {
                $added[$source[1]] = ['src' => self::decode($images[1][$index]), 'width' => (int) $size[0], 'height' => (int) $size[1]];
            }
        }

        $placed = array_intersect_key(self::find($new), $added);

        return [self::replace($new, array_intersect_key($added, $placed)), array_values($placed)];
    }

    /** @return string[] The files on this website that the text shows, as paths from the folder of Joomla. */
    public static function files(string $html): array
    {
        preg_match_all(self::IMAGE, $html, $images);

        return array_values(array_unique(array_filter(array_map(self::localPath(...), $images[1]))));
    }

    /** The path of an image on this website, or null when it is elsewhere or gone. */
    private static function localPath(string $source): ?string
    {
        $path = rawurldecode(explode('?', explode('#', self::decode($source))[0])[0]);

        return preg_match('#^/?([\w-][^:\0]*)$#', $path, $match) && !str_contains($path, '..') && is_file(JPATH_ROOT . '/' . $match[1]) ? $match[1] : null;
    }

    /** @param array{src: string, width: int, height: int} $image */
    private static function tag(array $image, string $alt, string $source): string
    {
        return '<img src="' . Result::escape($image['src']) . '" alt="' . Result::escape($alt) . '"'
            . ' width="' . $image['width'] . '" height="' . $image['height'] . '" loading="lazy" data-document-source="' . $source . '">';
    }

    private static function key(string $type, string $value): string
    {
        return $type . substr(hash('sha256', self::decode($value)), 0, 20);
    }

    private static function decode(string $value): string
    {
        return html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
