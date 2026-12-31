<?php

/**
 * @package    Document To Article
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Converter;

\defined('_JEXEC') or die;

/** Turns a spreadsheet (.xlsx, .ods or .csv) into tables. */
final class SheetConverter
{
    /** An article with a larger table than this helps nobody. */
    private const MAX_CELLS = 30000;

    private const OFFICE = 'urn:oasis:names:tc:opendocument:xmlns:office:1.0';
    private const TABLE  = 'urn:oasis:names:tc:opendocument:xmlns:table:1.0';
    private const STYLE  = 'urn:oasis:names:tc:opendocument:xmlns:style:1.0';
    private const TEXT   = 'urn:oasis:names:tc:opendocument:xmlns:text:1.0';
    private const FO     = 'urn:oasis:names:tc:opendocument:xmlns:xsl-fo-compatible:1.0';
    private const XLINK  = 'http://www.w3.org/1999/xlink';

    private int $cells = 0;

    public function __construct(private NumberFormat $numbers = new NumberFormat())
    {
    }

    public function csv(string $data): Result
    {
        if (str_starts_with($data, "\xFF\xFE") || str_starts_with($data, "\xFE\xFF")) {
            $data = mb_convert_encoding(substr($data, 2), 'UTF-8', $data[0] === "\xFF" ? 'UTF-16LE' : 'UTF-16BE');
        } elseif (!mb_check_encoding($data, 'UTF-8')) {
            $data = mb_convert_encoding($data, 'UTF-8', 'Windows-1252');
        }

        $data = preg_replace('/^\xEF\xBB\xBF/', '', $data) ?? '';

        if (str_contains($data, "\0")) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_NOT_A_DOCUMENT');
        }

        // Excel can write the separator on the first line.
        if (preg_match('/^sep=(.)\R/', $data, $match)) {
            $separator = $match[1];
            $data      = substr($data, \strlen($match[0]));
        } else {
            $separator = self::separator($data);
        }

        $data   = str_replace(["\r\n", "\r"], "\n", $data);
        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, $data);
        rewind($stream);
        $rows = [];

        while (($line = fgetcsv($stream, null, $separator, '"', '')) !== false) {
            $row = [];

            foreach ($line as $column => $value) {
                $this->count();
                $value        = trim((string) $value);
                $row[$column] = [
                    'html'   => Result::link(preg_match('#^https?://\S+$#i', $value) ? $value : '', str_replace("\n", '<br>', Result::text($value))),
                    'number' => preg_match('/^[^\p{L}]*\d[^\p{L}]*$/u', $value) === 1,
                ];
            }

            $rows[] = $row;
        }

        fclose($stream);

        return $this->build([['name' => '', 'rows' => $rows]]);
    }

    /** The sign that gives the same number of cells on the most lines. */
    private static function separator(string $data): string
    {
        // Separators between quotes do not count.
        $lines = \array_slice(array_filter(preg_split('/\R/', preg_replace('/"[^"]*"/', '', substr($data, 0, 100000)) ?? '') ?: [], static fn ($line) => trim($line) !== ''), 0, 50);
        $best  = [',', 0];

        foreach ([';', "\t", ',', '|'] as $sign) {
            $counts = array_count_values(array_filter(array_map(static fn ($line) => substr_count($line, $sign), $lines)));
            arsort($counts);
            $score = $counts ? reset($counts) * 100 + min(99, (int) array_key_first($counts)) : 0;

            if ($score > $best[1]) {
                $best = [$sign, $score];
            }
        }

        return $best[0];
    }

    public function xlsx(Package $package): Result
    {
        $workbook = $package->xml('xl/workbook.xml');

        if (!$workbook) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_DAMAGED');
        }

        $settings      = $workbook->getElementsByTagNameNS('*', 'workbookPr')->item(0);
        $this->numbers = $this->numbers->with1904(\in_array($settings?->getAttribute('date1904'), ['1', 'true'], true));
        $relations     = self::relations($package, 'xl/_rels/workbook.xml.rels', 'xl/');
        $strings       = $this->strings($package);
        $styles        = $this->styles($package);
        $sheets        = [];

        foreach ($workbook->getElementsByTagNameNS('*', 'sheet') as $sheet) {
            // Somebody hid these on purpose.
            if (\in_array($sheet->getAttribute('state'), ['hidden', 'veryHidden'], true)) {
                continue;
            }

            $path = $relations[self::attribute($sheet, 'id')]['target'] ?? '';
            $xml  = $path !== '' ? $package->xml($path) : null;

            if ($xml) {
                $links    = self::relations($package, \dirname($path) . '/_rels/' . basename($path) . '.rels', '');
                $sheets[] = ['name' => $sheet->getAttribute('name')] + $this->sheet($xml, $strings, $styles, $links);
            }
        }

        $result                = $this->build($sheets);
        $result->skippedCharts = $package->contains('#^xl/(charts/chart|media/)#');

        return $result;
    }

    /** @return array<string, array{target: string, external: bool}> */
    private static function relations(Package $package, string $path, string $folder): array
    {
        $relations = [];
        $xml       = $package->xml($path);

        foreach ($xml ? $xml->documentElement->childNodes : [] as $node) {
            if ($node instanceof \DOMElement) {
                $target                              = $node->getAttribute('Target');
                $external                            = $node->getAttribute('TargetMode') === 'External';
                $relations[$node->getAttribute('Id')] = [
                    'target'   => $external ? $target : (str_starts_with($target, '/') ? ltrim($target, '/') : $folder . $target),
                    'external' => $external,
                ];
            }
        }

        return $relations;
    }

    /** @return string[] The texts of the cells, which Excel keeps together in one place. */
    private function strings(Package $package): array
    {
        $strings = [];
        $xml     = $package->xml('xl/sharedStrings.xml');

        foreach ($xml ? $xml->documentElement->childNodes : [] as $node) {
            if ($node instanceof \DOMElement && $node->localName === 'si') {
                $strings[] = self::rich($node);
            }
        }

        return $strings;
    }

    private static function rich(\DOMElement $item): string
    {
        $html = '';

        foreach ($item->childNodes as $node) {
            if (!$node instanceof \DOMElement) {
                continue;
            }

            // Other elements hold how Japanese text sounds.
            if ($node->localName === 't') {
                $html .= Result::text($node->textContent);
            } elseif ($node->localName === 'r') {
                $has  = static fn (string $name): bool => ($found = $node->getElementsByTagNameNS('*', $name)->item(0)) !== null && !\in_array($found->getAttribute('val'), ['0', 'false'], true);
                $text = $node->getElementsByTagNameNS('*', 't')->item(0)?->textContent ?? '';
                $html .= Result::format(Result::text($text), ['bold' => $has('b'), 'italic' => $has('i'), 'strike' => $has('strike')]);
            }
        }

        return self::lines($html);
    }

    /** Excel writes special signs as _x000D_. */
    private static function lines(string $html): string
    {
        $html = preg_replace(['/_x005F_(?=x[0-9A-F]{4}_)/i', '/(?<!_)_x00(0[0-8BCDEF]|1[0-9A-F])_/i'], ['__', ''], $html) ?? $html;

        return str_replace(["\r", '__x', "\n"], ['', '_x', '<br>'], $html);
    }

    /** @return array<int, array{id: int, pattern: ?string, bold: bool, italic: bool}> */
    private function styles(Package $package): array
    {
        $xml = $package->xml('xl/styles.xml');

        if (!$xml) {
            return [];
        }

        $patterns = [];
        $fonts    = [];
        $styles   = [];
        $on       = static fn (?\DOMElement $node): bool => $node !== null && !\in_array($node->getAttribute('val'), ['0', 'false'], true);

        foreach ($xml->documentElement->childNodes as $group) {
            foreach ($group instanceof \DOMElement ? $group->childNodes : [] as $node) {
                if (!$node instanceof \DOMElement) {
                    continue;
                }

                if ($group->localName === 'numFmts') {
                    $patterns[(int) $node->getAttribute('numFmtId')] = $node->getAttribute('formatCode');
                } elseif ($group->localName === 'fonts') {
                    $fonts[] = ['bold' => $on($node->getElementsByTagNameNS('*', 'b')->item(0)), 'italic' => $on($node->getElementsByTagNameNS('*', 'i')->item(0))];
                } elseif ($group->localName === 'cellXfs') {
                    $id       = (int) $node->getAttribute('numFmtId');
                    $styles[] = ['id' => $id, 'pattern' => $id] + ($fonts[(int) $node->getAttribute('fontId')] ?? ['bold' => false, 'italic' => false]);
                }
            }
        }

        foreach ($styles as &$style) {
            $style['pattern'] = $patterns[$style['id']] ?? null;
        }

        return $styles;
    }

    /**
     * @param string[]                                              $strings
     * @param array<int, array<string, mixed>>                      $styles
     * @param array<string, array{target: string, external: bool}> $relations
     *
     * @return array{rows: array<int, array<int, array<string, mixed>>>}
     */
    private function sheet(\DOMDocument $xml, array $strings, array $styles, array $relations): array
    {
        $rows   = [];
        $hidden = [];
        $links  = [];

        foreach ($xml->getElementsByTagNameNS('*', 'hyperlink') as $link) {
            $relation = $relations[self::attribute($link, 'id')] ?? null;

            if ($relation && $relation['external']) {
                $links[strtok($link->getAttribute('ref'), ':')] = $relation['target']
                    . ($link->getAttribute('location') !== '' && !str_contains($relation['target'], '#') ? '#' . $link->getAttribute('location') : '');
            }
        }

        foreach ($xml->getElementsByTagNameNS('*', 'col') as $column) {
            if (\in_array($column->getAttribute('hidden'), ['1', 'true'], true)) {
                for ($i = (int) $column->getAttribute('min'); $i <= min(16384, (int) $column->getAttribute('max')); $i++) {
                    $hidden[$i - 1] = true;
                }
            }
        }

        $view    = $xml->getElementsByTagNameNS('*', 'sheetView')->item(0);
        $noZeros = \in_array($view?->getAttribute('showZeros'), ['0', 'false'], true);
        $row     = -1;

        foreach ($xml->getElementsByTagNameNS('*', 'row') as $line) {
            $row    = $line->getAttribute('r') !== '' ? (int) $line->getAttribute('r') - 1 : $row + 1;
            $column = -1;

            if (\in_array($line->getAttribute('hidden'), ['1', 'true'], true)) {
                continue;
            }

            foreach ($line->childNodes as $cell) {
                if (!$cell instanceof \DOMElement || $cell->localName !== 'c') {
                    continue;
                }

                $place  = $cell->getAttribute('r');
                $column = $place !== '' ? self::place($place)[1] : $column + 1;

                if (isset($hidden[$column])) {
                    continue;
                }

                $style  = $styles[(int) $cell->getAttribute('s')] ?? ['id' => 0, 'pattern' => null, 'bold' => false, 'italic' => false];
                $value  = '';
                $inline = null;

                foreach ($cell->childNodes as $node) {
                    if ($node instanceof \DOMElement) {
                        $value  = $node->localName === 'v' ? $node->textContent : $value;
                        $inline = $node->localName === 'is' ? $node : $inline;
                    }
                }

                $type = $cell->getAttribute('t');
                $html = match ($type) {
                    's'         => $value === '' ? '' : ($strings[(int) $value] ?? ''),
                    'inlineStr' => $inline ? self::rich($inline) : '',
                    'str', 'e'  => self::lines(Result::text($value)),
                    'b'         => $value === '1' ? '✓' : '✗',
                    'd'         => Result::text($this->numbers->iso($value, $style['id'], $style['pattern'])),
                    default     => Result::text($this->numbers->show($value, $style['id'], $style['pattern'])),
                };

                if (trim($html) === '' || ($noZeros && $html === '0')) {
                    continue;
                }

                $this->count();
                $rows[$row][$column] = [
                    'html'   => Result::link($links[$place] ?? '', $html),
                    'number' => \in_array($type, ['', 'n'], true),
                    'bold'   => $style['bold'],
                    'italic' => $style['italic'],
                ];
            }
        }

        foreach ($xml->getElementsByTagNameNS('*', 'mergeCell') as $merge) {
            $ends = explode(':', $merge->getAttribute('ref'));

            if (\count($ends) === 2) {
                [$top, $left]     = self::place($ends[0]);
                [$bottom, $right] = self::place($ends[1]);

                if (isset($rows[$top][$left])) {
                    $rows[$top][$left] += ['to' => [$bottom, $right]];
                }
            }
        }

        return ['rows' => $rows];
    }

    /** @return array{0: int, 1: int} The row and column of a name like AB12, counted from 0. */
    private static function place(string $name): array
    {
        if (!preg_match('/^\$?([A-Z]{1,3})\$?(\d{1,7})$/', $name, $match)) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_DAMAGED');
        }

        $column = 0;

        foreach (str_split($match[1]) as $letter) {
            $column = $column * 26 + \ord($letter) - 64;
        }

        return [(int) $match[2] - 1, $column - 1];
    }

    public function ods(Package $package): Result
    {
        $content = $package->xml('content.xml');

        if (!$content) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_DAMAGED');
        }

        $styles = [];
        $hidden = [];

        foreach ($content->getElementsByTagNameNS(self::STYLE, 'style') as $style) {
            $name = $style->getAttributeNS(self::STYLE, 'name');

            foreach ($style->childNodes as $node) {
                if ($node instanceof \DOMElement && $node->localName === 'text-properties') {
                    $styles[$name] = [
                        'bold'   => $node->getAttributeNS(self::FO, 'font-weight') === 'bold',
                        'italic' => $node->getAttributeNS(self::FO, 'font-style') === 'italic',
                    ];
                } elseif ($node instanceof \DOMElement && $node->localName === 'table-properties' && $node->getAttributeNS(self::TABLE, 'display') === 'false') {
                    $hidden[$name] = true;
                }
            }
        }

        $sheets = [];
        $body   = $content->getElementsByTagNameNS(self::OFFICE, 'spreadsheet')->item(0);

        foreach ($body ? $body->childNodes : [] as $table) {
            if ($table instanceof \DOMElement && $table->localName === 'table' && !isset($hidden[$table->getAttributeNS(self::TABLE, 'style-name')])) {
                $sheets[] = ['name' => $table->getAttributeNS(self::TABLE, 'name'), 'rows' => $this->odsRows($table, $styles)];
            }
        }

        $result                = $this->build($sheets);
        $result->skippedCharts = $package->contains('#^(Object [^/]*/content\.xml$|Pictures/.)#');

        return $result;
    }

    /**
     * @param array<string, array{bold: bool, italic: bool}> $styles
     *
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function odsRows(\DOMElement $table, array $styles): array
    {
        $rows   = [];
        $row    = 0;
        $column = 0;
        $hidden = [];
        $is     = static fn (\DOMElement $node): bool => \in_array($node->getAttributeNS(self::TABLE, 'visibility'), ['collapse', 'filter'], true);

        foreach ($table->getElementsByTagNameNS(self::TABLE, 'table-column') as $node) {
            $times = max(1, min(16384, (int) $node->getAttributeNS(self::TABLE, 'number-columns-repeated')));

            for ($i = 0; $is($node) && $i < $times; $i++) {
                $hidden[$column + $i] = true;
            }

            $column += $times;
        }

        foreach ($table->getElementsByTagNameNS(self::TABLE, 'table-row') as $line) {
            $times = max(1, min(1048576, (int) $line->getAttributeNS(self::TABLE, 'number-rows-repeated')));

            if ($is($line)) {
                $row += $times;
                continue;
            }

            $cells  = [];
            $column = 0;

            foreach ($line->childNodes as $cell) {
                if (!$cell instanceof \DOMElement || !\in_array($cell->localName, ['table-cell', 'covered-table-cell'], true)) {
                    continue;
                }

                $wide = max(1, min(16384, (int) $cell->getAttributeNS(self::TABLE, 'number-columns-repeated')));
                $html = $cell->localName === 'table-cell' ? $this->odsText($cell) : '';

                if ($html !== '') {
                    $data = [
                        'html'   => $html,
                        'number' => !\in_array($cell->getAttributeNS(self::OFFICE, 'value-type'), ['', 'string'], true),
                    ] + ($styles[$cell->getAttributeNS(self::TABLE, 'style-name')] ?? ['bold' => false, 'italic' => false]);
                    $right = (int) $cell->getAttributeNS(self::TABLE, 'number-columns-spanned');
                    $down  = (int) $cell->getAttributeNS(self::TABLE, 'number-rows-spanned');

                    if ($right > 1 || $down > 1) {
                        $data['to'] = [$row + max(1, $down) - 1, $column + max(1, $right) - 1];
                    }

                    for ($i = 0; $i < $wide; $i++) {
                        if (!isset($hidden[$column + $i])) {
                            $this->count();
                            $cells[$column + $i] = $data;
                        }
                    }
                }

                $column += $wide;
            }

            for ($i = 0; $cells && $i < $times; $i++) {
                $this->count($i ? \count($cells) : 0);
                $rows[$row + $i] = $cells;
            }

            $row += $times;
        }

        return $rows;
    }

    private function odsText(\DOMNode $parent): string
    {
        $lines = [];

        foreach ($parent->childNodes as $node) {
            // Not the remarks and the drawings.
            if ($node instanceof \DOMElement && $node->namespaceURI === self::TEXT && $node->localName === 'p') {
                $lines[] = self::odsInline($node);
            }
        }

        return trim(implode('<br>', $lines));
    }

    private static function odsInline(\DOMNode $parent): string
    {
        $html = '';

        foreach ($parent->childNodes as $node) {
            if ($node instanceof \DOMText) {
                $html .= Result::text($node->data);
            } elseif ($node instanceof \DOMElement) {
                $html .= match ($node->localName) {
                    's'          => str_repeat(' ', max(1, min(100, (int) $node->getAttributeNS(self::TEXT, 'c')))),
                    'tab'        => ' ',
                    'line-break' => '<br>',
                    'a'          => Result::link($node->getAttributeNS(self::XLINK, 'href'), self::odsInline($node)),
                    'span'       => self::odsInline($node),
                    default      => $node->namespaceURI === self::TEXT ? self::odsInline($node) : '',
                };
            }
        }

        return $html;
    }

    /** @param array<int, array{name: string, rows: array<int, array<int, array<string, mixed>>>}> $sheets */
    private function build(array $sheets): Result
    {
        $result = new Result();
        // The name of the first sheet is no title for the article.
        $result->hasTitle = false;
        $sheets = array_values(array_filter($sheets, static fn ($sheet) => array_filter($sheet['rows'], static fn ($row) => array_filter($row, static fn ($cell) => $cell['html'] !== ''))));

        foreach ($sheets as $sheet) {
            if (\count($sheets) > 1 && $sheet['name'] !== '') {
                $result->heading(1, Result::text($sheet['name']));
            }

            $result->table($this->table($sheet['rows']));
        }

        return $result;
    }

    /**
     * @param array<int, array<int, array<string, mixed>>> $rows
     *
     * @return array<int, array<int, array{html: string, header: bool, colspan: int, rowspan: int}>>
     */
    private function table(array $rows): array
    {
        ksort($rows);
        $columns = [];

        foreach ($rows as $number => $row) {
            foreach ($row as $column => $cell) {
                if ($cell['html'] !== '') {
                    $columns[$column] = true;
                }
            }
        }

        // Empty rows and columns are only there to look good.
        $rows    = array_filter($rows, static fn ($row) => implode('', array_column($row, 'html')) !== '');
        $columns = array_keys($columns);
        sort($columns);
        $order   = array_keys($rows);
        $first   = $rows ? reset($rows) : [];
        $header  = \count($rows) > 1 && \count(array_filter($first, static fn ($cell) => $cell['html'] !== '')) === \count($columns)
            && !array_filter($first, static fn ($cell) => $cell['number'] || isset($cell['to']));

        if (\count($rows) * \count($columns) > self::MAX_CELLS) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_SHEET_TOO_LONG');
        }

        $covered = [];
        $table   = [];

        foreach ($order as $index => $number) {
            $line = [];

            foreach ($columns as $position => $column) {
                if (isset($covered[$index][$position])) {
                    continue;
                }

                $cell = $rows[$number][$column] ?? ['html' => ''];
                $wide = 1;
                $high = 1;

                if (isset($cell['to'])) {
                    while (isset($columns[$position + $wide]) && $columns[$position + $wide] <= $cell['to'][1]) {
                        $wide++;
                    }

                    while (isset($order[$index + $high]) && $order[$index + $high] <= $cell['to'][0]) {
                        $high++;
                    }

                    $this->count($wide * $high);

                    for ($i = 0; $i < $high; $i++) {
                        for ($j = 0; $j < $wide; $j++) {
                            $covered[$index + $i][$position + $j] = true;
                        }
                    }
                }

                $top    = $header && $index === 0;
                $line[] = [
                    'html'    => Result::format($cell['html'], ['bold' => !$top && !empty($cell['bold']), 'italic' => !empty($cell['italic'])]),
                    'header'  => $top,
                    'colspan' => $wide,
                    'rowspan' => $high,
                ];
            }

            if ($line) {
                $table[] = $line;
            }
        }

        return $table;
    }

    private function count(int $more = 1): void
    {
        $this->cells += $more;

        if ($this->cells > self::MAX_CELLS) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_SHEET_TOO_LONG');
        }
    }

    /** An attribute that has a namespace, whichever that is. */
    private static function attribute(\DOMElement $node, string $name): string
    {
        foreach ($node->attributes as $attribute) {
            if ($attribute->localName === $name && $attribute->prefix !== '') {
                return $attribute->value;
            }
        }

        return '';
    }
}
