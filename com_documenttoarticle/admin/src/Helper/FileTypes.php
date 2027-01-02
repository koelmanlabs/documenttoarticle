<?php

/**
 * @package    DocumentToArticle
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\Text;

/** The file types that can be converted, and which of them the administrator of the site allows. */
final class FileTypes
{
    /** Every type, with the extensions of its files. */
    private const EXTENSIONS = [
        'docx' => ['docx', 'docm'],
        'odt'  => ['odt'],
        'pdf'  => ['pdf'],
        'xlsx' => ['xlsx', 'xlsm'],
        'ods'  => ['ods'],
        'csv'  => ['csv'],
        'txt'  => ['txt'],
        'md'   => ['md', 'markdown'],
        'html' => ['html', 'htm', 'xhtml'],
    ];

    /** @return string[] */
    public static function allowed(): array
    {
        $params = ComponentHelper::getParams('com_documenttoarticle');

        // Web pages need the most care, so they are off until somebody turns them on.
        return array_values(array_filter(
            array_keys(self::EXTENSIONS),
            static fn (string $type): bool => (bool) $params->get('allow_' . $type, $type === 'html' ? 0 : 1)
        ));
    }

    /** What a file field accepts. */
    public static function accept(): string
    {
        return implode(',', array_map(static fn (string $type): string => '.' . implode(',.', self::EXTENSIONS[$type]), self::allowed()));
    }

    /** @return string[] The allowed types, each in words. */
    public static function names(): array
    {
        return array_map(self::name(...), self::allowed());
    }

    /** The allowed types in words. */
    public static function describe(): string
    {
        return implode(', ', self::names()) ?: Text::_('COM_DOCUMENTTOARTICLE_TYPES_NONE');
    }

    public static function name(string $type): string
    {
        return isset(self::EXTENSIONS[$type]) ? Text::_('COM_DOCUMENTTOARTICLE_TYPE_' . strtoupper($type)) : '';
    }
}
