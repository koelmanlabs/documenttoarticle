<?php

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\View\Import;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

final class HtmlView extends BaseHtmlView
{
    protected Form $form;

    public function display($tpl = null): void
    {
        $this->form = $this->getModel()->getForm();

        ToolbarHelper::title(Text::_('COM_DOCUMENTTOARTICLE'), 'file-import');

        $user = Factory::getApplication()->getIdentity();

        if ($user->authorise('core.admin', 'com_documenttoarticle') || $user->authorise('core.options', 'com_documenttoarticle')) {
            ToolbarHelper::preferences('com_documenttoarticle');
        }

        parent::display($tpl);
    }
}
