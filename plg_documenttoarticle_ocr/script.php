<?php

/**
 * @package    Document To Article
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScript;
use Joomla\Database\DatabaseInterface;

class PlgDocumenttoarticleOcrInstallerScript extends InstallerScript
{
    protected $minimumPhp = '8.1.0';

    protected $minimumJoomla = '5.0.0';

    public function postflight(string $type, InstallerAdapter $parent): void
    {
        // With an update, the choice of the administrator stays.
        if ($type !== 'install' && $type !== 'discover_install') {
            return;
        }

        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('enabled') . ' = 1')
            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
            ->where($db->quoteName('folder') . ' = ' . $db->quote('documenttoarticle'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('ocr'));
        $db->setQuery($query)->execute();
    }
}
