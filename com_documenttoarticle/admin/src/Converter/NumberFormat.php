<?php

/**
 * @package    Document To Article
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Converter;

\defined('_JEXEC') or die;

/** Shows a number the way Excel does: a cell only holds the number and a pattern, such as 0.00% or dd-mm-yyyy. */
final class NumberFormat
{
    /** The patterns that Excel does not write in the file. */
    private const BUILT_IN = [
        1 => '0', 2 => '0.00', 3 => '#,##0', 4 => '#,##0.00', 5 => '#,##0', 6 => '#,##0', 7 => '#,##0.00', 8 => '#,##0.00', 9 => '0%', 10 => '0.00%', 11 => '0.00E+00',
        14 => 'date', 15 => 'd-mmm-yy', 16 => 'd-mmm', 17 => 'mmm-yy', 18 => 'h:mm AM/PM', 19 => 'h:mm:ss AM/PM', 20 => 'h:mm', 21 => 'h:mm:ss', 22 => 'date h:mm',
        37 => '#,##0', 38 => '#,##0', 39 => '#,##0.00', 40 => '#,##0.00', 41 => '#,##0', 42 => '#,##0', 43 => '#,##0.00', 44 => '#,##0.00', 45 => 'mm:ss', 46 => '[h]:mm:ss', 47 => 'mm:ss', 49 => '@',
    ];

    /**
     * @param string   $decimal  The sign before the decimals, in the language of the user.
     * @param string   $thousand The sign between the thousands.
     * @param string   $date     A date, as for the date function of PHP.
     * @param string[] $months   The names of the twelve months.
     * @param string[] $short    The short names of the months.
     * @param string[] $days     The names of the seven days, from Sunday.
     * @param string[] $dayShort The short names of the days.
     */
    public function __construct(
        private readonly string $decimal = ',',
        private readonly string $thousand = '.',
        private readonly string $date = 'd-m-Y',
        private readonly array $months = ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'],
        private readonly array $short = ['jan', 'feb', 'mrt', 'apr', 'mei', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec'],
        private readonly array $days = ['zondag', 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag'],
        private readonly array $dayShort = ['zo', 'ma', 'di', 'wo', 'do', 'vr', 'za'],
        private readonly bool $since1904 = false
    ) {
    }

    public function with1904(bool $since1904): self
    {
        return new self($this->decimal, $this->thousand, $this->date, $this->months, $this->short, $this->days, $this->dayShort, $since1904);
    }

    public function show(string $value, int $id, ?string $pattern): string
    {
        if (!is_numeric($value)) {
            return $value;
        }

        $number  = (float) $value;
        $pattern = $pattern ?? self::BUILT_IN[$id] ?? 'General';

        // Patterns can have parts for positive numbers, negative numbers and zero.
        $parts = preg_split('/;(?=(?:[^"]*"[^"]*")*[^"]*$)/', $pattern) ?: [$pattern];
        $part  = $number < 0 && isset($parts[1]) ? $parts[1] : ($number == 0.0 && isset($parts[2]) ? $parts[2] : $parts[0]);

        // Or parts with their own condition, such as [<100].
        foreach ($parts as $index => $choice) {
            if (!preg_match('/\[(<=|>=|<>|<|>|=)(-?[\d.]+)\]/', $choice, $match)) {
                if ($index > 0 && isset($conditions)) {
                    $part = $choice;
                    break;
                }

                continue;
            }

            $conditions = true;
            $limit      = (float) $match[2];

            if (['<' => $number < $limit, '>' => $number > $limit, '=' => $number === $limit, '<=' => $number <= $limit, '>=' => $number >= $limit, '<>' => $number !== $limit][$match[1]]) {
                $part = $choice;
                break;
            }
        }

        // An empty part hides the number, which is often done with zeros.
        if (\count($parts) > 1 && trim($part) === '') {
            return '';
        }

        $own   = $number < 0 && isset($parts[1]) && trim($parts[1]) !== '';

        // Text between quotes, escaped signs, and [Red] or [$€-413].
        $bare = preg_replace(['/"[^"]*"/', '/\\\\./', '/\[(?!h+\]|m+\]|s+\])[^\]]*\]/i', '/[_*]./'], '', $part) ?? '';

        if ($number >= 0 && $number < 2958466 && preg_match('/[ymdhs]/i', str_ireplace('General', '', $bare))) {
            return $this->date($number, $part);
        }

        // A part with only text, such as a dash for zero.
        if (\count($parts) > 1 && !preg_match('/[0#?@]|General/i', $bare)) {
            return trim(self::clean(self::signs($part)));
        }

        if ($bare === '@' || stripos($part, 'General') !== false || trim($bare) === '' || !preg_match('/[0#?]/', $bare)) {
            return $this->general($number);
        }

        return $this->number($own ? abs($number) : $number, $part);
    }

    /** Shows a date that is written as 2026-12-31T10:00:00. */
    public function iso(string $value, int $id, ?string $pattern): string
    {
        if (!preg_match('/^\d{4}-\d\d-\d\d(T\d\d:\d\d(:\d\d)?)?/', $value, $match)) {
            return $value;
        }

        try {
            $zone  = new \DateTimeZone('UTC');
            $start = new \DateTimeImmutable($this->since1904 ? '1904-01-01' : '1899-12-30', $zone);
            $days  = ((new \DateTimeImmutable($match[0], $zone))->getTimestamp() - $start->getTimestamp()) / 86400;
        } catch (\Exception) {
            return $value;
        }

        return $this->show((string) $days, $id ?: 14, $pattern);
    }

    private function general(float $number): string
    {
        // Excel shows eleven digits, which also hides rounding errors like 0.30000000000000004.
        $text = \sprintf('%.10G', $number);

        if (str_contains($text, 'E') && abs($number) < 1e15 && abs($number) >= 1) {
            $text = rtrim(rtrim(number_format($number, 10, '.', ''), '0'), '.');
        }

        return str_replace('.', $this->decimal, $text);
    }

    private function number(float $number, string $pattern): string
    {
        $pattern = self::signs($pattern);

        if (!preg_match('/^((?:"[^"]*"|\\\\.|[^0#?"\\\\])*)([0#?][0#?,.\/ ]*(?:E[+-]0+)?)(.*)$/su', $pattern, $match)) {
            return $this->general($number);
        }

        [, $before, $digits, $after] = $match;
        $number = $number * 100 ** substr_count(preg_replace('/"[^"]*"/', '', $before . $after) ?? '', '%');

        if (str_contains($digits, 'E')) {
            $decimals = min(10, preg_match_all('/[0#?]/', explode('E', explode('.', $digits, 2)[1] ?? '')[0]));
            $text     = preg_replace('/([+-])(\d)$/', '${1}0$2', \sprintf('%.' . $decimals . 'E', $number)) ?? '';

            return self::clean($before) . str_replace('.', $this->decimal, $text) . self::clean($after);
        }

        // Fractions, such as # ?/?.
        if (str_contains($digits, '/')) {
            return $this->general($number);
        }

        $room  = str_ends_with($digits, ' ') ? ' ' : '';
        $parts = explode('.', rtrim($digits), 2);
        // A comma at the end divides by a thousand.
        $number  /= 1000 ** (\strlen($parts[0]) - \strlen(rtrim($parts[0], ',')));
        $decimals = min(15, preg_match_all('/[0#?]/', $parts[1] ?? ''));
        $needed   = min(15, substr_count($parts[1] ?? '', '0'));
        $whole    = rtrim($parts[0], ',');
        $text     = number_format(abs($number), $decimals, '.', '');
        [$left, $right] = explode('.', $text . '.');

        while (\strlen($right) > $needed && str_ends_with($right, '0')) {
            $right = substr($right, 0, -1);
        }

        // A pattern like # or ?? shows nothing for zero.
        $left = $left === '0' ? '' : $left;
        $left = str_pad($left, substr_count($whole, '0'), '0', STR_PAD_LEFT);

        if (str_contains($whole, ',')) {
            $left = preg_replace('/\B(?=(\d{3})+(?!\d))/', $this->thousand, $left) ?? $left;
        }

        $minus = $number < 0 && (float) $text != 0.0 ? '-' : '';

        return trim($minus . self::clean($before) . $left . ($right === '' ? '' : $this->decimal . $right) . $room . self::clean($after));
    }

    /** Leaves out colours, conditions and spacing, but keeps the sign of the currency. */
    private static function signs(string $pattern): string
    {
        return preg_replace(['/\[\$([^\]-]*)(-[^\]]*)?\]/', '/\[[^\]]*\]/', '/_./u', '/\*./u'], ['"$1"', '', '', ''], $pattern) ?? $pattern;
    }

    private static function clean(string $text): string
    {
        return preg_replace(['/"([^"]*)"/', '/\\\\(.)/su'], '$1', $text) ?? '';
    }

    private function date(float $number, string $pattern): string
    {
        $days    = (int) floor($number);
        $seconds = (int) round(($number - $days) * 86400);

        if ($seconds === 86400) {
            $days++;
            $seconds = 0;
        }

        // Excel thinks that 1900 was a leap year.
        $start = $this->since1904 ? '1904-01-01' : ($days < 60 ? '1899-12-31' : '1899-12-30');
        $date  = (new \DateTimeImmutable($start, new \DateTimeZone('UTC')))->modify("+$days days")->modify("+$seconds seconds");
        $half  = preg_match('#AM/PM|A/P#i', $pattern) === 1;
        $text  = '';
        $hours = false;

        preg_match_all('#"[^"]*"|\\\\.|\[h+\]|\[[^\]]*\]|AM/PM|A/P|date|y+|m+|d+|h+|s+(?:\.0+)?|_.|\*.|.#isu', $pattern, $tokens);

        foreach ($tokens[0] as $index => $token) {
            $low    = strtolower($token);
            $length = \strlen($low);
            $rest   = strtolower(implode('', \array_slice($tokens[0], $index + 1)));

            switch (true) {
                case $token[0] === '"':
                    $text .= substr($token, 1, -1);
                    break;
                case $token[0] === '\\':
                    $text .= substr($token, 1);
                    break;
                case $low === 'date':
                    $text .= $date->format($this->date);
                    break;
                case preg_match('/^\[h+\]$/', $low) === 1:
                    $text .= $days * 24 + intdiv($seconds, 3600);
                    $hours = true;
                    break;
                case $token[0] === '[' || $token[0] === '_' || $token[0] === '*':
                    break;
                case $low === 'am/pm' || $low === 'a/p':
                    $text .= $date->format('A');
                    break;
                case $low[0] === 'y':
                    $text .= $date->format($length > 2 ? 'Y' : 'y');
                    break;
                case $low[0] === 'd':
                    $text .= match (true) {
                        $length > 3   => $this->days[(int) $date->format('w')],
                        $length === 3 => $this->dayShort[(int) $date->format('w')],
                        default       => $date->format($length === 2 ? 'd' : 'j'),
                    };
                    break;
                case $low[0] === 'h':
                    $text .= $date->format($half ? ($length > 1 ? 'h' : 'g') : ($length > 1 ? 'H' : 'G'));
                    $hours = true;
                    break;
                case $low[0] === 's':
                    $text .= $date->format('s');
                    break;
                case $low[0] === 'm':
                    // An m means minutes behind hours or before seconds, and months elsewhere.
                    if ($length < 3 && ($hours || preg_match('/^[^a-z]*s/', $rest))) {
                        $text .= $length > 1 ? $date->format('i') : (string) (int) $date->format('i');
                    } else {
                        $month = (int) $date->format('n') - 1;
                        $text .= match (true) {
                            // Five times an m is only the first letter.
                            $length === 5 => mb_substr($this->months[$month], 0, 1),
                            $length > 3   => $this->months[$month],
                            $length === 3 => $this->short[$month],
                            default       => $date->format($length > 1 ? 'm' : 'n'),
                        };
                    }

                    $hours = false;
                    break;
                default:
                    $text .= $token === '@' || $token === ';' ? '' : $token;
            }
        }

        return trim($text, " ,\u{A0}");
    }
}
