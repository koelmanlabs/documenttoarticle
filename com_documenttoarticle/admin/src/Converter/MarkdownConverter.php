<?php

/**
 * @package    Document To Article
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Converter;

\defined('_JEXEC') or die;

/**
 * Reads Markdown.
 *
 * Parsedown turns the text into HTML, and HtmlReader builds the article from the parts of that HTML it
 * knows. So HTML that somebody wrote in the document gets no further than its text, just like in Word.
 */
final class MarkdownConverter extends HtmlReader
{
    /** No text that people write comes near these, and beyond them Parsedown takes very long or a lot of memory. */
    private const MAX_SIZE      = 1024 * 1024;
    private const MAX_LINES     = 20000;
    private const MAX_PARAGRAPH = 60000;
    private const MAX_DEPTH     = 30;

    private MarkdownParser $parser;

    /** @var array<string, string> The Markdown of the footnotes. */
    private array $notes = [];

    public function convert(string $source): Result
    {
        $this->result = new Result();
        $this->parser = new MarkdownParser();
        $source       = $this->takeImages(PlainText::decode($source));
        self::checkSize($source);
        $source       = $this->takeNotes($this->takeFrontMatter($source));

        $this->blocks($this->parsePart($this->parser->text($source)));

        return $this->result;
    }

    private static function checkSize(string $source): void
    {
        $lines     = explode("\n", $source, self::MAX_LINES + 1);
        $paragraph = 0;
        $bad       = \strlen($source) > self::MAX_SIZE || \count($lines) > self::MAX_LINES;

        foreach ($bad ? [] : $lines as $line) {
            // A blank line, a list item, a row of a table or a heading starts something new.
            $paragraph = preg_match('/^\s*($|[-*+|#]|\d+[.)])/', $line) ? \strlen($line) : $paragraph + \strlen($line);
            $bad       = $bad || $paragraph > self::MAX_PARAGRAPH
                || preg_match('/^(?!\s*[-*][-*\s]*$)(?:\s*+(?:>|[-*+]\s|\d++[.)]\s)){' . self::MAX_DEPTH . '}/', $line);
        }

        if ($bad) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_TOO_LONG');
        }
    }

    /** Many programs write a title and other settings between two lines of dashes above the text. */
    private function takeFrontMatter(string $source): string
    {
        if (!preg_match('/\A---[ \t]*\n(?=[\w-]+[ \t]*:)(.*?)\n(?:---|\.\.\.)[ \t]*(?:\n|\z)/s', $source, $match)) {
            return $source;
        }

        if (preg_match('/^title[ \t]*:[ \t]*(.+)$/mi', $match[1], $title)) {
            $this->result->title = trim($title[1], " \t\"'");
        }

        return substr($source, \strlen($match[0]));
    }

    /** Parsedown does not know footnotes, and would leave out their text. */
    private function takeNotes(string $source): string
    {
        $lines = [];
        $fence = '';
        $note  = null;

        foreach (explode("\n", $source) as $line) {
            if (preg_match('/^ {0,3}(`{3,}|~{3,})/', $line, $match)) {
                if ($fence === '') {
                    $fence = $match[1];
                } elseif (str_starts_with($match[1], $fence)) {
                    $fence = '';
                }
            } elseif ($fence === '' && preg_match('/^ {0,3}\[\^([^\]\s]+)\]:[ \t]*(.*)$/', $line, $match)) {
                $note               = $match[1];
                $this->notes[$note] = $match[2];
                continue;
            }

            if ($note !== null && $fence === '' && preg_match('/^(?: {2,}|\t)\s*(\S.*)$/', $line, $match)) {
                $this->notes[$note] .= ' ' . $match[1];
                continue;
            }

            $note    = trim($line) === '' ? $note : null;
            $lines[] = $line;
        }

        return implode("\n", $lines);
    }

    private function parsePart(string $html): \DOMElement
    {
        return $this->parse('<html><body>' . $html . '</body></html>');
    }

    protected function unknown(string $name): string
    {
        // Something like <your name> looks like HTML, but is text.
        return Result::text('<' . $name . '>');
    }

    /** @param array<string, mixed> $format */
    protected function text(string $text, array $format): string
    {
        $html = '';
        // The first text of a list item can be a box to tick.
        $text = preg_replace(['/^\s*\[ \] /', '/^\s*\[[xX]\] /'], ['☐ ', '☑ '], $text) ?? $text;

        foreach (preg_split('/\[\^([^\]\s]+)\]/', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $index => $part) {
            if ($index % 2 === 0) {
                $html .= Result::format(Result::text(preg_replace('/\s+/u', ' ', $part) ?? $part), $format);
            } elseif (isset($this->notes[$part])) {
                $note = $this->notes[$part];
                unset($this->notes[$part]);
                $html .= $this->result->note($this->content($this->parsePart($this->parser->line($note)), []));
            } else {
                $html .= Result::text('[^' . $part . ']');
            }
        }

        return $html;
    }
}
