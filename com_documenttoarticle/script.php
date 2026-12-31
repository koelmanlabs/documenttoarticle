<?php

/**
 * @package    Document To Article
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Installer\InstallerScript;

return new class () extends InstallerScript {
    protected $minimumPhp = '8.1.0';

    protected $minimumJoomla = '5.0.0';

    public function preflight($type, $parent)
    {
        if ($type !== 'uninstall' && (!class_exists(\ZipArchive::class) || !class_exists(\DOMDocument::class))) {
            throw new \RuntimeException('Document To Article needs the PHP extensions "zip" and "dom". Ask your web host to turn them on.');
        }

        return parent::preflight($type, $parent);
    }
};
