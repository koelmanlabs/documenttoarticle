<?php

/**
 * @package    Document To Article
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Converter;

\defined('_JEXEC') or die;

/** Turns a formula of LibreOffice or OpenOffice into text on one line. */
final class MathMl
{
    public static function html(?\DOMElement $parent): string
    {
        $html = '';
        $word = false;

        foreach ($parent ? self::children($parent) : [] as $node) {
            // Words need a space between them, letters such as ab do not.
            $next  = $node->localName === 'mi' && mb_strlen(trim($node->textContent)) > 1;
            $html .= ($word && $next ? ' ' : '') . self::node($node);
            $word  = $next;
        }

        return $html;
    }

    private static function node(?\DOMElement $node): string
    {
        if ($node === null) {
            return '';
        }

        $all  = self::children($node);
        $part = static fn (int $index): string => self::node($all[$index] ?? null);
        $sub  = static fn (int $index): string => Result::format($part($index), ['sub' => true]);
        $sup  = static fn (int $index): string => Result::format($part($index), ['sup' => true]);

        return match ($node->localName) {
            'mi', 'mn', 'mo', 'mtext', 'ms' => Result::text(trim($node->textContent)),
            'msub', 'munder'       => $part(0) . $sub(1),
            'msup', 'mover'        => $part(0) . $sup(1),
            'msubsup', 'munderover' => $part(0) . $sub(1) . $sup(2),
            'mfrac'                => self::group($part(0)) . '/' . self::group($part(1)),
            'msqrt'                => '√' . self::group(self::html($node)),
            'mroot'                => $sup(1) . '√' . self::group($part(0)),
            'mfenced'              => self::sign($node, 'open', '(') . implode(self::sign($node, 'separators', ','), array_map(self::node(...), $all)) . self::sign($node, 'close', ')'),
            'mtable'               => '[' . implode('; ', array_map(static fn ($row) => implode(', ', array_map(self::node(...), self::children($row))), $all)) . ']',
            'mspace'               => ' ',
            // The same formula again, in the language of the program.
            'annotation', 'annotation-xml' => '',
            default                => self::html($node),
        };
    }

    private static function sign(\DOMElement $node, string $name, string $default): string
    {
        return $node->hasAttribute($name) ? Result::text($node->getAttribute($name)) : $default;
    }

    /** Puts brackets around a part of a formula that would otherwise be read differently on one line. */
    public static function group(string $html): string
    {
        return preg_match('/^(\w|<\/?su[bp]>|\.|,)*$/u', $html) || preg_match('/^\([^()]*\)$/', $html) ? $html : '(' . $html . ')';
    }

    /** @return \DOMElement[] */
    private static function children(\DOMElement $parent): array
    {
        return array_values(array_filter(iterator_to_array($parent->childNodes, false), static fn ($node) => $node instanceof \DOMElement));
    }
}
