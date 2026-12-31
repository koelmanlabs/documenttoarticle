<?php

/**
 * @package    Document To Article
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Converter;

\defined('_JEXEC') or die;

use Koelmanlabs\Component\Documenttoarticle\Administrator\Markdown\Parsedown;

/** Parsedown, with a few things that other programs that write Markdown count on. */
final class MarkdownParser extends Parsedown
{
    /** A backslash works before every punctuation mark, so also in \< and \". */
    protected function inlineEscapeSequence($Excerpt)
    {
        return preg_match('/^\\\\[!-\/:-@\[-`{-~]/', $Excerpt['text']) ? ['element' => ['text' => $Excerpt['text'][1]], 'extent' => 2] : null;
    }

    /** Text that is struck through can go on at the next line. */
    protected function inlineStrikethrough($Excerpt)
    {
        if (!preg_match('/^~~(?=\S)(.+?)(?<=\S)~~/s', $Excerpt['text'], $match)) {
            return null;
        }

        return [
            'extent'  => \strlen($match[0]),
            'element' => ['name' => 'del', 'handler' => ['function' => 'lineElements', 'argument' => $match[1], 'destination' => 'elements']],
        ];
    }

    /** Parsedown sees no table when there is a \| in the first row. */
    protected function blockTable($Line, ?array $Block = null)
    {
        if (isset($Block['element']['handler']['argument']) && \is_string($Block['element']['handler']['argument'])) {
            $changed = $Block;
            $changed['element']['handler']['argument'] = str_replace('\\|', '&#124;', $Block['element']['handler']['argument']);

            return parent::blockTable($Line, $changed);
        }

        return parent::blockTable($Line, $Block);
    }
}
