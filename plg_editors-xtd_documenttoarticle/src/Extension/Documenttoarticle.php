<?php

/**
 * @package    Document To Article
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Plugin\EditorsXtd\Documenttoarticle\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Editor\Button\Button;
use Joomla\CMS\Event\Editor\EditorButtonsSetupEvent;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;

/** The button of the editor that puts a document in the article. */
final class Documenttoarticle extends CMSPlugin implements SubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return ['onEditorButtonsSetup' => 'addButton'];
    }

    public function addButton(EditorButtonsSetupEvent $event): void
    {
        $app  = $this->getApplication();
        $user = $app->getIdentity();

        // The component only works in the administrator.
        if (
            \in_array($this->_name, $event->getDisabledButtons()) || !$app->isClient('administrator')
            || !ComponentHelper::isEnabled('com_documenttoarticle') || !$user->authorise('core.manage', 'com_documenttoarticle')
        ) {
            return;
        }

        // The images of a document are put on the website, so not everybody with an editor may do this.
        if (
            !$user->authorise('core.create', 'com_content') && !$user->getAuthorisedCategories('com_content', 'core.create')
            && !(array) $app->getUserState('com_content.edit.article.id')
        ) {
            return;
        }

        $this->loadLanguage();
        $event->getButtonsRegistry()->add(new Button($this->_name, [
            'action'  => 'modal',
            'link'    => 'index.php?option=com_documenttoarticle&view=import&layout=insert&tmpl=component&editor=' . urlencode($event->getEditorId()),
            'text'    => Text::_('PLG_EDITORS-XTD_DOCUMENTTOARTICLE_BUTTON'),
            'icon'    => 'file-import',
            'iconSVG' => '<svg viewBox="0 0 24 24" width="24" height="24"><path d="M14 2H6a2 2 0 0 0-2 2v7h7V8l5 5-5 5v-3H4v5a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/></svg>',
            'name'    => $this->_type . '_' . $this->_name,
        ], ['width' => '700px', 'height' => '420px']));
    }
}
