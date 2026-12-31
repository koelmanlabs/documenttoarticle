<?php

/**
 * @package    Document To Article
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Converter;

\defined('_JEXEC') or die;

/**
 * Builds the article from what the browser read in a PDF (see media/js/pdf-reader.js).
 *
 * Anybody can send something else than the browser would, so nothing in it is trusted: only known kinds of content get
 * through, and text never becomes HTML.
 */
final class PdfConverter
{
    public const MIMETYPE = 'application/x-document-to-article';

    private Result $result;

    public function __construct(private readonly Package $package)
    {
    }

    public function convert(): Result
    {
        $this->result = new Result();
        $content      = json_decode((string) $this->package->text('content.json'), true, 24);

        if (!\is_array($content) || !\is_array($content['blocks'] ?? null)) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_DAMAGED');
        }

        foreach (['scanned' => 'scannedPages', 'broken' => 'brokenPages', 'recognised' => 'recognisedPages'] as $name => $property) {
            $this->result->$property = array_values(array_filter(\is_array($content[$name] ?? null) ? $content[$name] : [], 'is_int'));
        }

        $list = 0;
        $last = [];

        foreach ($content['blocks'] as $block) {
            if (!\is_array($block)) {
                continue;
            }

            $level = max(0, min(8, self::number($block, 'level')));

            switch ($block['type'] ?? '') {
                case 'heading':
                    $this->result->heading($level ?: 1, $this->runs($block));
                    $last = [];
                    break;

                case 'item':
                    $number = self::number($block, 'number');

                    // A list that does not go on where the last one stopped is a new one.
                    if (!empty($block['ordered']) && ($last[$level] ?? null) !== $number - 1) {
                        $list++;
                    }

                    $last         = array_filter($last, static fn ($deep) => $deep < $level, ARRAY_FILTER_USE_KEY);
                    $last[$level] = $number;
                    $this->result->listItem($level, !empty($block['ordered']), $this->runs($block), 'pdf-' . (empty($block['ordered']) ? 'plain' : $list . '-' . $level), max(0, min(100000, $number)));
                    break;

                case 'table':
                    $this->table(\is_array($block['rows'] ?? null) ? $block['rows'] : []);
                    break;

                case 'paragraph':
                    $this->result->paragraph($this->runs($block), ($block['align'] ?? '') === 'center' ? 'center' : '');
                    break;
            }
        }

        return $this->result;
    }

    /** @param array<mixed> $rows */
    private function table(array $rows): void
    {
        $table = [];

        foreach (array_values($rows) as $index => $row) {
            $cells = [];

            foreach (\is_array($row) ? $row : [] as $cell) {
                if (!\is_array($cell)) {
                    continue;
                }

                $html    = $this->runs($cell);
                $cells[] = [
                    'html'    => $html,
                    // A first row that is bold all over is a row of headings.
                    'header'  => $index === 0 && ($html === '' || preg_match('#^\s*<strong>(?:(?!</?strong>).)*</strong>\s*$#s', $html) === 1),
                    'colspan' => max(1, min(100, self::number($cell, 'w'))),
                    'rowspan' => max(1, min(1000, self::number($cell, 'h'))),
                ];
            }

            if ($cells) {
                $header = !\in_array(false, array_column($cells, 'header'), true) && implode('', array_column($cells, 'html')) !== '';

                foreach ($cells as &$cell) {
                    $cell['header'] = $header;
                    $cell['html']   = $header ? str_replace(['<strong>', '</strong>'], '', $cell['html']) : $cell['html'];
                }

                unset($cell);
                $table[] = $cells;
            }
        }

        $this->result->table($table);
    }

    /** @param array<mixed> $block */
    private function runs(array $block, bool $notes = true): string
    {
        $html = '';

        foreach (\is_array($block['runs'] ?? null) ? $block['runs'] : [] as $run) {
            if (!\is_array($run)) {
                continue;
            }

            if (\is_string($run[0] ?? null)) {
                $format = \is_string($run[1] ?? null) ? $run[1] : '';
                $text   = Result::format(Result::text($run[0]), [
                    'bold'   => str_contains($format, 'b'),
                    'italic' => str_contains($format, 'i'),
                    'sup'    => str_contains($format, '^'),
                    'sub'    => str_contains($format, '_'),
                ]);
                $html .= Result::link(\is_string($run[2] ?? null) ? $run[2] : '', $text);
            } elseif (!empty($run['br'])) {
                $html .= '<br>';
            } elseif (\is_array($run['note'] ?? null)) {
                $html .= $notes ? $this->result->note($this->runs(['runs' => $run['note']], false)) : '';
            } elseif (\is_string($run['image'] ?? null)) {
                $alt   = \is_string($run['alt'] ?? null) ? $run['alt'] : '';
                $html .= $this->result->image(
                    $this->package->image($run['image']),
                    $alt,
                    max(0, min(5000, self::number($run, 'width'))),
                    max(0, min(5000, self::number($run, 'height')))
                ) ?? $this->result->missingImage(basename($run['image']), $alt);
            }
        }

        return $html;
    }

    /** @param array<mixed> $values */
    private static function number(array $values, string $name): int
    {
        return \is_int($values[$name] ?? null) ? $values[$name] : 0;
    }
}
