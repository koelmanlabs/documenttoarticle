<?php

/**
 * @package    DocumentToArticle
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Plugin\PluginHelper;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Helper\FileTypes;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Helper\ImageStorage;

final class DashboardModel extends BaseDatabaseModel
{
    private const SMALL_UPLOAD = 8 * 1024 * 1024;

    /** @return object[] The last articles that were made of a document, and that this user may edit. */
    public function getRecent(): array
    {
        $database = $this->getDatabase();
        $query    = $database->getQuery(true)
            ->select($database->quoteName(['c.id', 'c.title', 'c.state', 'c.created_by', 'i.type', 'i.created']))
            ->select($database->quoteName('u.name', 'author'))
            ->from($database->quoteName('#__documenttoarticle_imports', 'i'))
            ->join('INNER', $database->quoteName('#__content', 'c'), $database->quoteName('c.id') . ' = ' . $database->quoteName('i.article_id'))
            ->join('LEFT', $database->quoteName('#__users', 'u'), $database->quoteName('u.id') . ' = ' . $database->quoteName('c.created_by'))
            ->where($database->quoteName('c.state') . ' >= 0')
            ->order($database->quoteName('i.article_id') . ' DESC');
        $user     = $this->getCurrentUser();
        $mayEdit  = static fn (object $article): bool => $user->authorise('core.edit', 'com_content.article.' . $article->id)
            || ($user->authorise('core.edit.own', 'com_content.article.' . $article->id) && (int) $article->created_by === (int) $user->id);

        return \array_slice(array_values(array_filter($database->setQuery($query, 0, 50)->loadObjectList(), $mayEdit)), 0, 10);
    }

    /**
     * What an administrator wants to know about this site.
     *
     * @return array<int, array{state: string, name: string, text: string}> The state is ok, warning or off.
     */
    public function getChecks(): array
    {
        $limits = array_filter([
            (int) HTMLHelper::_('number.bytes', \ini_get('upload_max_filesize'), ''),
            (int) HTMLHelper::_('number.bytes', \ini_get('post_max_size'), ''),
        ]);
        $limit  = $limits ? min($limits) : 0;
        $folder = ImageStorage::isWritable();
        $gd     = \extension_loaded('gd');
        $button = PluginHelper::isEnabled('editors-xtd', 'documenttoarticle');
        $ocr    = PluginHelper::isEnabled('documenttoarticle', 'ocr');
        $check  = static fn (string $state, string $name, string $text): array => [
            'state' => $state,
            'name'  => Text::_('COM_DOCUMENTTOARTICLE_CHECK_' . $name),
            'text'  => $text,
        ];
        $say    = static fn (string $key): string => Text::_('COM_DOCUMENTTOARTICLE_CHECK_' . $key);

        return [
            $check('ok', 'TYPES', FileTypes::describe()),
            $check(
                $limit && $limit < self::SMALL_UPLOAD ? 'warning' : 'ok',
                'UPLOAD',
                $limit ? HTMLHelper::_('number.bytes', $limit) . ($limit < self::SMALL_UPLOAD ? '. ' . $say('UPLOAD_SMALL') : '') : $say('UPLOAD_NONE')
            ),
            $check($folder ? 'ok' : 'warning', 'FOLDER', $say($folder ? 'FOLDER_OK' : 'FOLDER_LOCKED')),
            $check($gd ? 'ok' : 'warning', 'PHOTOS', $say($gd ? 'PHOTOS_OK' : 'PHOTOS_NO_GD')),
            $check($button ? 'ok' : 'off', 'BUTTON', $say($button ? 'BUTTON_ON' : 'BUTTON_OFF')),
            $check($ocr ? 'ok' : 'off', 'OCR', $say($ocr ? 'OCR_ON' : (is_dir(JPATH_PLUGINS . '/documenttoarticle/ocr') ? 'OCR_OFF' : 'OCR_ABSENT'))),
        ];
    }

    public function getVersion(): string
    {
        $manifest = JPATH_ADMINISTRATOR . '/components/com_documenttoarticle/documenttoarticle.xml';

        return is_file($manifest) ? (string) (Installer::parseXMLInstallFile($manifest)['version'] ?? '') : '';
    }

    /** Whether this user may see and change the options. */
    public function canConfigure(): bool
    {
        $user = $this->getCurrentUser();

        return $user->authorise('core.admin', 'com_documenttoarticle') || $user->authorise('core.options', 'com_documenttoarticle');
    }
}
