<?php

/**
 * @package    Document To Article
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\View\Repair;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\GenericDataException;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Converter\ConversionException;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Helper\ArticleImages;

final class HtmlView extends BaseHtmlView
{
    protected object $article;

    /** @var array<string, array{type: string, name: string, address: string}> */
    protected array $images;

    public function display($tpl = null): void
    {
        try {
            $this->article = $this->getModel()->getArticle(Factory::getApplication()->getInput()->getInt('id'));
        } catch (ConversionException $exception) {
            throw new GenericDataException(Text::_($exception->getMessage()), 403);
        }

        $this->images = ArticleImages::find($this->article->introtext . $this->article->fulltext);

        ToolbarHelper::title(Text::_('COM_DOCUMENTTOARTICLE_REPAIR'), 'images');

        parent::display($tpl);
    }
}
