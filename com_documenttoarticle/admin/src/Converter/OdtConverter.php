<?php

/**
 * @package    Document To Article
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Converter;

\defined('_JEXEC') or die;

/** Reads text documents of LibreOffice and OpenOffice. */
final class OdtConverter
{
    private const TEXT  = 'urn:oasis:names:tc:opendocument:xmlns:text:1.0';
    private const STYLE = 'urn:oasis:names:tc:opendocument:xmlns:style:1.0';
    private const FO    = 'urn:oasis:names:tc:opendocument:xmlns:xsl-fo-compatible:1.0';
    private const TABLE = 'urn:oasis:names:tc:opendocument:xmlns:table:1.0';
    private const SVG   = 'urn:oasis:names:tc:opendocument:xmlns:svg-compatible:1.0';
    private const DRAW  = 'urn:oasis:names:tc:opendocument:xmlns:drawing:1.0';
    private const XLINK = 'http://www.w3.org/1999/xlink';

    private const PIXELS_PER_UNIT = ['cm' => 96 / 2.54, 'mm' => 96 / 25.4, 'in' => 96, 'pt' => 96 / 72, 'pc' => 16, 'px' => 1];

    /** LibreOffice has the first, and keeps the others in a document that comes from Word. */
    private const QUOTES = ['quotations', 'quote', 'intense quote', 'block text', 'block quotation'];

    private Result $result;

    /** @var array<string, array<string, mixed>> */
    private array $styles = [];

    /** @var array<string, array<int, array{ordered: bool, start: int}>> */
    private array $lists = [];

    private int $listCount = 0;

    /** @var array<string, string> */
    private array $listNames = [];

    /** @var \DOMElement[] */
    private array $textBoxes = [];

    /** The size of letters of which nothing else is said, in half points. */
    private int $defaultSize = 24;

    /** @var array<int, int> How much text of each size there is in this paragraph. */
    private array $sizes = [];

    /** @var array<int, int> The same, for the whole document. */
    private array $allSizes = [];

    public function __construct(private Package $package)
    {
    }

    public function convert(): Result
    {
        $this->result = new Result();
        $manifest     = $this->package->text('META-INF/manifest.xml');

        if ($manifest !== null && str_contains($manifest, 'encryption-data')) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_PASSWORD');
        }

        $document = $this->package->xml('content.xml');
        $body     = $document ? $this->child($this->child($document->documentElement, 'body'), 'text') : null;

        if ($body === null) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_DAMAGED');
        }

        $this->readStyles($this->package->xml('styles.xml'));
        $this->readStyles($document);
        $this->blocks($body);
        $this->result->guessHeadings($this->allSizes);

        return $this->result;
    }

    private function blocks(\DOMElement $parent): void
    {
        foreach ($this->children($parent) as $node) {
            switch ($node->localName) {
                case 'h':
                    $this->heading($node);
                    break;

                case 'p':
                    $this->paragraph($node);
                    break;

                case 'list':
                    $this->list($node, 0, '', $this->listName($node));
                    break;

                case 'table':
                    $this->table($node);
                    break;

                case 'section':
                    $this->blocks($node);
                    break;

                case 'frame':
                case 'g':
                case 'custom-shape':
                case 'rect':
                case 'ellipse':
                case 'circle':
                case 'polygon':
                case 'path':
                case 'caption':
                    // Pictures that are anchored to a page instead of to a paragraph.
                    [$html, $boxes] = $this->capture(fn (string &$html) => $this->drawing($node, $html));
                    $this->result->paragraph($html);
                    $this->boxes($boxes);
                    break;
            }
        }
    }

    private function heading(\DOMElement $node): void
    {
        $style          = $this->style($node->getAttributeNS(self::TEXT, 'style-name'));
        // The template of the site decides what a heading looks like.
        $format         = array_intersect_key($style['format'], ['hidden' => true]);
        [$html, $boxes] = $this->capture(fn (string &$html) => $this->inline($node, $html, $format));
        $level          = (int) $node->getAttributeNS(self::TEXT, 'outline-level') ?: 1;
        $this->result->heading($style['title'] ? 0 : $level, $html);
        $this->boxes($boxes);
    }

    private function paragraph(\DOMElement $node): void
    {
        $this->sizes    = [];
        $style          = $this->style($node->getAttributeNS(self::TEXT, 'style-name'));
        [$html, $boxes] = $this->capture(fn (string &$html) => $this->inline($node, $html, $style['format']));

        if ($style['title']) {
            $this->result->heading(0, $html);
        } else {
            $this->result->paragraph($html, $style['align'], $style['quote'], $this->sizes ? min(array_keys($this->sizes)) : 0);
        }

        $this->boxes($boxes);
    }

    private function listName(\DOMElement $list): string
    {
        $continues = $list->getAttributeNS(self::TEXT, 'continue-list');

        if (isset($this->listNames[$continues])) {
            $name = $this->listNames[$continues];
        } elseif ($list->getAttributeNS(self::TEXT, 'continue-numbering') === 'true') {
            $name = 'list' . $this->listCount;
        } else {
            $name = 'list' . ++$this->listCount;
        }

        // The namespace of xml:id depends on the program that wrote the file.
        $this->listNames[$list->getAttribute('xml:id')] = $name;

        return $name;
    }

    private function list(\DOMElement $list, int $level, string $styleName, string $name): void
    {
        $styleName = $list->getAttributeNS(self::TEXT, 'style-name') ?: $styleName;
        $settings  = $this->lists[$styleName][$level + 1] ?? $this->lists[$styleName][1] ?? ['ordered' => false, 'start' => 1];

        foreach ($this->children($list) as $item) {
            if (!\in_array($item->localName, ['list-item', 'list-header'], true)) {
                continue;
            }

            $first = true;

            foreach ($this->children($item) as $node) {
                if ($node->localName === 'list') {
                    $this->list($node, $level + 1, $styleName, $name);
                } elseif ($node->localName === 'h') {
                    $this->heading($node);
                } elseif ($node->localName === 'p') {
                    $style          = $this->style($node->getAttributeNS(self::TEXT, 'style-name'));
                    [$html, $boxes] = $this->capture(fn (string &$html) => $this->inline($node, $html, $style['format']));
                    $this->result->listItem($level, $settings['ordered'], $html, $name, $settings['start'], !$first);
                    $this->boxes($boxes);
                    $first = false;
                }
            }
        }
    }

    /** @return array{0: string, 1: \DOMElement[]} */
    private function capture(callable $write): array
    {
        $outer           = $this->textBoxes;
        $this->textBoxes = [];
        $html            = '';
        $write($html);
        $boxes           = $this->textBoxes;
        $this->textBoxes = $outer;

        return [$html, $boxes];
    }

    /** @param \DOMElement[] $boxes */
    private function boxes(array $boxes): void
    {
        foreach ($boxes as $box) {
            $this->blocks($box);
        }
    }

    /** @param array<string, bool> $format */
    private function inline(\DOMElement $parent, string &$html, array $format): void
    {
        foreach ($parent->childNodes as $node) {
            if ($node instanceof \DOMText) {
                $this->measure($node->data, $format);
                // Line ends in the file are not line ends in the text.
                $html .= empty($format['hidden']) ? Result::format(Result::text(preg_replace('/[ \t\r\n]+/', ' ', $node->data) ?? ''), $format) : '';
                continue;
            }

            if (!$node instanceof \DOMElement) {
                continue;
            }

            switch ($node->localName) {
                case 'span':
                    $style = $this->style($node->getAttributeNS(self::TEXT, 'style-name'));
                    $this->inline($node, $html, array_merge($format, $style['format']));
                    break;

                case 'a':
                    if ($node->namespaceURI !== self::TEXT) {
                        $this->drawing($node, $html);
                        break;
                    }

                    $inner = '';
                    $this->inline($node, $inner, array_merge($format, ['underline' => false]));
                    $html .= Result::link($node->getAttributeNS(self::XLINK, 'href'), preg_replace('#</?u>#', '', $inner) ?? $inner);
                    break;

                case 's':
                    $html .= ' ';
                    break;

                case 'tab':
                    $html .= ' ';
                    break;

                case 'line-break':
                    $html .= '<br>';
                    break;

                case 'note':
                    $this->note($node, $html);
                    break;

                case 'frame':
                case 'g':
                case 'custom-shape':
                    $this->drawing($node, $html);
                    break;

                case 'annotation':
                case 'annotation-end':
                case 'tracked-changes':
                case 'ruby-text':
                    break;

                default:
                    if ($node->namespaceURI === self::DRAW) {
                        // Other shapes, such as a rectangle.
                        $this->drawing($node, $html);
                        break;
                    }

                    // Page numbers, dates and other fields hold their text.
                    $this->inline($node, $html, $format);
            }
        }
    }

    /** @param array<string, bool|int> $format */
    private function measure(string $text, array $format): void
    {
        if ($length = empty($format['hidden']) ? mb_strlen(trim($text)) : 0) {
            $size                  = $format['size'] ?? $this->defaultSize;
            $this->sizes[$size]    = ($this->sizes[$size] ?? 0) + $length;
            $this->allSizes[$size] = ($this->allSizes[$size] ?? 0) + $length;
        }
    }

    private function note(\DOMElement $note, string &$html): void
    {
        $parts = [];
        $sizes = $this->sizes;

        foreach ($this->children($this->child($note, 'note-body')) as $paragraph) {
            if (\in_array($paragraph->localName, ['p', 'h'], true)) {
                $text = '';
                $this->inline($paragraph, $text, []);
                $parts[] = $text;
            }
        }

        $this->sizes = $sizes;
        $html       .= $this->result->note(implode('<br>', $parts));
    }

    private function drawing(\DOMElement $drawing, string &$html): void
    {
        if ($drawing->localName !== 'frame') {
            foreach ($this->children($drawing) as $node) {
                if ($node->namespaceURI === self::DRAW) {
                    $this->drawing($node, $html);
                } elseif ($node->localName === 'p') {
                    // Text that is written in a shape.
                    $html .= ($html === '' ? '' : ' ');
                    $this->inline($node, $html, []);
                }
            }

            return;
        }

        if ($box = $this->child($drawing, 'text-box')) {
            $this->textBoxes[] = $box;

            return;
        }

        if (($formula = $this->formula($this->child($drawing, 'object'))) !== '') {
            $html .= $formula;

            return;
        }

        $alt = $this->child($drawing, 'desc') ?? $this->child($drawing, 'title');
        $alt = $alt ? $alt->textContent : '';
        $all = array_filter(iterator_to_array($this->children($drawing), false), static fn ($node) => $node->localName === 'image');

        if (!$all) {
            // An object without a picture of what it looks like, such as a chart.
            $html .= $this->child($drawing, 'object') ? $this->result->missingImage('object', $alt) : '';

            return;
        }

        $width  = $this->pixels($drawing->getAttributeNS(self::SVG, 'width'));
        $height = $this->pixels($drawing->getAttributeNS(self::SVG, 'height'));
        $crop   = $this->styles[$drawing->getAttributeNS(self::DRAW, 'style-name')]['crop'] ?? null;
        $path   = '';

        // A frame can hold the same picture in several formats; use the first that a browser can show.
        foreach ($all as $image) {
            $path   = preg_replace('#^\./#', '', $image->getAttributeNS(self::XLINK, 'href')) ?? '';
            $inside = $path === '' || !$this->package->has($path) ? null : $this->result->image($this->package->image($path), $alt, $width, $height, $crop);

            if ($inside !== null) {
                $html .= $inside;

                return;
            }
        }

        $html .= $path === '' || $this->package->has($path)
            ? $this->result->missingImage(basename($path) ?: 'image', $alt)
            : $this->result->linkedImage($path, $alt);
    }

    /** The text of a formula, which is a document of its own inside the document. */
    private function formula(?\DOMElement $object): string
    {
        if ($object === null) {
            return '';
        }

        $path     = trim(preg_replace('#^\./#', '', $object->getAttributeNS(self::XLINK, 'href')) ?? '', '/');
        $document = $path === '' ? null : $this->package->xml($path . '/content.xml');
        $formula  = $document ? $document->documentElement : $this->child($object, 'math');

        return $formula?->localName === 'math' ? MathMl::html($formula) : '';
    }

    /** @return ?array{inches: bool, left: float, top: float, right: float, bottom: float} */
    private function crop(?\DOMElement $properties): ?array
    {
        if (!preg_match('/^rect\(([^)]+)\)$/', $properties?->getAttributeNS(self::FO, 'clip') ?? '', $match)) {
            return null;
        }

        $sides = array_map(fn (string $side): float => max(0, $this->pixels($side) / 96), preg_split('/[\s,]+/', trim($match[1])) ?: []);

        return \count($sides) === 4 && array_sum($sides) > 0
            ? ['inches' => true, 'top' => $sides[0], 'right' => $sides[1], 'bottom' => $sides[2], 'left' => $sides[3]]
            : null;
    }

    private function pixels(string $length): int
    {
        return preg_match('/^([\d.]+)(cm|mm|in|pt|pc|px)$/', $length, $match)
            ? (int) round((float) $match[1] * self::PIXELS_PER_UNIT[$match[2]])
            : 0;
    }

    private function table(\DOMElement $table): void
    {
        $rows = [];

        foreach ($this->rows($table, false) as [$row, $header]) {
            $cells = [];

            foreach ($this->children($row) as $cell) {
                if ($cell->localName !== 'table-cell') {
                    continue;
                }

                $data = [
                    'html'    => $this->result->cell(fn () => $this->blocks($cell)),
                    'header'  => $header,
                    'colspan' => max(1, min(1000, (int) $cell->getAttributeNS(self::TABLE, 'number-columns-spanned'))),
                    'rowspan' => max(1, min(1000, (int) $cell->getAttributeNS(self::TABLE, 'number-rows-spanned'))),
                ];

                // Repeated cells are a way to save space; nobody makes tables of more than a hundred columns.
                $repeat = min(100, max(1, (int) $cell->getAttributeNS(self::TABLE, 'number-columns-repeated')));

                for ($i = 0; $i < $repeat; $i++) {
                    $cells[] = $data;
                }
            }

            $rows[] = $cells;
        }

        $this->result->table($rows);
    }

    /** @return array<int, array{0: \DOMElement, 1: bool}> */
    private function rows(\DOMElement $parent, bool $header): array
    {
        $rows = [];

        foreach ($this->children($parent) as $node) {
            if ($node->localName === 'table-row') {
                $rows[] = [$node, $header];
            } elseif (\in_array($node->localName, ['table-header-rows', 'table-rows', 'table-row-group'], true)) {
                array_push($rows, ...$this->rows($node, $header || $node->localName === 'table-header-rows'));
            }
        }

        return $rows;
    }

    private function readStyles(?\DOMDocument $document): void
    {
        foreach ($document ? $this->children($document->documentElement) : [] as $group) {
            if (!\in_array($group->localName, ['styles', 'automatic-styles'], true)) {
                continue;
            }

            foreach ($this->children($group) as $node) {
                $name = $node->getAttributeNS(self::STYLE, 'name');

                if ($node->localName === 'list-style') {
                    foreach ($this->children($node) as $level) {
                        $this->lists[$name][(int) $level->getAttributeNS(self::TEXT, 'level')] = [
                            'ordered' => $level->localName === 'list-level-style-number' && $level->getAttributeNS(self::STYLE, 'num-format') !== '',
                            'start'   => (int) ($level->getAttributeNS(self::TEXT, 'start-value') ?: 1),
                        ];
                    }
                } elseif ($node->localName === 'default-style' && $node->getAttributeNS(self::STYLE, 'family') === 'paragraph') {
                    $this->defaultSize = $this->format($this->child($node, 'text-properties'))['size'] ?? $this->defaultSize;
                } elseif ($node->localName === 'style') {
                    $this->styles[$name] = [
                        'parent' => $node->getAttributeNS(self::STYLE, 'parent-style-name'),
                        'align'  => $this->child($node, 'paragraph-properties')?->getAttributeNS(self::FO, 'text-align') ?? '',
                        'format' => $this->format($this->child($node, 'text-properties')),
                        'crop'   => $this->crop($this->child($node, 'graphic-properties')),
                    ];
                }
            }
        }
    }

    /** @return array{title: bool, quote: bool, align: string, format: array<string, bool>} */
    private function style(string $name): array
    {
        $result = ['title' => false, 'quote' => false, 'align' => '', 'format' => []];
        $seen   = [];

        while ($name !== '' && !isset($seen[$name])) {
            $seen[$name]      = true;
            $result['title']  = $result['title'] || $name === 'Title';
            $result['quote']  = $result['quote'] || \in_array(strtolower(str_replace('_20_', ' ', $name)), self::QUOTES, true);
            $style            = $this->styles[$name] ?? ['parent' => '', 'align' => '', 'format' => []];
            $result['align']  = $result['align'] ?: $style['align'];
            $result['format'] += $style['format'];
            $name             = $style['parent'];
        }

        if ($result['align'] === 'end') {
            $result['align'] = 'right';
        }

        return $result;
    }

    /** @return array<string, bool> */
    private function format(?\DOMElement $properties): array
    {
        if ($properties === null) {
            return [];
        }

        $format = [];

        if ($properties->getAttributeNS(self::TEXT, 'display') === 'none') {
            $format['hidden'] = true;
        }

        if (($weight = $properties->getAttributeNS(self::FO, 'font-weight')) !== '') {
            $format['bold'] = $weight === 'bold' || (int) $weight >= 600;
        }

        if (preg_match('/^([\d.]+)pt$/', $properties->getAttributeNS(self::FO, 'font-size'), $match) && (float) $match[1] > 0) {
            $format['size'] = (int) round((float) $match[1] * 2);
        }

        if (($slant = $properties->getAttributeNS(self::FO, 'font-style')) !== '') {
            $format['italic'] = $slant !== 'normal';
        }

        if (($line = $properties->getAttributeNS(self::STYLE, 'text-underline-style')) !== '') {
            $format['underline'] = $line !== 'none';
        }

        if (($line = $properties->getAttributeNS(self::STYLE, 'text-line-through-style')) !== '') {
            $format['strike'] = $line !== 'none';
        }

        if (($position = $properties->getAttributeNS(self::STYLE, 'text-position')) !== '') {
            $format['sup'] = str_starts_with($position, 'super') || (int) $position > 0;
            $format['sub'] = str_starts_with($position, 'sub') || (int) $position < 0;
        }

        return $format;
    }

    /** @return \Generator<int, \DOMElement> One by one, because a list of all of them takes a lot of memory. */
    private function children(?\DOMElement $parent): \Generator
    {
        for ($node = $parent?->firstChild; $node; $node = $node->nextSibling) {
            if ($node instanceof \DOMElement) {
                yield $node;
            }
        }
    }

    private function child(?\DOMElement $parent, string $name): ?\DOMElement
    {
        foreach ($this->children($parent) as $node) {
            if ($node->localName === $name) {
                return $node;
            }
        }

        return null;
    }
}
