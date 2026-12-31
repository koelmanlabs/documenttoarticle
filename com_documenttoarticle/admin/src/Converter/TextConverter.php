<?php

/**
 * @package    Document To Article
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Converter;

\defined('_JEXEC') or die;

/** Reads plain text, and works out from the lines what are paragraphs, lists, headings and tables. */
final class TextConverter
{
    private const MAX_SIZE  = 2 * 1024 * 1024;
    private const MAX_LINES = 40000;
    private const MAX_CELLS = 30000;

    /** Programs that break off lines themselves do so between these numbers of characters. */
    private const MIN_WIDTH = 50;
    private const MAX_WIDTH = 100;

    private Result $result;

    /** The length at which a program broke off the lines of this text, or 0 when people did that themselves. */
    private int $width = 0;

    /** Whether lines are not broken off, so that a line is a paragraph. */
    private bool $longLines = false;

    private bool $onlyCapitals = false;

    private bool $isFirst = true;

    /** @var array<int, array{indent: int, number: int}> The lists that the last item is in. */
    private array $lists = [];

    private int $itemCount = 0;

    public function convert(string $source): Result
    {
        $this->result = new Result();
        $source       = PlainText::decode($source);
        $lines        = explode("\n", str_replace("\f", "\n\n", $source), self::MAX_LINES + 1);

        if (\strlen($source) > self::MAX_SIZE || \count($lines) > self::MAX_LINES) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_TOO_LONG');
        }

        $lines              = array_map(rtrim(...), $lines);
        $this->onlyCapitals = !preg_match('/\p{Ll}/u', $source);
        $this->measure($lines);
        $part               = [];

        foreach ([...$lines, ''] as $line) {
            if ($line !== '') {
                $part[] = $line;
            } elseif ($part) {
                $this->part($part);
                $part = [];
            }
        }

        return $this->result;
    }

    /** @param string[] $lines */
    private function measure(array $lines): void
    {
        // An address of a website or a row of a table can stick out, and says nothing about the other lines.
        $lengths = array_map(mb_strlen(...), array_filter($lines, static fn ($line) => substr_count(trim($line), ' ') > 2 && !self::hasColumns($line)));
        rsort($lengths);
        $width           = $lengths[intdiv(\count($lengths), 50)] ?? 0;
        $this->longLines = $width > self::MAX_WIDTH;
        $this->width     = $width >= self::MIN_WIDTH && !$this->longLines ? $width : 0;
    }

    /** @param string[] $lines Lines without an empty line between them. */
    private function part(array $lines): void
    {
        $text  = [];
        $count = \count($lines);

        for ($index = 0; $index < $count; $index++) {
            $line = $lines[$index];

            if (!preg_match('/^\s*(?:([=\-_*~#])\1{2,}+|([=\-_*~#])(?: \2){2,}+)$/', $line, $match)) {
                $text[] = $line;
                continue;
            }

            $level = $match[1] === '=' ? 1 : 2;

            if (\count($text) === 1 && \in_array($match[1], ['=', '-'], true) && self::couldBeHeading($text[0])) {
                $this->heading($level, $text[0]);
            } elseif (!$text && ($lines[$index + 2] ?? '') === $line && self::couldBeHeading($lines[$index + 1])) {
                $this->heading($level, $lines[$index + 1]);
                $index += 2;
            } else {
                $this->text($text);
                $this->result->rule();
            }

            $text = [];
        }

        $this->text($text);
    }

    /** @param string[] $lines Lines without a line of dashes between them. */
    private function text(array $lines): void
    {
        if (!$lines) {
            return;
        }

        $isFirst       = $this->isFirst;
        $this->isFirst = false;

        if (\count($lines) === 1 && !$this->onlyCapitals && self::couldBeHeading($lines[0]) && preg_match('/^(?:\P{L}*\p{Lu}){4}\P{Ll}*$/u', $lines[0])) {
            $this->heading($isFirst ? 1 : 2, $lines[0]);
        } elseif (!preg_grep('/^\s*>/', $lines, PREG_GREP_INVERT)) {
            $this->paragraph(array_map(static fn ($line) => preg_replace('/^\s*+(?:> ?)++/', '', $line), $lines), true);
        } elseif (!$this->table($lines)) {
            $this->lines($lines);
        }
    }

    private static function hasColumns(string $line): bool
    {
        return preg_match('/\S(?: {3,}|\t+)\S|^\s{16}|^\s*[|+].*[|+]$|--\s+--/', $line) === 1;
    }

    private static function couldBeHeading(string $line): bool
    {
        return mb_strlen(trim($line)) <= 80 && preg_match('/[\p{L}\d]/u', $line) && !preg_match('/[,;.]$/', $line) && !self::hasColumns($line);
    }

    private function heading(int $level, string $line): void
    {
        $this->lists   = [];
        $this->isFirst = false;
        $this->result->heading($level, self::html($line));
    }

    /** @param string[] $lines */
    private function table(array $lines): bool
    {
        if (\count($lines) < 2 || preg_grep('/^\s*(?:[-*+•·▪●]|\d+[.)])\s/u', $lines)) {
            return false;
        }

        $tabs = array_unique(array_map(static fn ($line) => substr_count($line, "\t"), $lines));

        // Somebody copied this from a spreadsheet.
        if (\count($tabs) === 1 && $tabs[0] > 0 && ($tabs[0] + 1) * \count($lines) <= self::MAX_CELLS && !preg_grep('/^\s/', $lines)) {
            $this->result->table(array_map(static fn ($line) => array_map(
                static fn ($cell) => ['html' => self::html($cell), 'header' => false, 'colspan' => 1, 'rowspan' => 1],
                explode("\t", $line)
            ), $lines));

            return true;
        }

        // Columns that somebody made with spaces only stay below each other when every space counts.
        if (\count(array_filter($lines, self::hasColumns(...))) * 3 >= \count($lines) * 2 || preg_grep('/^\s*-{2,}(?:\s+-{2,})+$/', $lines)) {
            $this->result->code(implode("\n", $lines));

            return true;
        }

        return false;
    }

    /** @param string[] $lines Paragraphs and items of lists. */
    private function lines(array $lines): void
    {
        $text  = [];
        $item  = null;
        $marks = array_count_values(array_map(static fn ($line) => mb_substr(ltrim($line), 0, 2), $lines));
        $flush = function () use (&$text, &$item): void {
            $item ? $this->item($item, $text) : $this->paragraph($text);
            $text = [];
        };

        foreach ($lines as $line) {
            $indent = \strlen(str_replace("\t", '    ', substr($line, 0, strspn($line, " \t"))));
            $next   = $this->itemOf($line, $indent, $marks);

            if ($next) {
                $flush();
                $item = $next;
                $text = [$next['text']];
                $this->open($item);
            } elseif ($item && $indent <= $item['indent'] && !$this->isBroken(end($text), $line, \count($text) === 1 ? $item['start'] : 0)) {
                // Text at the margin does not belong to the item above it.
                $flush();
                $item = null;
                $text = [$line];
            } else {
                $text[] = $line;
            }
        }

        $flush();
    }

    /**
     * @param array<string, int> $marks How many lines start with the same two characters.
     *
     * @return ?array{indent: int, number: ?int, text: string, start: int}
     */
    private function itemOf(string $line, int $indent, array $marks): ?array
    {
        if (preg_match('/^\s*+([-*+•·▪●–o])\s++(\S.*)$/u', $line, $match)) {
            // One line like this can also be somebody who says something, or a word.
            return !\in_array($match[1], ['–', 'o'], true) || $marks[mb_substr(ltrim($line), 0, 2)] > 1
                ? ['indent' => $indent, 'number' => null, 'text' => $match[2], 'start' => $indent + mb_strlen(ltrim($line)) - mb_strlen($match[2])]
                : null;
        }

        if (!preg_match('/^\s*+(\d{1,4})[.)]\s++(\S.*)$/u', $line, $match)) {
            return null;
        }

        // A number that does not follow on the one before is something else, such as a date.
        foreach ([['indent' => -1, 'number' => 0], ...$this->lists] as $list) {
            if ((int) $match[1] === 1 || (int) $match[1] === $list['number'] + 1) {
                return ['indent' => $indent, 'number' => (int) $match[1], 'text' => $match[2], 'start' => $indent + mb_strlen(ltrim($line)) - mb_strlen($match[2])];
            }
        }

        return null;
    }

    /** @param array{indent: int, number: ?int, text: string, start: int} $item */
    private function open(array $item): void
    {
        while ($this->lists && end($this->lists)['indent'] > $item['indent']) {
            array_pop($this->lists);
        }

        if (!$this->lists || end($this->lists)['indent'] < $item['indent']) {
            $this->lists[] = ['indent' => $item['indent'], 'number' => 0];
        }

        $this->lists[array_key_last($this->lists)]['number'] = $item['number'] ?? 0;
    }

    /**
     * @param array{indent: int, number: ?int, text: string, start: int} $item
     * @param string[]                                       $lines
     */
    private function item(array $item, array $lines): void
    {
        // Every item says its own number, so none of them needs to be counted.
        $this->result->listItem(\count($this->lists) - 1, $item['number'] !== null, $this->join($lines, $item['start']), 'text' . ++$this->itemCount, $item['number'] ?? 1);
    }

    /** @param string[] $lines */
    private function paragraph(array $lines, bool $quote = false): void
    {
        $longest = max([0, ...array_map(mb_strlen(...), $lines)]);

        foreach ($this->longLines && $longest > self::MIN_WIDTH ? array_map(static fn ($line) => [$line], $lines) : [$lines] as $part) {
            $this->result->paragraph($this->join($part), '', $quote);
        }
    }

    /** @param string[] $lines */
    private function join(array $lines, int $indent = 0): string
    {
        $html = '';

        foreach ($lines as $index => $line) {
            $html .= ($index === 0 ? '' : ($this->isBroken($lines[$index - 1], $line, $index === 1 ? $indent : 0) ? ' ' : '<br>')) . self::html($line);
        }

        return $html;
    }

    /** Whether a program broke off the first line, because the first word of the next line did not fit. */
    private function isBroken(string $line, string $next, int $indent = 0): bool
    {
        return $this->width > 0 && $indent + mb_strlen($line) + 1 + mb_strlen(strtok(ltrim($next), " \t") ?: '') > $this->width;
    }

    /** Escapes a line, and makes links of the addresses in it. */
    private static function html(string $line): string
    {
        $line  = trim(preg_replace('/\s+/u', ' ', $line) ?? $line);
        $parts = preg_split('~(\bhttps?://[^\s<>"]++|(?<![\w.+-])[\w.+-]{1,64}+@[\w-]++(?:\.[\w-]++)++)~iu', $line, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$line];
        $html  = '';

        foreach ($parts as $index => $part) {
            if ($index % 2 === 0) {
                $html .= Result::text($part);
                continue;
            }

            // The end of the sentence is not the end of the address, but a bracket that opens in it can be.
            $address = rtrim($part, '.,;:!?\'');
            $address = str_ends_with($address, ')') && !str_contains($address, '(') ? rtrim($address, ').,') : $address;
            $html   .= Result::link((str_contains($address, '://') ? '' : 'mailto:') . $address, Result::text($address)) . Result::text(substr($part, \strlen($address)));
        }

        return $html;
    }
}
