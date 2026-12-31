<?php

/**
 * @package    Document To Article
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Converter;

\defined('_JEXEC') or die;

/**
 * Builds the article from the parts of HTML it knows.
 *
 * Nothing of the HTML itself is copied: every tag in the article is written by Result. So a script or a strange
 * attribute has no way to get in.
 *
 * What holds for the text inside an element is in an array: the formats of Result, and "link" and "align".
 */
abstract class HtmlReader
{
    private const FORMATS = [
        'strong' => 'bold', 'b' => 'bold', 'em' => 'italic', 'i' => 'italic', 'del' => 'strike', 's' => 'strike',
        'strike' => 'strike', 'u' => 'underline', 'ins' => 'underline', 'sub' => 'sub', 'sup' => 'sup',
    ];

    /** Elements of which the content is not text of the document either. */
    private const DROPPED = [
        'script', 'style', 'iframe', 'object', 'embed', 'applet', 'noscript', 'noembed', 'noframes', 'template', 'svg', 'math',
        'head', 'title', 'meta', 'link', 'base', 'select', 'button', 'textarea', 'audio', 'video', 'canvas', 'map',
    ];

    private const BLOCKS = [
        'p', 'div', 'section', 'article', 'aside', 'header', 'footer', 'main', 'nav', 'details', 'summary', 'center', 'address',
        'figure', 'figcaption', 'dl', 'dt', 'dd', 'form', 'fieldset', 'legend', 'html', 'body',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'menu', 'dir', 'li', 'table', 'pre', 'hr', 'blockquote',
    ];

    private const INLINE = [
        'a', 'abbr', 'acronym', 'bdi', 'bdo', 'big', 'cite', 'data', 'dfn', 'font', 'label', 'mark', 'picture', 'q', 'ruby',
        'small', 'source', 'span', 'time', 'var', 'wbr', 'tbody', 'thead', 'tfoot', 'tr', 'td', 'th', 'caption', 'col', 'colgroup',
    ];

    /** Blocks that mean something themselves. The others only hold text or other blocks. */
    private const SPECIAL = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'menu', 'dir', 'table', 'pre', 'hr', 'blockquote'];

    protected Result $result;

    /** @var string[] Images that are in the document itself, as base64. */
    private array $images = [];

    private int $listCount = 0;

    private ?string $findBlock = null;

    /** Images inside the text are very long, so keep them apart while others work on the text. */
    protected function takeImages(string $source): string
    {
        return preg_replace_callback('#data:image/[\w+.-]++;base64,([A-Za-z0-9+/=]++)#', function (array $match): string {
            $this->images[] = $match[1];

            return 'data:image/' . array_key_last($this->images);
        }, $source) ?? $source;
    }

    protected function parse(string $html): \DOMElement
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        // The parser guesses the encoding, so give it nothing to guess.
        $loaded   = $document->loadHTML(mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8'), LIBXML_NONET | LIBXML_COMPACT);
        $fatal    = array_filter(libxml_get_errors(), static fn ($error) => $error->level === LIBXML_ERR_FATAL);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$loaded || $fatal || !$document->documentElement) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_DAMAGED');
        }

        return $document->documentElement;
    }

    /** Whether to leave out an element with everything in it. */
    protected function skips(\DOMElement $node): bool
    {
        return \in_array($node->localName, self::DROPPED, true);
    }

    /**
     * @param array<string, mixed> $format What holds around the element.
     *
     * @return array<string, mixed> What holds inside the element.
     */
    protected function formatOf(\DOMElement $node, array $format): array
    {
        return isset(self::FORMATS[$node->localName]) ? [self::FORMATS[$node->localName] => true] + $format : $format;
    }

    /** What to show for an element that does not exist in HTML. */
    protected function unknown(string $name): string
    {
        return '';
    }

    private function nameOf(\DOMElement $node): string
    {
        $name = $node->localName;

        return isset(self::FORMATS[$name]) || \in_array($name, self::BLOCKS, true) || \in_array($name, self::INLINE, true) ? '' : $this->unknown($name);
    }

    /** Whether a table is only there to put things next to each other. */
    protected function isLayout(\DOMElement $table): bool
    {
        return false;
    }

    /** The level of a list that is not inside another list. */
    protected function levelOf(\DOMElement $list): int
    {
        return 0;
    }

    private function isBlock(\DOMNode $node): bool
    {
        if (!$node instanceof \DOMElement || $this->skips($node)) {
            return false;
        }

        if (\in_array($node->localName, self::BLOCKS, true)) {
            return true;
        }

        $this->findBlock ??= 'boolean(.//*[self::' . implode(' or self::', self::BLOCKS) . '])';

        return $node->firstElementChild !== null && (new \DOMXPath($node->ownerDocument))->evaluate($this->findBlock, $node);
    }

    /** @param array<string, mixed> $format */
    protected function blocks(\DOMElement $parent, bool $quote = false, array $format = []): void
    {
        $html  = '';
        $flush = function () use (&$html, $quote, $format): void {
            $this->result->paragraph($html, $format['align'] ?? '', $quote);
            $html = '';
        };

        foreach ($parent->childNodes as $node) {
            if ($this->isBlock($node)) {
                $html .= $this->nameOf($node);
                $flush();
                $this->block($node, $quote, $this->inside($node, $format));
            } else {
                $this->inline($node, $html, $format);
            }
        }

        $flush();
    }

    /**
     * @param array<string, mixed> $format
     *
     * @return array<string, mixed>
     */
    private function inside(\DOMElement $node, array $format): array
    {
        $format = $this->formatOf($node, $format);

        if ($node->localName === 'a') {
            $format['link'] = $node->getAttribute('href');
        } elseif ($node->localName === 'dt') {
            $format['bold'] = true;
        }

        return $format;
    }

    /** @param array<string, mixed> $format What holds inside the element. */
    protected function block(\DOMElement $node, bool $quote, array $format): void
    {
        switch ($node->localName) {
            case 'h1':
            case 'h2':
            case 'h3':
            case 'h4':
            case 'h5':
            case 'h6':
                $this->result->heading((int) $node->localName[1], $this->content($node, $format));
                break;

            case 'ul':
            case 'ol':
            case 'menu':
            case 'dir':
                $this->list($node, $this->levelOf($node), 'list' . ++$this->listCount, $format);
                break;

            case 'table':
                $this->table($node, $quote, $format);
                break;

            case 'pre':
                $this->result->code($this->plain($node));
                break;

            case 'hr':
                $this->result->rule();
                break;

            default:
                $this->blocks($node, $quote || $node->localName === 'blockquote', $format);
        }
    }

    /** The text of an element in which every line end counts. */
    private function plain(\DOMElement $parent): string
    {
        $text = '';

        foreach ($parent->childNodes as $node) {
            if ($node instanceof \DOMText) {
                $text .= $node->data;
            } elseif ($node instanceof \DOMElement && !$this->skips($node)) {
                $text .= $node->localName === 'br' ? "\n" : $this->plain($node);
            }
        }

        return $text;
    }

    /** @param array<string, mixed> $format */
    private function list(\DOMElement $list, int $level, string $name, array $format): void
    {
        $ordered = $list->localName === 'ol';
        $start   = $list->hasAttribute('start') ? max(0, (int) $list->getAttribute('start')) : 1;

        foreach ($list->childNodes as $item) {
            if (!$item instanceof \DOMElement || $this->skips($item)) {
                continue;
            }

            $html  = '';
            $first = true;
            $flush = function () use (&$html, &$first, $level, $ordered, $name, $start): void {
                if (trim($html) !== '') {
                    $this->result->listItem($level, $ordered, $html, $name, $start, !$first);
                    $first = false;
                }

                $html = '';
            };
            $fill  = function (iterable $nodes, array $format) use (&$fill, &$html, $flush, $level, $name): void {
                foreach ($nodes as $node) {
                    if (!$this->isBlock($node)) {
                        $this->inline($node, $html, $format);
                        continue;
                    }

                    $flush();
                    $inside = $this->inside($node, $format);

                    if (\in_array($node->localName, ['ul', 'ol', 'menu', 'dir'], true)) {
                        $this->list($node, $level + 1, $name, $inside);
                    } elseif (\in_array($node->localName, self::SPECIAL, true)) {
                        $this->block($node, false, $inside);
                    } else {
                        $fill($node->childNodes, $inside);
                        $flush();
                    }
                }
            };

            $item->localName === 'li' ? $fill($item->childNodes, $this->inside($item, $format)) : $fill([$item], $format);
            $flush();
        }
    }

    /** @return \DOMElement[] The rows of this table, without those of a table inside it. */
    protected static function rows(\DOMElement $parent): array
    {
        $rows = [];

        foreach ($parent->childNodes as $node) {
            if ($node instanceof \DOMElement && $node->localName === 'tr') {
                $rows[] = $node;
            } elseif ($node instanceof \DOMElement && !\in_array($node->localName, ['table', 'td', 'th', 'caption'], true)) {
                array_push($rows, ...self::rows($node));
            }
        }

        return $rows;
    }

    /** @return \DOMElement[] */
    protected static function cells(\DOMElement $row): array
    {
        return array_values(array_filter(
            iterator_to_array($row->childNodes, false),
            static fn ($cell) => $cell instanceof \DOMElement && \in_array($cell->localName, ['td', 'th'], true)
        ));
    }

    /** @param array<string, mixed> $format */
    private function table(\DOMElement $table, bool $quote, array $format): void
    {
        foreach ($table->childNodes as $node) {
            if ($node instanceof \DOMElement && $node->localName === 'caption' && !$this->skips($node)) {
                $this->blocks($node, $quote, $this->inside($node, $format));
            }
        }

        $layout = $this->isLayout($table);
        $rows   = [];

        foreach (self::rows($table) as $row) {
            if ($this->skips($row)) {
                continue;
            }

            $cells = array_filter(self::cells($row), fn ($cell) => !$this->skips($cell));
            $names = array_unique(array_map(static fn ($cell) => $cell->localName, $cells));
            $made  = [];

            foreach ($cells as $cell) {
                $inside = $this->inside($cell, $this->inside($row, $format));

                if ($layout) {
                    $this->blocks($cell, $quote, $inside);
                    continue;
                }

                // Tables have no room for a block of its own in each cell, so the place of the text is left to the site.
                unset($inside['align']);
                $isHeader = $cell->localName === 'th';
                // A heading in front of a row is not a heading of the column.
                $isTop    = $isHeader && ($names === ['th'] || !$rows);
                $made[]   = [
                    'html'    => $this->result->cell(fn () => $this->blocks($cell, false, $isHeader && !$isTop ? ['bold' => true] + $inside : $inside)),
                    'header'  => $isTop,
                    'colspan' => max(1, min(1000, (int) $cell->getAttribute('colspan'))),
                    'rowspan' => max(1, min(1000, (int) $cell->getAttribute('rowspan'))),
                ];
            }

            if ($made) {
                $rows[] = $made;
            }
        }

        $this->result->table($rows);
    }

    /** @param array<string, mixed> $format */
    protected function content(\DOMElement $parent, array $format): string
    {
        $html = '';

        foreach ($parent->childNodes as $node) {
            $this->inline($node, $html, $format);
        }

        return $html;
    }

    /** @param array<string, mixed> $format */
    private function inline(\DOMNode $node, string &$html, array $format): void
    {
        if ($node instanceof \DOMText) {
            $html .= Result::link($format['link'] ?? '', $this->text($node->data, $format));

            return;
        }

        if ($node instanceof \DOMElement && $node->localName === 'math') {
            $html .= Result::format(MathMl::html($node), $format);

            return;
        }

        if (!$node instanceof \DOMElement || $this->skips($node)) {
            return;
        }

        $name   = $node->localName;
        $format = $this->formatOf($node, $format);

        if ($name === 'a') {
            unset($format['link']);
            $html .= Result::link($node->getAttribute('href'), $this->content($node, $format));
        } elseif (\in_array($name, ['code', 'kbd', 'samp', 'tt'], true)) {
            $html .= Result::format('<code>' . Result::text($node->textContent) . '</code>', $format);
        } elseif ($name === 'br') {
            $html .= '<br>';
        } elseif ($name === 'img') {
            $html .= Result::link($format['link'] ?? '', $this->image($node));
        } elseif ($name === 'input') {
            $html .= $node->getAttribute('type') === 'checkbox' ? ($node->hasAttribute('checked') ? '☑ ' : '☐ ') : '';
        } else {
            $html .= Result::format($this->nameOf($node), $format) . $this->content($node, $format);
        }
    }

    /** @param array<string, mixed> $format */
    protected function text(string $text, array $format): string
    {
        return Result::format(Result::text(preg_replace('/\s+/u', ' ', $text) ?? $text), $format);
    }

    protected function image(\DOMElement $image): string
    {
        return $this->picture(trim($image->getAttribute('src')), $image->getAttribute('alt'));
    }

    protected function picture(string $address, string $alt): string
    {
        if (preg_match('#^data:image/(\d+)$#', $address, $match) && isset($this->images[(int) $match[1]])) {
            return $this->result->image(base64_decode($this->images[(int) $match[1]], true) ?: null, $alt)
                ?? $this->result->missingImage('image-' . ($match[1] + 1), $alt);
        }

        if (str_starts_with($address, 'data:')) {
            return $this->result->missingImage('image', $alt);
        }

        // Mostly the document only says where a picture is.
        return $this->result->linkedImage($address, $alt);
    }
}
