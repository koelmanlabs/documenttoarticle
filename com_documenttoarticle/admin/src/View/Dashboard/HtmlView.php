<?php

/**
 * @package    DocumentToArticle
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\View\Dashboard;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Helper\Assets;

final class HtmlView extends BaseHtmlView
{
    /** @var object[] */
    protected array $recent = [];

    /** @var object[] Articles in which images are still missing. */
    protected array $unfinished = [];

    /** @var array<int, array{state: string, name: string, text: string}> Only for who may change the options. */
    protected array $checks = [];

    protected string $version = '';

    /** Where the manual is, in the language of the user. */
    protected string $manual = '';

    protected string $questions = '';

    public function display($tpl = null): void
    {
        $model            = $this->getModel();
        $this->recent     = $model->getRecent();
        $this->version    = $model->getVersion();
        $this->unfinished = Factory::getApplication()->bootComponent('com_documenttoarticle')->getMVCFactory()
            ->createModel('Repair', 'Administrator')->getUnfinished();

        $docs  = 'https://github.com/koelmanlabs/documenttoarticle/blob/main/docs/';
        $dutch = str_starts_with(Factory::getApplication()->getLanguage()->getTag(), 'nl');

        $this->manual    = $docs . ($dutch ? 'nl/handleiding.md' : 'manual.md');
        $this->questions = $docs . ($dutch ? 'nl/veelgestelde-vragen.md' : 'faq.md');

        ToolbarHelper::title(Text::_('COM_DOCUMENTTOARTICLE_DASHBOARD_TITLE'), 'file-import fa-file-import');

        if ($model->canConfigure()) {
            $this->checks = $model->getChecks();
            ToolbarHelper::preferences('com_documenttoarticle');
        }

        Assets::style($this->getDocument()->getWebAssetManager());

        parent::display($tpl);
    }
}
