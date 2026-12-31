<?php

/**
 * @package    Document To Article
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Controller;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Converter\ConversionException;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Converter\Result;

final class RepairController extends BaseController
{
    public function save(): void
    {
        $this->checkToken();

        $id    = $this->app->getInput()->post->getInt('id');
        $files = $this->app->getInput()->files->get('replace', [], 'raw');
        $many  = $this->app->getInput()->files->get('files', [], 'raw');

        $this->setRedirect(Route::_('index.php?option=com_documenttoarticle&view=repair&id=' . $id, false));

        try {
            $result = $this->getModel('Repair')->repair($id, \is_array($files) ? $files : [], \is_array($many) ? $many : []);
        } catch (ConversionException $exception) {
            $this->setMessage(Text::_($exception->getMessage()), 'error');

            return;
        } catch (\RuntimeException $exception) {
            $this->setMessage(Result::escape($exception->getMessage()), 'error');

            return;
        }

        if ($result['placed'] > 0) {
            $this->app->enqueueMessage(Text::plural('COM_DOCUMENTTOARTICLE_N_IMAGES_PLACED', $result['placed']), 'message');
        } elseif (!$result['unknown'] && !$result['refused']) {
            $this->app->enqueueMessage(Text::_('COM_DOCUMENTTOARTICLE_NO_IMAGES_CHOSEN'), 'warning');
        }

        foreach (['unknown' => 'COM_DOCUMENTTOARTICLE_IMAGES_UNKNOWN', 'refused' => 'COM_DOCUMENTTOARTICLE_IMAGES_REFUSED'] as $kind => $text) {
            if ($result[$kind]) {
                // Joomla shows messages as HTML.
                $this->app->enqueueMessage(Text::sprintf($text, implode(', ', array_map(Result::escape(...), $result[$kind]))), 'warning');
            }
        }
    }
}
