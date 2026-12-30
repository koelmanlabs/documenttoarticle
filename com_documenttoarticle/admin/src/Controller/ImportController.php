<?php

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Controller;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Converter\ConversionException;

final class ImportController extends BaseController
{
    public function import(): void
    {
        $this->checkToken();

        $back  = Route::_('index.php?option=com_documenttoarticle', false);
        $data  = $this->input->post->get('jform', [], 'array');
        $file  = $this->input->files->get('jform', [], 'raw')['document'] ?? null;
        $model = $this->getModel('Import');

        // Keep the choices, so that nobody has to make them again after a mistake.
        $this->app->setUserState('com_documenttoarticle.import', [
            'catid' => (int) ($data['catid'] ?? 0),
            'title' => (string) ($data['title'] ?? ''),
        ]);

        try {
            $id = $model->import($data, \is_array($file) ? $file : null);
        } catch (ConversionException $exception) {
            $this->setRedirect($back, Text::_($exception->getMessage()), 'error');

            return;
        } catch (\RuntimeException $exception) {
            $this->setRedirect($back, $exception->getMessage(), 'error');

            return;
        }

        $this->app->setUserState('com_documenttoarticle.import.title', '');
        $user = $this->app->getIdentity();

        if ($user->authorise('core.edit', 'com_content.article.' . $id) || $user->authorise('core.edit.own', 'com_content.article.' . $id)) {
            $url = 'index.php?option=com_content&task=article.edit&id=' . $id;
        } else {
            $url = 'index.php?option=com_content&view=articles';
        }

        $this->setRedirect(Route::_($url, false), Text::_('COM_DOCUMENTTOARTICLE_IMPORTED'), 'message');

        if ($model->hasMacros()) {
            $this->app->enqueueMessage(Text::_('COM_DOCUMENTTOARTICLE_MACROS_SKIPPED'), 'warning');
        }

        if ($model->hasTags()) {
            $this->app->enqueueMessage(Text::_('COM_DOCUMENTTOARTICLE_TAGS_FOUND'), 'warning');
        }

        if ($skipped = $model->getSkippedImages()) {
            $this->app->enqueueMessage(Text::plural('COM_DOCUMENTTOARTICLE_N_IMAGES_SKIPPED', $skipped), 'warning');
        }
    }
}
