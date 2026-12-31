<?php

/**
 * @package    Document To Article
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Converter;

\defined('_JEXEC') or die;

/** Reads documents of Microsoft Word 2007 and later. */
final class DocxConverter
{
    private const EMU_PER_PIXEL = 9525;

    private Result $result;

    /** @var array<string, array{target: string, external: bool}> */
    private array $relations = [];

    /** @var array<string, array<string, mixed>> */
    private array $styles = [];

    private string $defaultStyle = '';

    /** @var array<string, array{parent: string, restarts: array<int, bool>, levels: array<int, array{format: string, start: int}>}> */
    private array $numbering = [];

    private string $dropCap = '';

    /** @var array<string, \DOMElement> */
    private array $notes = [];

    /** @var array<int, array{instruction: string, start: ?int}> */
    private array $fields = [];

    /** @var \DOMElement[] */
    private array $textBoxes = [];

    private string $folder;

    /** The number of charts and diagrams so far. */
    private int $diagrams = 0;

    /** The size of letters of which nothing else is said, in half points. */
    private int $defaultSize = 20;

    /** @var array<int, int> How much text of each size there is in this paragraph. */
    private array $sizes = [];

    /** @var array<int, int> The same, for the whole document. */
    private array $allSizes = [];

    public function __construct(private Package $package, private string $main)
    {
        $this->folder = \dirname($main) === '.' ? '' : \dirname($main) . '/';
    }

    public function convert(): Result
    {
        $this->result = new Result();
        $document     = $this->package->xml($this->main);
        $body         = $document ? $this->child($document->documentElement, 'body') : null;

        if ($body === null) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_DAMAGED');
        }

        $this->readRelations();
        $this->readStyles();
        $this->readNumbering();
        $this->readNotes('footnotes', 'footnote');
        $this->readNotes('endnotes', 'endnote');
        $this->blocks($body);
        $this->result->guessHeadings($this->allSizes);

        return $this->result;
    }

    private function blocks(\DOMElement $parent): void
    {
        foreach ($this->children($parent) as $node) {
            switch ($node->localName) {
                case 'p':
                    $this->paragraph($node);
                    break;

                case 'tbl':
                    $this->table($node);
                    break;

                case 'sdt':
                    $gallery = $this->find($node, ['sdtPr', 'docPartObj', 'docPartGallery']);

                    if ($gallery && $this->value($gallery) === 'Table of Contents') {
                        break;
                    }

                    if ($content = $this->child($node, 'sdtContent')) {
                        $this->blocks($content);
                    }
                    break;

                case 'ins':
                case 'moveTo':
                case 'customXml':
                case 'smartTag':
                    $this->blocks($node);
                    break;
            }
        }
    }

    private function paragraph(\DOMElement $node): void
    {
        $properties = $this->child($node, 'pPr');
        $styleId    = $this->value($this->child($properties, 'pStyle')) ?: $this->defaultStyle;
        $style      = $this->style($styleId);

        if ($style['toc']) {
            return;
        }

        $this->fields = [];
        $outerBoxes   = $this->textBoxes;
        $this->textBoxes = [];
        $this->sizes  = [];
        $html         = '';
        $this->inline($node, $html, $style['level'] === null ? $style['format'] : self::headingFormat($style['format']));
        $boxes           = $this->textBoxes;
        $this->textBoxes = $outerBoxes;

        $outline = $this->child($properties, 'outlineLvl');
        $level   = $outline ? (int) $this->value($outline) + 1 : $style['level'];
        $number  = $this->child($properties, 'numPr');
        $list    = $style['list'];

        if ($number) {
            $list = [
                $this->value($this->child($number, 'numId')) ?: ($list[0] ?? ''),
                $this->child($number, 'ilvl') ? (int) $this->value($this->child($number, 'ilvl')) : ($list[1] ?? 0),
            ];
        }

        $numbering = $list ? ($this->numbering[$list[0]]['levels'][$list[1]] ?? null) : null;
        $format    = $numbering['format'] ?? '';
        $frame     = $this->child($properties, 'framePr');

        // A large first letter is a paragraph of its own in Word.
        if ($frame && \in_array($this->attribute($frame, 'dropCap'), ['drop', 'margin'], true)) {
            $this->dropCap = strip_tags($html);

            return;
        }

        $html          = $this->dropCap . $html;
        $this->dropCap = '';

        if ($level !== null && $level <= 6) {
            $this->result->heading($level, $html);
        } elseif ($format !== '' && $format !== 'none') {
            $parent = $this->numbering[$list[0]]['parent'];

            // Lists with the same parent are numbered on. One that starts again does so only the first time.
            if (isset($this->numbering[$list[0]]['restarts'][$list[1]])) {
                unset($this->numbering[$list[0]]['restarts'][$list[1]]);
                $this->result->restartList($parent, $list[1]);
            }

            $this->result->listItem($list[1], $format !== 'bullet', $html, $parent, $numbering['start']);
        } else {
            $align = $this->value($this->child($properties, 'jc')) ?: $style['align'];
            $this->result->paragraph($html, $align === 'end' ? 'right' : $align, $style['quote'], $this->sizes ? min(array_keys($this->sizes)) : 0);
        }

        foreach ($boxes as $box) {
            $this->blocks($box);
        }
    }

    /** @param array<string, bool> $format */
    private function inline(\DOMElement $parent, string &$html, array $format): void
    {
        foreach ($this->children($parent) as $node) {
            switch ($node->localName) {
                case 'r':
                    $this->run($node, $html, $format);
                    break;

                case 'hyperlink':
                    $inner = '';
                    $this->inline($node, $inner, $format);
                    $target = $this->relations[$this->attribute($node, 'id')] ?? null;
                    $anchor = $this->attribute($node, 'anchor');
                    // Word keeps the part after the # apart from the address.
                    $place  = $target && $anchor !== '' && !str_contains($target['target'], '#') ? '#' . $anchor : '';
                    $html  .= $target && $target['external'] ? Result::link($target['target'] . $place, $this->plainLink($inner)) : $inner;
                    break;

                case 'fldSimple':
                    $inner = '';
                    $this->inline($node, $inner, $format);
                    $html .= $this->fieldLink($this->attribute($node, 'instr'), $inner);
                    break;

                case 'sdt':
                    if ($content = $this->child($node, 'sdtContent')) {
                        $this->inline($content, $html, $format);
                    }
                    break;

                case 'oMath':
                case 'oMathPara':
                    $html .= $this->formula($node);
                    break;

                case 'ins':
                case 'moveTo':
                case 'smartTag':
                case 'customXml':
                case 'dir':
                case 'bdo':
                    $this->inline($node, $html, $format);
                    break;
            }
        }
    }

    /** Writes a formula as text on one line, because websites cannot show formulas of Word. */
    private function formula(?\DOMElement $parent): string
    {
        $html = '';

        foreach ($parent ? $this->children($parent) : [] as $node) {
            $part = fn (string $name): string => $this->formula($this->child($node, $name));
            $sub  = fn (): string => Result::format($part('sub'), ['sub' => true]);
            $sup  = fn (): string => Result::format($part('sup'), ['sup' => true]);
            $sign = fn (string $settings, string $name, string $default): string => ($setting = $this->find($node, [$settings, $name]))
                ? Result::text($this->value($setting))
                : $default;

            $html .= match ($node->localName) {
                't'       => Result::text($node->textContent),
                'sSub'    => $part('e') . $sub(),
                'sSup'    => $part('e') . $sup(),
                'sSubSup' => $part('e') . $sub() . $sup(),
                'sPre'    => $sub() . $sup() . $part('e'),
                'f'       => MathMl::group($part('num')) . '/' . MathMl::group($part('den')),
                'rad'     => Result::format($part('deg'), ['sup' => true]) . '√' . MathMl::group($part('e')),
                'nary'    => $sign('naryPr', 'chr', '∫') . $sub() . $sup() . ' ' . $part('e'),
                'd'       => $sign('dPr', 'begChr', '(')
                    . implode($sign('dPr', 'sepChr', '|'), array_map($this->formula(...), $this->all($node, 'e')))
                    . $sign('dPr', 'endChr', ')'),
                'func'    => $part('fName') . ' ' . $part('e'),
                'limLow'  => $part('e') . Result::format($part('lim'), ['sub' => true]),
                'limUpp'  => $part('e') . Result::format($part('lim'), ['sup' => true]),
                'm'       => '[' . implode('; ', array_map(
                    fn ($row) => implode(', ', array_map($this->formula(...), $this->all($row, 'e'))),
                    $this->all($node, 'mr')
                )) . ']',
                'eqArr'   => implode('<br>', array_map($this->formula(...), $this->all($node, 'e'))),
                'oMath'   => ($html === '' ? '' : '<br>') . $this->formula($node),
                default   => str_ends_with($node->localName, 'Pr') || $node->localName === 'del' ? '' : $this->formula($node),
            };
        }

        return $html;
    }

    /** @return \DOMElement[] */
    private function all(\DOMElement $parent, string $name): array
    {
        return array_filter(iterator_to_array($this->children($parent), false), static fn ($node) => $node->localName === $name);
    }

    /** @param array<string, bool> $format */
    private function run(\DOMElement $run, string &$html, array $format): void
    {
        $properties = $this->child($run, 'rPr');

        if ($properties) {
            $styleId = $this->value($this->child($properties, 'rStyle'));
            $format  = array_merge($format, $styleId ? $this->style($styleId)['format'] : [], $this->format($properties));
        }

        if (!empty($format['hidden'])) {
            return;
        }

        $this->runContent($run, $html, $format);
    }

    /** @param array<string, bool|int> $format */
    private function measure(string $text, array $format): void
    {
        if ($length = mb_strlen(trim($text))) {
            $size                  = $format['size'] ?? $this->defaultSize;
            $this->sizes[$size]    = ($this->sizes[$size] ?? 0) + $length;
            $this->allSizes[$size] = ($this->allSizes[$size] ?? 0) + $length;
        }
    }

    /** @param array<string, bool> $format */
    private function runContent(\DOMElement $run, string &$html, array $format): void
    {
        foreach ($this->children($run) as $node) {
            $field = array_key_last($this->fields);

            // The code of a field is not text; only its result is.
            $inCode = $field !== null && $this->fields[$field]['start'] === null;

            switch ($node->localName) {
                case 'fldChar':
                    $this->fieldCharacter($this->attribute($node, 'fldCharType'), $html);
                    break;

                case 'instrText':
                    if ($field !== null) {
                        $this->fields[$field]['instruction'] .= $node->textContent;
                    }
                    break;

                case 't':
                    if (!$inCode) {
                        $this->measure($node->textContent, $format);
                        $html .= Result::format(Result::text($node->textContent), $format);
                    }
                    break;

                case 'tab':
                    $html .= ' ';
                    break;

                case 'ptab':
                    $html .= ' ';
                    break;

                case 'sym':
                    $html .= Result::format(stripos($this->attribute($node, 'font'), 'wingdings') === 0 ? self::symbol($this->attribute($node, 'char')) : '', $format);
                    break;

                case 'noBreakHyphen':
                    $html .= '‑';
                    break;

                case 'br':
                case 'cr':
                    if (!\in_array($this->attribute($node, 'type'), ['page', 'column'], true)) {
                        $html .= '<br>';
                    }
                    break;

                case 'footnoteReference':
                case 'endnoteReference':
                    $this->noteReference($node, $html);
                    break;

                case 'drawing':
                case 'pict':
                case 'object':
                    $this->drawing($node, $html);
                    break;

                case 'AlternateContent':
                    // Both branches show the same thing, so take one.
                    $branch = $this->child($node, 'Choice') ?? $this->child($node, 'Fallback');

                    if ($branch) {
                        $this->runContent($branch, $html, $format);
                    }
                    break;
            }
        }
    }

    /** Word stores signs from fonts like Wingdings by their place in the font. These are the ones that people use most. */
    private static function symbol(string $code): string
    {
        return [
            'A8' => '☐', '6F' => '☐', '71' => '☐', 'FE' => '☑', 'FD' => '☒', 'FC' => '✓', 'FB' => '✗', 'E0' => '→', 'DF' => '←', 'E1' => '↑', 'E2' => '↓',
            'B7' => '•', 'A7' => '▪', '6E' => '■', '6C' => '●', '4A' => '☺', '4C' => '☹', '28' => '☎', '2A' => '✉',
        ][substr(strtoupper($code), -2)] ?? '';
    }

    private function fieldCharacter(string $type, string &$html): void
    {
        if ($type === 'begin') {
            $this->fields[] = ['instruction' => '', 'start' => null];

            return;
        }

        $field = array_key_last($this->fields);

        if ($field === null) {
            return;
        }

        if ($type === 'separate') {
            $this->fields[$field]['start'] = \strlen($html);
        } elseif ($type === 'end') {
            ['instruction' => $instruction, 'start' => $start] = array_pop($this->fields);

            if ($start !== null && $start <= \strlen($html)) {
                $html = substr($html, 0, $start) . $this->fieldLink($instruction, substr($html, $start));
            }
        }
    }

    private function fieldLink(string $instruction, string $html): string
    {
        if (preg_match('/^\s*HYPERLINK\s+"([^"]+)"/i', $instruction, $match)) {
            $place = !str_contains($match[1], '#') && preg_match('/\\\\l\s+"([^"]+)"/i', $instruction, $anchor) ? '#' . $anchor[1] : '';

            return Result::link($match[1] . $place, $this->plainLink($html));
        }

        return $html;
    }

    /** Word underlines links itself; the template of the site does that here. */
    private function plainLink(string $html): string
    {
        return preg_replace('#</?u>#', '', $html) ?? $html;
    }

    private function noteReference(\DOMElement $node, string &$html): void
    {
        $key = $node->localName . $this->attribute($node, 'id');

        if (!isset($this->notes[$key])) {
            return;
        }

        $note = $this->notes[$key];
        unset($this->notes[$key]);
        $parts  = [];
        $fields = $this->fields;

        // Also the paragraphs in a table, because a note has no room for a table.
        foreach ($note->getElementsByTagNameNS($note->namespaceURI, 'p') as $paragraph) {
            if (!\in_array($paragraph->parentNode->localName, ['txbxContent', 'del', 'moveFrom'], true)) {
                $this->fields = [];
                $text         = '';
                $this->inline($paragraph, $text, []);
                $parts[] = $text;
            }
        }

        $this->fields = $fields;
        $html        .= $this->result->note(implode('<br>', $parts));
    }

    private function drawing(\DOMElement $drawing, string &$html): void
    {
        foreach ($drawing->getElementsByTagNameNS('*', 'txbxContent') as $box) {
            $this->textBoxes[] = $box;
        }

        $width = $height = 0;
        $alt   = '';

        foreach ($drawing->getElementsByTagNameNS('*', 'extent') as $extent) {
            $width  = (int) round((int) $extent->getAttribute('cx') / self::EMU_PER_PIXEL);
            $height = (int) round((int) $extent->getAttribute('cy') / self::EMU_PER_PIXEL);
            break;
        }

        foreach ($drawing->getElementsByTagNameNS('*', 'docPr') as $description) {
            $alt = $description->getAttribute('descr');
            break;
        }

        // Diagrams and charts are not pictures, and only Word can draw them.
        foreach (['chart', 'relIds'] as $name) {
            foreach ($drawing->getElementsByTagNameNS('*', $name) as $unused) {
                $html .= $this->result->missingImage(($name === 'chart' ? 'chart-' : 'diagram-') . ++$this->diagrams, $alt);
            }
        }

        $images = [];

        foreach (['blip', 'imagedata'] as $name) {
            foreach ($drawing->getElementsByTagNameNS('*', $name) as $image) {
                // Pictures inside a text box come along with that text box.
                if (!$this->insideTextBox($image, $drawing)) {
                    $images[] = $image;
                }
            }
        }

        foreach ($images as $image) {
            $relation = $this->relations[$this->attribute($image, 'embed') ?: $this->attribute($image, 'link') ?: $this->attribute($image, 'id')] ?? null;

            // The size belongs to the whole drawing, so it only fits when there is one picture.
            $single = \count($images) === 1;
            $text   = $alt ?: $image->getAttribute('o:title');

            if (!$relation) {
                $html .= $this->result->missingImage('image', $text);
            } elseif ($relation['external']) {
                $html .= $this->result->linkedImage($relation['target'], $text);
            } else {
                $data  = $this->package->image($relation['target']);
                $html .= $this->result->image($data, $text, $single ? $width : 0, $single ? $height : 0, $this->crop($image))
                    ?? $this->result->missingImage(basename($relation['target']), $text);
            }
        }
    }

    /** @return ?array{inches: bool, left: float, top: float, right: float, bottom: float} */
    private function crop(\DOMElement $image): ?array
    {
        $rectangle = $image->parentNode instanceof \DOMElement ? $this->child($image->parentNode, 'srcRect') : null;
        $side      = fn (string $name): float => min(1, max(0, (int) $rectangle?->getAttribute($name) / 100000));
        $crop      = ['inches' => false, 'left' => $side('l'), 'top' => $side('t'), 'right' => $side('r'), 'bottom' => $side('b')];

        return $crop['left'] + $crop['top'] + $crop['right'] + $crop['bottom'] > 0 ? $crop : null;
    }

    private function insideTextBox(\DOMNode $node, \DOMElement $until): bool
    {
        for ($parent = $node->parentNode; $parent && $parent !== $until; $parent = $parent->parentNode) {
            if ($parent->localName === 'txbxContent') {
                return true;
            }
        }

        return false;
    }

    private function table(\DOMElement $table): void
    {
        $rows = [];
        $open = [];

        foreach ($this->unwrap($table, 'tr') as $row) {
            $header = $this->child($this->child($row, 'trPr'), 'tblHeader') !== null;
            $column = (int) $this->value($this->child($this->child($row, 'trPr'), 'gridBefore'));
            $cells  = [];

            foreach ($this->unwrap($row, 'tc') as $cell) {
                $properties = $this->child($cell, 'tcPr');
                $span       = max(1, min(1000, (int) $this->value($this->child($properties, 'gridSpan'))));
                $merge      = $this->child($properties, 'vMerge');

                if ($merge && $this->value($merge) !== 'restart' && isset($open[$column])) {
                    [$openRow, $openCell] = $open[$column];

                    if ($openRow === \count($rows)) {
                        $cells[$openCell]['rowspan']++;
                    } else {
                        $rows[$openRow][$openCell]['rowspan']++;
                    }

                    $column += $span;
                    continue;
                }

                unset($open[$column]);

                if ($merge) {
                    $open[$column] = [\count($rows), \count($cells)];
                }

                $cells[] = [
                    'html'    => $this->result->cell(fn () => $this->blocks($cell)),
                    'header'  => $header,
                    'colspan' => $span,
                    'rowspan' => 1,
                ];
                $column += $span;
            }

            $rows[] = $cells;
        }

        $this->result->table($rows);
    }

    /** @return \DOMElement[] The rows or cells, also those inside a content control. */
    private function unwrap(\DOMElement $parent, string $name): array
    {
        $found = [];

        foreach ($this->children($parent) as $node) {
            if ($node->localName === $name) {
                $found[] = $node;
            } elseif (\in_array($node->localName, ['sdt', 'sdtContent', 'customXml', 'ins'], true)) {
                array_push($found, ...$this->unwrap($node, $name));
            }
        }

        return $found;
    }

    private function readRelations(): void
    {
        $document = $this->package->xml($this->folder . '_rels/' . basename($this->main) . '.rels');

        foreach ($document ? $this->children($document->documentElement) : [] as $node) {
            $target   = $node->getAttribute('Target');
            $external = $node->getAttribute('TargetMode') === 'External';

            if (!$external) {
                $target = str_starts_with($target, '/') ? substr($target, 1) : $this->normalise($this->folder . $target);
            }

            $this->relations[$node->getAttribute('Id')] = ['target' => $target, 'external' => $external];
        }
    }

    private function normalise(string $path): string
    {
        $parts = [];

        foreach (explode('/', $path) as $part) {
            if ($part === '..') {
                array_pop($parts);
            } elseif ($part !== '.' && $part !== '') {
                $parts[] = $part;
            }
        }

        return implode('/', $parts);
    }

    private function readStyles(): void
    {
        $document = $this->package->xml($this->folder . 'styles.xml');

        if ($document && $size = $this->find($document->documentElement, ['docDefaults', 'rPrDefault', 'rPr', 'sz'])) {
            $this->defaultSize = (int) $this->value($size) ?: $this->defaultSize;
        }

        foreach ($document ? $this->children($document->documentElement) : [] as $node) {
            if ($node->localName !== 'style') {
                continue;
            }

            $id         = $this->attribute($node, 'styleId');
            $name       = strtolower($this->value($this->child($node, 'name')));
            $paragraph  = $this->child($node, 'pPr');
            $properties = $this->child($node, 'rPr');
            $outline    = $this->child($paragraph, 'outlineLvl');
            $number     = $this->child($paragraph, 'numPr');
            $level      = $outline ? (int) $this->value($outline) + 1 : null;

            // Word keeps the English names of its own styles, whatever its language is.
            if (preg_match('/^heading ([1-9])$/', $name, $match)) {
                $level = (int) $match[1];
            } elseif ($name === 'title') {
                $level = 0;
            }

            $this->styles[$id] = [
                'parent' => $this->value($this->child($node, 'basedOn')),
                'level'  => $level,
                'toc'    => preg_match('/^(toc [1-9]|toc heading)$/', $name) === 1,
                'quote'  => \in_array($name, ['quote', 'intense quote', 'block text', 'block quotation', 'quotations'], true),
                'align'  => $this->value($this->child($paragraph, 'jc')),
                'format' => $properties ? $this->format($properties) : [],
                'list'   => $number ? [
                    $this->value($this->child($number, 'numId')),
                    (int) $this->value($this->child($number, 'ilvl')),
                ] : null,
            ];

            if ($this->attribute($node, 'type') === 'paragraph' && \in_array($this->attribute($node, 'default'), ['1', 'true'], true)) {
                $this->defaultStyle = $id;
            }
        }
    }

    /** @return array{level: ?int, toc: bool, quote: bool, align: string, format: array<string, bool>, list: ?array{0: string, 1: int}} */
    private function style(string $id): array
    {
        $result = ['level' => null, 'toc' => false, 'quote' => false, 'align' => '', 'format' => [], 'list' => null];
        $seen   = [];

        while (isset($this->styles[$id]) && !isset($seen[$id])) {
            $seen[$id]        = true;
            $style            = $this->styles[$id];
            $result['level'] ??= $style['level'];
            $result['list']  ??= $style['list'];
            $result['toc']     = $result['toc'] || $style['toc'];
            $result['quote']   = $result['quote'] || $style['quote'];
            $result['align']   = $result['align'] ?: $style['align'];
            $result['format'] += $style['format'];
            $id                = $style['parent'];
        }

        return $result;
    }

    /**
     * The template of the site decides what a heading looks like.
     *
     * @param array<string, bool> $format
     *
     * @return array<string, bool>
     */
    private static function headingFormat(array $format): array
    {
        return array_intersect_key($format, ['hidden' => true, 'size' => true]);
    }

    /** @return array<string, bool> */
    private function format(\DOMElement $properties): array
    {
        $format = [];

        foreach (['b' => 'bold', 'i' => 'italic', 'strike' => 'strike', 'dstrike' => 'strike', 'vanish' => 'hidden'] as $tag => $key) {
            if ($node = $this->child($properties, $tag)) {
                $format[$key] = !\in_array($this->value($node), ['0', 'false', 'off'], true);
            }
        }

        if ($size = (int) $this->value($this->child($properties, 'sz'))) {
            $format['size'] = $size;
        }

        if ($node = $this->child($properties, 'u')) {
            $format['underline'] = $this->value($node) !== 'none';
        }

        if ($node = $this->child($properties, 'vertAlign')) {
            $format['sup'] = $this->value($node) === 'superscript';
            $format['sub'] = $this->value($node) === 'subscript';
        }

        return $format;
    }

    private function readNumbering(): void
    {
        $document = $this->package->xml($this->folder . 'numbering.xml');
        $abstract = [];

        foreach ($document ? $this->children($document->documentElement) : [] as $node) {
            if ($node->localName === 'abstractNum') {
                foreach ($this->children($node) as $level) {
                    if ($level->localName === 'lvl') {
                        $start = $this->child($level, 'start');

                        $abstract[$this->attribute($node, 'abstractNumId')][(int) $this->attribute($level, 'ilvl')] = [
                            'format' => $this->value($this->child($level, 'numFmt')) ?: 'decimal',
                            'start'  => $start ? (int) $this->value($start) : 1,
                        ];
                    }
                }
            } elseif ($node->localName === 'num') {
                $id       = $this->attribute($node, 'numId');
                $parent   = $this->value($this->child($node, 'abstractNumId'));
                $levels   = $abstract[$parent] ?? [];
                $restarts = [];

                foreach ($this->children($node) as $override) {
                    $start = $this->child($override, 'startOverride');

                    if ($start) {
                        $level            = (int) $this->attribute($override, 'ilvl');
                        $restarts[$level] = true;

                        if (isset($levels[$level])) {
                            $levels[$level]['start'] = (int) $this->value($start);
                        }
                    }
                }

                $this->numbering[$id] = ['parent' => 'list' . $parent, 'restarts' => $restarts, 'levels' => $levels];
            }
        }
    }

    private function readNotes(string $file, string $element): void
    {
        $document = $this->package->xml($this->folder . $file . '.xml');

        foreach ($document ? $this->children($document->documentElement) : [] as $node) {
            if ($node->localName === $element && \in_array($this->attribute($node, 'type'), ['', 'normal'], true)) {
                $this->notes[$element . 'Reference' . $this->attribute($node, 'id')] = $node;
            }
        }
    }

    /** @return \Generator<int, \DOMElement> One by one, because a list of all of them takes a lot of memory. */
    private function children(\DOMElement $parent): \Generator
    {
        for ($node = $parent->firstChild; $node; $node = $node->nextSibling) {
            if ($node instanceof \DOMElement) {
                yield $node;
            }
        }
    }

    private function child(?\DOMElement $parent, string $name): ?\DOMElement
    {
        for ($node = $parent?->firstChild; $node; $node = $node->nextSibling) {
            if ($node instanceof \DOMElement && $node->localName === $name) {
                return $node;
            }
        }

        return null;
    }

    /** @param string[] $path */
    private function find(\DOMElement $node, array $path): ?\DOMElement
    {
        foreach ($path as $name) {
            $node = $this->child($node, $name);

            if ($node === null) {
                return null;
            }
        }

        return $node;
    }

    private function value(?\DOMElement $node): string
    {
        return $node ? $this->attribute($node, 'val') : '';
    }

    /** Word uses two sets of namespaces, so look at the name only. */
    private function attribute(\DOMElement $node, string $name): string
    {
        foreach ($node->attributes as $attribute) {
            if ($attribute->localName === $name) {
                return $attribute->value;
            }
        }

        return '';
    }
}
