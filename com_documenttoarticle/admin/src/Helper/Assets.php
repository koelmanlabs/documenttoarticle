<?php

/**
 * @package    DocumentToArticle
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\WebAsset\WebAssetManager;

/** The style and the scripts of the screens. */
final class Assets
{
    public static function style(WebAssetManager $manager): void
    {
        $manager->registerAndUseStyle('com_documenttoarticle.admin', 'com_documenttoarticle/admin.css', ['version' => self::version('css/admin.css')]);
    }

    public static function script(WebAssetManager $manager, string $name): void
    {
        $manager->registerAndUseScript(
            'com_documenttoarticle.' . $name,
            'com_documenttoarticle/' . $name . '.js',
            ['version' => self::version('js/' . $name . '.js')],
            ['type' => 'module'],
            ['core', 'messages']
        );
    }

    /** Changes with every installation, so that browsers do not keep old files. */
    private static function version(string $file): string
    {
        return substr(md5((string) @filemtime(JPATH_ROOT . '/media/com_documenttoarticle/' . $file)), 0, 8);
    }
}
