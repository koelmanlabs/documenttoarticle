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
use Joomla\Database\DatabaseQuery;

class Pkg_DocumenttoarticleInstallerScript extends InstallerScript
{
    protected $minimumPhp = '8.1.0';

    protected $minimumJoomla = '5.0.0';

    /** Whether the plugin was already there, so that the choice of the administrator stays. */
    private bool $present = false;

    public function preflight($type, $parent)
    {
        if (!parent::preflight($type, $parent)) {
            return false;
        }

        $db            = Factory::getContainer()->get(DatabaseInterface::class);
        $this->present = (int) $db->setQuery($this->plugin($db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__extensions'))))->loadResult() > 0;

        return true;
    }

    public function postflight(string $type, InstallerAdapter $parent): void
    {
        if ($type === 'uninstall' || $this->present) {
            return;
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $db->setQuery($this->plugin($db->getQuery(true)->update($db->quoteName('#__extensions'))->set($db->quoteName('enabled') . ' = 1')))->execute();
    }

    private function plugin(DatabaseQuery $query): DatabaseQuery
    {
        return $query->where($query->quoteName('type') . ' = ' . $query->quote('plugin'))
            ->where($query->quoteName('folder') . ' = ' . $query->quote('editors-xtd'))
            ->where($query->quoteName('element') . ' = ' . $query->quote('documenttoarticle'));
    }
}
