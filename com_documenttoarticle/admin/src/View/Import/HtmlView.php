<?php

/**
 * @package    DocumentToArticle
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\View\Import;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Uri\Uri;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Helper\FileTypes;

final class HtmlView extends BaseHtmlView
{
    protected Form $form;

    /** Whether the editor has the button to insert a document. */
    protected bool $hasButton = false;

    public function display($tpl = null): void
    {
        $this->form = $this->getModel()->getForm();

        if ($this->getLayout() === 'insert') {
            parent::display($tpl);

            return;
        }

        $this->hasButton = PluginHelper::isEnabled('editors-xtd', 'documenttoarticle');

        ToolbarHelper::title(Text::_('COM_DOCUMENTTOARTICLE_IMPORT_TITLE'), 'file-import');
        ToolbarHelper::link(Route::_('index.php?option=com_documenttoarticle'), 'COM_DOCUMENTTOARTICLE_DASHBOARD', 'home');

        $user = Factory::getApplication()->getIdentity();

        if ($user->authorise('core.admin', 'com_documenttoarticle') || $user->authorise('core.options', 'com_documenttoarticle')) {
            ToolbarHelper::preferences('com_documenttoarticle');
        }

        parent::display($tpl);
    }

    /** Loads a script of this component, with the texts and the limits it needs. */
    protected function useScript(string $name): void
    {
        $texts = [
            'PDF_START', 'PDF_PROGRESS', 'PDF_PAGE', 'ERROR_PASSWORD', 'ERROR_DAMAGED', 'ERROR_TOO_LONG', 'ERROR_UPLOAD_SIZE',
            'ERROR_PDF_SCANNED', 'ERROR_PDF_UNREADABLE', 'ERROR_PDF_FAILED', 'PDF_RECOGNISING', 'ERROR_TYPE_OFF', 'INSERT_BUSY', 'INSERT_DONE', 'INSERT_FAILED',
            'MANY_BUSY', 'MANY_CHECK', 'MANY_CHOSEN', 'MANY_DONE', 'MANY_FAILED', 'MANY_LEFT', 'MANY_MADE', 'MANY_ONE', 'MANY_STOPPING', 'MANY_WAITING',
        ];

        foreach ($texts as $key) {
            Text::script('COM_DOCUMENTTOARTICLE_' . $key);
        }

        $limits = array_filter(
            [(int) HTMLHelper::_('number.bytes', \ini_get('upload_max_filesize'), ''), (int) HTMLHelper::_('number.bytes', \ini_get('post_max_size'), '') - 20000],
            static fn ($limit) => $limit > 0
        );
        // Changes with every installation, so that browsers do not keep old scripts.
        $version = substr(md5((string) @filemtime(JPATH_ROOT . '/media/com_documenttoarticle/js/' . $name . '.js')), 0, 8);

        $this->getDocument()->addScriptOptions('com_documenttoarticle', [
            'width'  => (int) ComponentHelper::getParams('com_documenttoarticle')->get('image_width', 1600),
            'limit'  => $limits ? min($limits) : 0,
            'ocr'    => $this->recogniser(),
            'pdf'    => \in_array('pdf', FileTypes::allowed(), true),
            'editor' => Factory::getApplication()->getInput()->getCmd('editor', ''),
        ]);
        $this->getDocument()->getWebAssetManager()->useScript('keepalive')->useScript('form.validate')->useScript('messages')
            ->registerAndUseScript(
                'com_documenttoarticle.' . $name,
                'com_documenttoarticle/' . $name . '.js',
                ['version' => $version],
                ['type' => 'module'],
                ['core', 'messages']
            );
    }

    /** Where the script is that recognises the text in scans. It comes with a plugin of its own. */
    private function recogniser(): ?array
    {
        $folder = '/media/plg_documenttoarticle_ocr/';
        $script = JPATH_ROOT . $folder . 'js/ocr.js';

        if (!PluginHelper::isEnabled('documenttoarticle', 'ocr') || !is_file($script)) {
            return null;
        }

        $languages = array_map(static fn ($file) => basename($file, '.traineddata.gz'), glob(JPATH_ROOT . $folder . 'languages/*.traineddata.gz') ?: []);
        // The first language counts most.
        usort($languages, static fn ($a, $b) => [$a !== 'nld', $a] <=> [$b !== 'nld', $b]);

        return $languages ? [
            'script'    => Uri::root(true) . $folder . 'js/ocr.js?' . substr(md5((string) filemtime($script)), 0, 8),
            'languages' => $languages,
        ] : null;
    }
}
