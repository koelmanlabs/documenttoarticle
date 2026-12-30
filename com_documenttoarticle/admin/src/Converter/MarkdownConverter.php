<?php

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Converter;

\defined('_JEXEC') or die;

use Koelmanlabs\Component\Documenttoarticle\Administrator\Markdown\Parsedown;

/**
 * Reads Markdown.
 *
 * Parsedown turns the text into HTML, and this class builds the article from the parts of that HTML it
 * knows. So HTML that somebody wrote in the document gets no further than its text, just like in Word.
 */
final class MarkdownConverter
{
    /** No text that people write comes near these, and beyond them Parsedown takes very long or a lot of memory. */
    private const MAX_SIZE      = 1024 * 1024;
    private const MAX_LINES     = 20000;
    private const MAX_PARAGRAPH = 60000;
    private const MAX_DEPTH     = 30;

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

    private Result $result;

    private Parsedown $parser;

    /** @var string[] Images that are in the document itself, as base64. */
    private array $images = [];

    /** @var array<string, string> The Markdown of the footnotes. */
    private array $notes = [];

    private int $listCount = 0;

    public function convert(string $source): Result
    {
        $this->result = new Result();
        $this->parser = new Parsedown();
        $source       = $this->takeImages(self::decode($source));
        self::checkSize($source);
        $source       = $this->takeNotes($this->takeFrontMatter($source));

        $this->blocks($this->parse($this->parser->text($source)));

        return $this->result;
    }

    private static function decode(string $source): string
    {
        if (str_starts_with($source, "\xFF\xFE") || str_starts_with($source, "\xFE\xFF")) {
            $source = mb_convert_encoding($source, 'UTF-8', 'UTF-16');
        }

        // Text has no such characters, so this is another kind of file with the wrong name.
        if (str_contains($source, "\0")) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_NOT_A_DOCUMENT');
        }

        if (!mb_check_encoding($source, 'UTF-8')) {
            $source = mb_convert_encoding($source, 'UTF-8', 'Windows-1252');
        }

        return str_replace(["\r\n", "\r"], "\n", preg_replace('/^\x{FEFF}/u', '', $source) ?? $source);
    }

    /** Images inside the text are very long, so keep them apart while Parsedown works. */
    private function takeImages(string $source): string
    {
        return preg_replace_callback('#data:image/[\w+.-]++;base64,([A-Za-z0-9+/=]++)#', function (array $match): string {
            $this->images[] = $match[1];

            return 'data:image/' . array_key_last($this->images);
        }, $source) ?? $source;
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

    private function parse(string $html): \DOMElement
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        // The parser guesses the encoding, so give it nothing to guess.
        $loaded   = $document->loadHTML(
            '<html><body>' . mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8') . '</body></html>',
            LIBXML_NONET | LIBXML_COMPACT
        );
        $fatal    = array_filter(libxml_get_errors(), static fn ($error) => $error->level === LIBXML_ERR_FATAL);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$loaded || $fatal || !$document->documentElement) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_DAMAGED');
        }

        return $document->documentElement;
    }

    private function blocks(\DOMElement $parent, bool $quote = false): void
    {
        $html = '';

        foreach ($parent->childNodes as $node) {
            if (!$node instanceof \DOMElement || !\in_array($node->localName, self::BLOCKS, true)) {
                $this->inline($node, $html, []);
                continue;
            }

            $this->result->paragraph($html, '', $quote);
            $html = '';
            $this->block($node, $quote);
        }

        $this->result->paragraph($html, '', $quote);
    }

    private function block(\DOMElement $node, bool $quote): void
    {
        switch ($node->localName) {
            case 'h1':
            case 'h2':
            case 'h3':
            case 'h4':
            case 'h5':
            case 'h6':
                $this->result->heading((int) $node->localName[1], $this->content($node, []));
                break;

            case 'ul':
            case 'ol':
            case 'menu':
            case 'dir':
                $this->list($node, 0, 'list' . ++$this->listCount);
                break;

            case 'table':
                $this->table($node);
                break;

            case 'pre':
                $this->result->code($node->textContent);
                break;

            case 'hr':
                $this->result->rule();
                break;

            default:
                $this->blocks($node, $quote || $node->localName === 'blockquote');
        }
    }

    private function list(\DOMElement $list, int $level, string $name): void
    {
        $ordered = $list->localName === 'ol';
        $start   = $list->hasAttribute('start') ? max(0, (int) $list->getAttribute('start')) : 1;

        foreach ($list->childNodes as $item) {
            if (!$item instanceof \DOMElement) {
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

            foreach ($item->localName === 'li' ? $item->childNodes : [$item] as $node) {
                if (!$node instanceof \DOMElement || !\in_array($node->localName, self::BLOCKS, true)) {
                    $this->inline($node, $html, []);
                    continue;
                }

                $flush();

                if (\in_array($node->localName, ['ul', 'ol'], true)) {
                    $this->list($node, $level + 1, $name);
                } elseif ($node->localName === 'p') {
                    $html = $this->content($node, []);
                    $flush();
                } else {
                    $this->block($node, false);
                }
            }

            $flush();
        }
    }

    private function table(\DOMElement $table): void
    {
        $rows = [];

        foreach ($table->getElementsByTagName('tr') as $row) {
            $cells = [];

            foreach ($row->childNodes as $cell) {
                if ($cell instanceof \DOMElement && \in_array($cell->localName, ['td', 'th'], true)) {
                    $cells[] = [
                        'html'    => $this->result->cell(fn () => $this->blocks($cell)),
                        'header'  => $cell->localName === 'th',
                        'colspan' => max(1, min(1000, (int) $cell->getAttribute('colspan'))),
                        'rowspan' => max(1, min(1000, (int) $cell->getAttribute('rowspan'))),
                    ];
                }
            }

            $rows[] = $cells;
        }

        $this->result->table($rows);
    }

    /** @param array<string, bool> $format */
    private function content(\DOMElement $parent, array $format): string
    {
        $html = '';

        foreach ($parent->childNodes as $node) {
            $this->inline($node, $html, $format);
        }

        return $html;
    }

    /** @param array<string, bool> $format */
    private function inline(\DOMNode $node, string &$html, array $format): void
    {
        if ($node instanceof \DOMText) {
            $html .= $this->text($node->data, $format);

            return;
        }

        if (!$node instanceof \DOMElement || \in_array($node->localName, self::DROPPED, true)) {
            return;
        }

        $name = $node->localName;

        if (isset(self::FORMATS[$name])) {
            $html .= $this->content($node, [self::FORMATS[$name] => true] + $format);
        } elseif ($name === 'a') {
            $html .= Result::link($node->getAttribute('href'), $this->content($node, $format));
        } elseif (\in_array($name, ['code', 'kbd', 'samp', 'tt'], true)) {
            $html .= Result::format('<code>' . Result::text($node->textContent) . '</code>', $format);
        } elseif ($name === 'br') {
            $html .= '<br>';
        } elseif ($name === 'img') {
            $html .= $this->image($node);
        } elseif ($name === 'input') {
            $html .= $node->getAttribute('type') === 'checkbox' ? ($node->hasAttribute('checked') ? '☑ ' : '☐ ') : '';
        } else {
            // Something like <your name> looks like HTML, but is text.
            if (!\in_array($name, self::BLOCKS, true) && !\in_array($name, self::INLINE, true)) {
                $html .= Result::format(Result::text('<' . $name . '>'), $format);
            }

            $html .= $this->content($node, $format);
        }
    }

    /** @param array<string, bool> $format */
    private function text(string $text, array $format): string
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
                $html .= $this->result->note($this->content($this->parse($this->parser->line($note)), []));
            } else {
                $html .= Result::text('[^' . $part . ']');
            }
        }

        return $html;
    }

    private function image(\DOMElement $image): string
    {
        $address = trim($image->getAttribute('src'));
        $alt     = $image->getAttribute('alt');

        if (preg_match('#^data:image/(\d+)$#', $address, $match) && isset($this->images[(int) $match[1]])) {
            return $this->result->image(base64_decode($this->images[(int) $match[1]], true) ?: null, $alt);
        }

        if (str_starts_with($address, '//')) {
            $address = 'https:' . $address;
        }

        if (preg_match('#^https?://[^/]#i', $address)) {
            return $this->result->remoteImage($address, $alt);
        }

        $path = rawurldecode((string) (parse_url($address, PHP_URL_PATH) ?: $address));
        $path = mb_check_encoding($path, 'UTF-8') ? str_replace('\\', '/', $path) : '';

        return $this->result->missingImage(basename($path), $alt);
    }
}
