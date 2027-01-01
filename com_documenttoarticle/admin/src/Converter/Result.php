<?php

/**
 * @package    DocumentToArticle
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Converter;

\defined('_JEXEC') or die;

/**
 * Collects the content of a document and turns it into HTML.
 *
 * Images appear in the HTML as [[document-image-N]] until somebody stores them.
 */
final class Result
{
    private const IMAGE_TYPES = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG  => 'png',
        IMAGETYPE_GIF  => 'gif',
        IMAGETYPE_WEBP => 'webp',
    ];

    /** Small documents can hold tables that grow enormously. No article comes near this. */
    private const MAX_HTML = 5 * 1024 * 1024;

    private const MAX_BLOCKS = 50000;

    public string $title = '';

    public bool $hasMacros = false;

    /** Whether the first heading can be the title of the whole document. */
    public bool $hasTitle = true;

    /** Whether a spreadsheet has charts or pictures, which do not come along. */
    public bool $skippedCharts = false;

    /** @var int[] Pages of a PDF that are only a picture. */
    public array $scannedPages = [];

    /** The type of the document, such as docx. */
    public string $type = '';

    /** @var int[] Pages of a PDF of which the text was recognised in a picture. */
    public array $recognisedPages = [];

    /** @var int[] Pages of a PDF that could not be read. */
    public array $brokenPages = [];

    /** @var string[] Names of images that are not in the article. */
    public array $missingImages = [];

    /** @var string[] The other websites that images come from. */
    public array $imageHosts = [];

    /** @var array<int, array{data: string, extension: string}> */
    public array $images = [];

    /** @var array<int, array<string, mixed>> */
    private array $blocks = [];

    /** @var string[] */
    private array $notes = [];

    /** @var array<string, int> */
    private array $known = [];

    /** @var array<string, array<int, int>> The last number per list and level. */
    private array $numbers = [];

    public static function escape(string $text): string
    {
        // Control characters are not allowed in HTML.
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]|\xEF\xBF[\xBE\xBF]/', '', $text) ?? '';

        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Text between tags needs no escaped quotes, which keeps the source of the article readable. */
    public static function text(string $text): string
    {
        return str_replace(['&quot;', '&#039;'], ['"', "'"], self::escape($text));
    }

    public static function link(string $url, string $html): string
    {
        $url = trim($url);

        if ($html === '' || !preg_match('#^(https?://|mailto:|tel:)#i', $url)) {
            return $html;
        }

        return '<a href="' . self::escape($url) . '">' . $html . '</a>';
    }

    /** @param array<string, bool> $format */
    public static function format(string $html, array $format): string
    {
        if ($html === '') {
            return '';
        }

        foreach (['sub' => 'sub', 'sup' => 'sup', 'strike' => 's', 'underline' => 'u', 'italic' => 'em', 'bold' => 'strong'] as $key => $tag) {
            if (!empty($format[$key])) {
                $html = "<$tag>$html</$tag>";
            }
        }

        return $html;
    }

    public function heading(int $level, string $html): void
    {
        $this->add(['type' => 'heading', 'level' => max(0, $level), 'html' => $html]);
    }

    /** @param int $size How large the letters are, for guessHeadings. Of letters with different sizes the smallest counts. */
    public function paragraph(string $html, string $align = '', bool $quote = false, int $size = 0): void
    {
        $this->add(['type' => $quote ? 'quote' : 'paragraph', 'align' => $align, 'html' => $html, 'size' => $size]);
    }

    /** Text in which every space and line end counts. */
    public function code(string $text): void
    {
        $this->add(['type' => 'code', 'html' => '<pre><code>' . self::text(rtrim($text)) . '</code></pre>']);
    }

    public function rule(): void
    {
        $this->add(['type' => 'rule', 'html' => '<hr>']);
    }

    /** Items with the same list name are numbered on, also when there is other text in between. */
    public function listItem(int $level, bool $ordered, string $html, string $list, int $start = 1, bool $continues = false): void
    {
        $level = max(0, min(8, $level));
        $last = array_key_last($this->blocks);

        if ($continues && $last !== null && $this->blocks[$last]['type'] === 'item') {
            $this->blocks[$last]['html'] .= '<br>' . self::tidy($html);

            return;
        }

        if (!self::hasContent($html)) {
            return;
        }

        $number = ($this->numbers[$list][$level] ?? $start - 1) + 1;
        $this->restartList($list, $level);
        $this->numbers[$list][$level] = $number;

        $this->add(['type' => 'item', 'level' => $level, 'ordered' => $ordered, 'number' => $number, 'html' => $html]);
    }

    /** The next item on this level gets the first number again. */
    public function restartList(string $list, int $level): void
    {
        $this->numbers[$list] = array_filter($this->numbers[$list] ?? [], static fn ($deep) => $deep < $level, ARRAY_FILTER_USE_KEY);
    }

    /** @param array<int, array<int, array{html: string, header: bool, colspan: int, rowspan: int}>> $rows */
    public function table(array $rows): void
    {
        $html = '';

        foreach ($rows as $row) {
            $html .= '<tr>';

            foreach ($row as $cell) {
                $tag   = $cell['header'] ? 'th' : 'td';
                $html .= '<' . $tag
                    . ($cell['header'] ? ' scope="col"' : '')
                    . ($cell['colspan'] > 1 ? ' colspan="' . $cell['colspan'] . '"' : '')
                    . ($cell['rowspan'] > 1 ? ' rowspan="' . $cell['rowspan'] . '"' : '')
                    . '>' . $cell['html'] . "</$tag>";
                self::checkSize($html);
            }

            $html .= "</tr>\n";
        }

        if ($html !== '') {
            $this->add(['type' => 'table', 'html' => "<table class=\"table\">\n<tbody>\n$html</tbody>\n</table>"]);
        }
    }

    public function note(string $html): string
    {
        $this->notes[] = self::tidy($html);

        return '<sup>' . \count($this->notes) . '</sup>';
    }

    /** The extension of an image that browsers can show, or null when it is something else. */
    public static function imageType(string $data): ?string
    {
        $size = $data === '' ? false : @getimagesizefromstring($data);

        return $size && $size[0] > 0 && $size[1] > 0 ? self::IMAGE_TYPES[$size[2]] ?? null : null;
    }

    /**
     * @param ?array{inches: bool, left: float, top: float, right: float, bottom: float} $crop What the document hides.
     *
     * @return ?string Null when browsers cannot show the image, or when it is not there.
     */
    public function image(?string $data, string $alt, int $width = 0, int $height = 0, ?array $crop = null): ?string
    {
        $extension = self::imageType((string) $data);

        if ($extension === null) {
            return null;
        }

        $hash = hash('sha256', $data . json_encode($crop));

        if (!isset($this->known[$hash])) {
            $this->images[]     = ['data' => $data, 'extension' => $extension, 'crop' => $crop];
            $this->known[$hash] = array_key_last($this->images);
        }

        if ($width < 1 || $height < 1) {
            [$width, $height] = getimagesizefromstring($data);
        }

        return '<img src="[[document-image-' . $this->known[$hash] . ']]" alt="' . self::escape(trim($alt)) . '"'
            . ' width="' . $width . '" height="' . $height . '" loading="lazy">';
    }

    /** An image that the document only refers to. */
    public function linkedImage(string $address, string $alt): string
    {
        if (str_starts_with($address, '//')) {
            $address = 'https:' . $address;
        }

        if (preg_match('#^https?://[^/]#i', $address)) {
            return $this->remoteImage($address, $alt);
        }

        $path = rawurldecode((string) (parse_url($address, PHP_URL_PATH) ?: $address));
        $path = mb_check_encoding($path, 'UTF-8') ? str_replace('\\', '/', $path) : '';

        // The folders on somebody's computer are nobody's business, but those next to the document tell images apart.
        return $this->missingImage(preg_match('#^(/|[a-z]:)#i', $path) || str_contains($address, ':') ? basename($path) : $path, $alt);
    }

    /** An image on another website stays there. The server does not fetch it, because the address can be anything. */
    private function remoteImage(string $address, string $alt): string
    {
        $this->imageHosts[] = (string) parse_url($address, PHP_URL_HOST) ?: $address;

        return '<img src="' . self::escape($address) . '" alt="' . self::escape(trim($alt)) . '" loading="lazy">';
    }

    /** Marks the place of an image that is not in the document or that a website cannot show, so that somebody can put it there. */
    public function missingImage(string $name, string $alt): string
    {
        $name                  = mb_substr($name, -100) ?: '?';
        $this->missingImages[] = $name;

        return '<span data-document-image="' . self::escape($name) . '">[' . self::text(trim($alt . ' (' . basename($name) . ')')) . ']</span>';
    }

    /** Takes the blocks of another result as the content of a table cell. */
    public function cell(callable $fill): string
    {
        $outer        = $this->blocks;
        $this->blocks = [];
        $fill();
        $inner        = $this->blocks;
        $this->blocks = $outer;

        if (\count($inner) === 1 && $inner[0]['type'] === 'paragraph') {
            return self::tidy($inner[0]['html']);
        }

        return trim($this->render($inner));
    }

    /**
     * Many people make a title and headings only by choosing larger letters. This finds the ones that are plain enough.
     *
     * @param array<int, int> $sizes How much text there is of each size.
     */
    public function guessHeadings(array $sizes): void
    {
        if (!$sizes) {
            return;
        }

        $body     = array_search(max($sizes), $sizes, true);
        $filled   = array_keys(array_filter($this->blocks, static fn ($block) => $block['type'] === 'rule' || self::hasContent($block['html'])));
        $levels   = array_column(array_filter($this->blocks, static fn ($block) => $block['type'] === 'heading'), 'level');
        $texts    = array_values(array_filter($filled, fn ($index) => !self::isPicture($this->blocks[$index])));
        $first    = $texts[0] ?? null;
        $isBold   = fn (?int $index): bool => preg_match('#^\s*<strong>(?:(?!</?strong>).)*</strong>\s*$#s', self::tidy($this->blocks[$index]['html'] ?? '')) === 1;
        // One bold line above other text is a title, too.
        $isTitle  = $isBold($first) && isset($texts[1]) && !$isBold($texts[1]);
        $isLarger = function (?int $index, float $factor) use ($body): bool {
            $block = $this->blocks[$index] ?? null;

            return $block && $block['type'] === 'paragraph' && $block['size'] >= $body * $factor && self::looksLikeHeading($block['html']);
        };

        if (!\in_array(0, $levels, true) && $isLarger($first, $isTitle ? 1 : (($this->blocks[$first]['align'] ?? '') === 'center' ? 1.15 : 1.25))) {
            $this->makeHeading($first, 0);
        }

        // Somebody who uses real headings means something else with larger letters.
        if ($levels) {
            return;
        }

        $found = [];
        $row   = [];

        foreach ([...$filled, null] as $index) {
            if ($index !== null && $isLarger($index, 1.15)) {
                $row[] = $index;
                continue;
            }

            // Many of them below each other are a front page or a poster.
            array_push($found, ...(\count($row) <= 2 ? $row : []));
            $row = [];
        }

        $ranks = array_unique(array_map(fn ($index) => $this->blocks[$index]['size'], $found));
        rsort($ranks);

        foreach ($found as $index) {
            $this->makeHeading($index, min(3, array_search($this->blocks[$index]['size'], $ranks, true) + 1));
        }
    }

    private function makeHeading(int $index, int $level): void
    {
        // The template of the site decides what a heading looks like.
        $html                 = preg_replace('#</?(?:em|u)>#', '', $this->blocks[$index]['html']) ?? '';
        $this->blocks[$index] = ['type' => 'heading', 'level' => $level, 'html' => $html] + $this->blocks[$index];
    }

    /** @param array<string, mixed> $block */
    private static function isPicture(array $block): bool
    {
        return $block['type'] === 'paragraph' && str_contains($block['html'], '<img') && trim(strip_tags($block['html']), " \n\u{A0}") === '';
    }

    private static function looksLikeHeading(string $html): bool
    {
        $text = trim(html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8'));

        return mb_strlen($text) <= 100 && preg_match('/\p{L}/u', $text) && !preg_match('/[.,;]$/', $text) && !preg_match('/<(img|span)/', $html);
    }

    /** Moves the title of the document out of the text, because Joomla shows the title of the article itself. */
    public function takeTitle(): void
    {
        if (!$this->hasTitle) {
            return;
        }

        foreach ($this->blocks as $index => $block) {
            // The title can also be below a logo.
            if (!self::hasContent($block['html']) || self::isPicture($block)) {
                continue;
            }

            if ($block['type'] === 'heading' && $block['level'] <= 1 && !str_contains($block['html'], '<img')) {
                $this->title = trim(html_entity_decode(strip_tags(str_replace('<br>', ' ', $block['html'])), ENT_QUOTES, 'UTF-8'));
                unset($this->blocks[$index]);
                $this->blocks = array_values($this->blocks);

                // Without other headings of the first level, the second level becomes the first.
                $levels = array_column(array_filter($this->blocks, static fn ($other) => $other['type'] === 'heading'), 'level');

                if ($block['level'] === 1 && $levels && min($levels) > 1) {
                    foreach ($this->blocks as &$other) {
                        if ($other['type'] === 'heading') {
                            $other['level']--;
                        }
                    }

                    unset($other);
                }
            }

            return;
        }
    }

    /** @param int $readMore After how many paragraphs the "Read more" of Joomla comes, or 0 for nowhere. */
    public function html(int $readMore = 0): string
    {
        $split = $readMore > 0 ? $this->endOfIntro($readMore) : null;
        $html  = $split === null
            ? $this->render($this->blocks)
            : $this->render(\array_slice($this->blocks, 0, $split)) . "<hr id=\"system-readmore\">\n" . $this->render(\array_slice($this->blocks, $split));
        self::checkSize($html);

        if ($this->notes) {
            $html .= "<hr>\n<ol>\n<li>" . implode("</li>\n<li>", $this->notes) . "</li>\n</ol>\n";
        }

        return trim($html);
    }

    /** The number of blocks up to and with this paragraph, or null when nothing comes after it. */
    private function endOfIntro(int $paragraphs): ?int
    {
        foreach ($this->blocks as $index => $block) {
            $counts = !\in_array($block['type'], ['heading', 'quote', 'table', 'code', 'rule', 'item'], true) && trim(strip_tags($block['html'])) !== '';

            if ($counts && --$paragraphs === 0) {
                $rest = array_filter(\array_slice($this->blocks, $index + 1), static fn (array $next): bool => $next['type'] !== 'rule' && self::hasContent($next['html']));

                return $rest ? $index + 1 : null;
            }
        }

        return null;
    }

    /** @param array<int, array<string, mixed>> $blocks */
    private function render(array $blocks): string
    {
        $html  = '';
        $items = [];

        foreach ($blocks as $block) {
            if ($block['type'] !== 'rule' && !self::hasContent($block['html'])) {
                continue;
            }

            if ($block['type'] === 'item') {
                $items[] = $block;
                continue;
            }

            $html  .= self::renderList($items);
            $items  = [];
            $text   = self::tidy($block['html']);

            switch ($block['type']) {
                case 'heading':
                    // Headings are bold already, and the title of the article is the first level.
                    $tag   = 'h' . min(6, max(1, $block['level']) + 1);
                    $html .= "<$tag>" . preg_replace('#</?strong>#', '', $text) . "</$tag>\n";
                    break;

                case 'quote':
                    // Paragraphs that follow each other are one quote.
                    if (str_ends_with($html, "</blockquote>\n")) {
                        $html = substr($html, 0, -\strlen("</blockquote>\n")) . "\n<p>$text</p></blockquote>\n";
                    } else {
                        $html .= "<blockquote><p>$text</p></blockquote>\n";
                    }
                    break;

                case 'table':
                case 'code':
                case 'rule':
                    $html .= $block['html'] . "\n";
                    break;

                default:
                    $style = \in_array($block['align'], ['center', 'right'], true) ? ' style="text-align: ' . $block['align'] . ';"' : '';
                    $html .= "<p$style>$text</p>\n";
            }
        }

        return $html . self::renderList($items);
    }

    /** @param array<int, array<string, mixed>> $items */
    private static function renderList(array $items): string
    {
        $html = '';
        $open = [];

        foreach ($items as $item) {
            $tag   = $item['ordered'] ? 'ol' : 'ul';
            $start = $item['ordered'] && $item['number'] !== 1 ? "<ol start=\"{$item['number']}\">" : "<$tag>";
            $entry = ['tag' => $tag, 'level' => $item['level'], 'number' => $item['number']];

            while ($open && end($open)['level'] > $item['level']) {
                // An item that sits between two levels belongs to the deeper list.
                if (\count($open) > 1 && $open[\count($open) - 2]['level'] < $item['level']) {
                    break;
                }

                if (\count($open) === 1) {
                    break;
                }

                $html .= '</li></' . array_pop($open)['tag'] . '>';
            }

            $last = end($open);

            if ($last && $last['level'] < $item['level']) {
                $html  .= "\n$start";
                $open[] = $entry;
            } elseif ($last && ($last['tag'] !== $tag || ($item['ordered'] && $item['number'] !== $last['number'] + 1))) {
                $html .= '</li></' . $last['tag'] . ">\n$start";
                array_pop($open);
                $open[] = $entry;
            } elseif ($last) {
                $html .= "</li>\n";
                array_pop($open);
                $open[] = $entry;
            } else {
                $html  .= "$start\n";
                $open[] = $entry;
            }

            $html .= '<li>' . self::tidy($item['html']);
        }

        while ($open) {
            $html .= '</li></' . array_pop($open)['tag'] . '>';
        }

        return $html === '' ? '' : $html . "\n";
    }

    /** @param array<string, mixed> $block */
    private function add(array $block): void
    {
        if (\count($this->blocks) >= self::MAX_BLOCKS) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_TOO_LONG');
        }

        $this->blocks[] = $block;
    }

    private static function checkSize(string $html): void
    {
        if (\strlen($html) > self::MAX_HTML) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_TOO_LONG');
        }
    }

    private static function hasContent(string $html): bool
    {
        return str_contains($html, '<img') || preg_match('/[^\s\x{00A0}]/u', strip_tags($html)) === 1;
    }

    private static function tidy(string $html): string
    {
        // Word cuts sentences into many pieces with the same formatting.
        do {
            $html = preg_replace('#</(strong|em|u|s|sub|sup)>(\s*)<\1>#', '$2', $html, -1, $count) ?? $html;
        } while ($count);

        // Not with one expression, because that takes very long on text with many line ends.
        $html = preg_replace('#^(?:\s|<br>)++#', '', $html) ?? $html;
        $end  = \strlen($html);

        while ($end > 0) {
            if (ctype_space($html[$end - 1])) {
                $end--;
            } elseif ($end >= 4 && substr_compare($html, '<br>', $end - 4, 4) === 0) {
                $end -= 4;
            } else {
                break;
            }
        }

        return substr($html, 0, $end);
    }
}
