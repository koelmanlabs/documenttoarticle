<?php

/**
 * @package    Document To Article
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Converter;

\defined('_JEXEC') or die;

/** Reads a web page that somebody saved, or that Word, LibreOffice or Google Docs made. */
final class HtmlConverter extends HtmlReader
{
    /** Without the images that are in it. Beyond these it takes a lot of memory. */
    private const MAX_SIZE = 3 * 1024 * 1024;
    private const MAX_TAGS = 100000;

    /** @var array<string, array<string, string>> What the style sheet in the page says about a class. */
    private array $classes = [];

    public function convert(string $source): Result
    {
        $this->result = new Result();
        $source       = PlainText::decode($source, self::encoding($source));
        $this->readStyles($source);

        foreach (['script', 'style'] as $name) {
            $source = preg_replace('#<' . $name . '\b[^>]*+>.*?</' . $name . '\s*+>#is', '', $source) ?? $source;
        }

        // The parser would believe what "meta" says about the encoding. LibreOffice closes "font" in the wrong places,
        // which would end other formats, and it says nothing that counts here.
        $source = preg_replace(['/<meta\b[^>]*+>/i', '#</?font\b[^>]*+>#i'], '', $source) ?? $source;
        // Mail programs break off the lines of an image, too.
        $source = preg_replace_callback('#(["\'])data:image/[\w+.-]++;base64,[A-Za-z0-9+/=\s]++\1#', static fn ($match) => preg_replace('/\s+/', '', $match[0]), $source) ?? $source;
        $source = $this->takeImages($source);

        if (\strlen($source) > self::MAX_SIZE || substr_count($source, '<') > self::MAX_TAGS) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_TOO_LONG');
        }

        if (trim($source) === '') {
            return $this->result;
        }

        $page = $this->parse($source);
        $this->blocks($this->mainPart($page));

        // A page without text, such as one that a script fills in, is not a document.
        if ($this->result->html() !== '') {
            $title               = $page->getElementsByTagName('title')->item(0);
            $this->result->title = trim(preg_replace('/\s+/u', ' ', $title->textContent ?? '') ?? '');
        }

        return $this->result;
    }

    private static function encoding(string $source): string
    {
        if (preg_match('/<meta\b[^>]*?charset\s*=\s*["\']?\s*([\w-]+)/i', substr($source, 0, 100000), $match)) {
            foreach (mb_list_encodings() as $name) {
                // Browsers read the old Latin 1 as the encoding of Windows, too.
                if (preg_match('/^(windows|iso|euc|sjis|big|gb|cp|koi)/i', $name) && strcasecmp($name, 'ISO-8859-1') !== 0) {
                    if (\in_array(strtolower($match[1]), array_map('strtolower', [$name, ...(mb_encoding_aliases($name) ?: [])]), true)) {
                        return $name;
                    }
                }
            }
        }

        return 'Windows-1252';
    }

    /** The part of a web page with the text itself, when the page tells which part that is. */
    private function mainPart(\DOMElement $page): \DOMElement
    {
        foreach (['main', 'article'] as $name) {
            $parts = $page->getElementsByTagName($name);

            if ($parts->length === 1 && trim($parts->item(0)->textContent) !== '') {
                return $parts->item(0);
            }
        }

        return $page;
    }

    /** Google Docs and LibreOffice write what is bold in classes. Only the simplest rules count. */
    private function readStyles(string $source): void
    {
        preg_match_all('#<style\b[^>]*+>(.*?)</style\s*+>#is', $source, $sheets);
        $rules = preg_replace('#/\*.*?\*/#s', '', implode("\n", $sheets[1])) ?? '';
        preg_match_all('/([^{}]++)\{([^{}]*+)\}/', $rules, $rules, PREG_SET_ORDER);

        foreach ($rules as [, $selectors, $css]) {
            foreach (explode(',', $selectors) as $selector) {
                if (preg_match('/^\s*(?:[a-z]\w*)?\.([\w-]+)\s*$/i', $selector, $match)) {
                    // A rule can be meant for paper or for a phone only, so it cannot hide anything.
                    $this->classes['.' . $match[1]] = array_diff_key(self::css($css), ['display' => '']) + ($this->classes['.' . $match[1]] ?? []);
                }
            }
        }
    }

    /** @return array<string, string> */
    private static function css(string $css): array
    {
        $all = [];

        foreach (explode(';', strtolower($css)) as $rule) {
            [$name, $value]   = explode(':', $rule, 2) + [1 => ''];
            $all[trim($name)] = trim(str_replace('!important', '', $value));
        }

        return $all;
    }

    /** @return array<string, string> */
    private function styleOf(\DOMElement $node): array
    {
        $style = $node->hasAttribute('style') ? self::css($node->getAttribute('style')) : [];

        foreach ($this->classes ? self::classesOf($node) : [] as $class) {
            $style += $this->classes['.' . $class] ?? [];
        }

        return $style;
    }

    /** @return string[] */
    private static function classesOf(\DOMElement $node): array
    {
        return preg_split('/\s+/', $node->getAttribute('class'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    protected function skips(\DOMElement $node): bool
    {
        return parent::skips($node) || $node->localName === 'nav' || $node->hasAttribute('hidden')
            || preg_match('/(^|;)\s*display\s*:\s*none/i', $node->getAttribute('style')) === 1;
    }

    protected function formatOf(\DOMElement $node, array $format): array
    {
        $format = parent::formatOf($node, $format);
        $style  = $this->styleOf($node);
        $weight = $style['font-weight'] ?? '';
        $slope  = $style['font-style'] ?? '';
        $line   = ($style['text-decoration'] ?? '') . ' ' . ($style['text-decoration-line'] ?? '');
        $place  = $style['vertical-align'] ?? '';
        $align  = strtolower($node->getAttribute('align')) ?: ($style['text-align'] ?? ($node->localName === 'center' ? 'center' : ''));

        if ($weight !== '') {
            $format['bold'] = str_starts_with($weight, 'bold') || (int) $weight >= 600;
        }

        if ($slope !== '') {
            $format['italic'] = str_starts_with($slope, 'italic') || str_starts_with($slope, 'oblique');
        }

        if (str_contains($line, 'line-through')) {
            $format['strike'] = true;
        }

        if (str_contains($line, 'underline')) {
            $format['underline'] = true;
        }

        // For a cell or an image these words mean something else.
        if (\in_array($place, ['sub', 'super'], true)) {
            $format[$place === 'sub' ? 'sub' : 'sup'] = true;
        }

        if ($align !== '' && !\in_array($node->localName, ['table', 'img'], true)) {
            $format['align'] = $align;
        }

        // The site decides what a link looks like.
        if ($node->localName === 'a' && $node->hasAttribute('href')) {
            $format['inLink'] = true;
        }

        return empty($format['inLink']) ? $format : ['underline' => false] + $format;
    }

    protected function block(\DOMElement $node, bool $quote, array $format): void
    {
        $classes = $node->localName === 'p' ? self::classesOf($node) : [];

        if (array_intersect($classes, ['MsoTitle', 'title'])) {
            $this->result->heading(0, $this->content($node, $format));
        } elseif (preg_grep('/^(Mso(Intense)?Quote|(block-text|quotations|(intense-)?quote)(-western)?)$/', $classes)) {
            parent::block($node, true, $format);
        } elseif (!preg_grep('/^MsoListParagraph/', $classes) || !$this->wordItem($node, $format)) {
            parent::block($node, $quote, $format);
        }
    }

    /**
     * Word writes a list as paragraphs that start with a dot or number, and white space in a tiny font.
     *
     * @param array<string, mixed> $format
     */
    private function wordItem(\DOMElement $node, array $format): bool
    {
        $space = (new \DOMXPath($node->ownerDocument))->query('.//span[contains(@style, "7.0pt")]', $node)->item(0);
        $mark  = '';
        $marks = [];

        for ($before = $space?->previousSibling; $before; $before = $before->previousSibling) {
            $mark    = $before->textContent . $mark;
            $marks[] = $before;
        }

        $mark = trim($mark);

        if (!$space || $mark === '' || mb_strlen($mark) > 8 || trim($space->textContent, " \n\t\u{A0}") !== '') {
            return false;
        }

        foreach ([...$marks, $space] as $old) {
            $old->parentNode->removeChild($old);
        }

        $style = $this->styleOf($node);
        $units = ['pt' => 36, 'cm' => 1.27, 'in' => 0.5];
        $level = 0;

        if (preg_match('/level(\d)/', $style['mso-list'] ?? '', $match)) {
            $level = $match[1] - 1;
        } elseif (preg_match('/^([\d.]+)(pt|cm|in)$/', $style['margin-left'] ?? '', $match)) {
            $level = (int) round((float) $match[1] / $units[$match[2]]) - 1;
        }

        $ordered = preg_match('/^\(?(\d+|[a-z]+)[.)]$/i', $mark, $match) === 1;
        $number  = $ordered ? (int) $match[1] ?: (\strlen($match[1]) === 1 ? \ord(strtolower($match[1])) - 96 : 1) : 1;
        // Every item says its own number, so none of them needs to be counted.
        $this->result->listItem($level, $ordered, $this->content($node, $format), 'word' . spl_object_id($node) . $node->getLineNo(), $number);

        return true;
    }

    protected function isLayout(\DOMElement $table): bool
    {
        return \in_array($table->getAttribute('role'), ['presentation', 'none'], true)
            || $table->getElementsByTagName('table')->length > 0
            || $table->getElementsByTagName('th')->length === 0
            && max([0, ...array_map(static fn ($row) => \count(self::cells($row)), self::rows($table))]) < 2;
    }

    protected function levelOf(\DOMElement $list): int
    {
        // Google Docs does not put a list inside another one, but says how deep it is.
        return preg_match('/\blst-kix_\w+-(\d)\b/', $list->getAttribute('class'), $match) ? (int) $match[1] : 0;
    }

    protected function image(\DOMElement $image): string
    {
        // Images of one pixel are there to count visitors.
        if (\in_array($image->getAttribute('width'), ['0', '1'], true) && \in_array($image->getAttribute('height'), ['0', '1'], true)) {
            return '';
        }

        $address = trim($image->getAttribute('src'));

        // Pages that load images later have the real address elsewhere.
        foreach ($address === '' || preg_match('#^data:(?!image/\d+$)#', $address) ? ['data-src', 'data-original', 'data-lazy-src'] : [] as $name) {
            $address = trim($image->getAttribute($name)) ?: $address;
        }

        return $address === '' ? '' : $this->picture($address, $image->getAttribute('alt'));
    }
}
