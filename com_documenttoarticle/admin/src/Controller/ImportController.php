<?php

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Controller;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Converter\ConversionException;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Converter\Result;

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

        if ($missing = $model->getMissingImages()) {
            $this->app->enqueueMessage(Text::plural('COM_DOCUMENTTOARTICLE_N_IMAGES_MISSING', \count($missing), self::names($missing)), 'warning');
        }

        if ($hosts = $model->getImageHosts()) {
            $this->app->enqueueMessage(Text::sprintf('COM_DOCUMENTTOARTICLE_IMAGES_ELSEWHERE', self::names($hosts)), 'warning');
        }

        if ($model->hasTags()) {
            $this->app->enqueueMessage(Text::_('COM_DOCUMENTTOARTICLE_TAGS_FOUND'), 'warning');
        }

        if ($skipped = $model->getSkippedImages()) {
            $this->app->enqueueMessage(Text::plural('COM_DOCUMENTTOARTICLE_N_IMAGES_SKIPPED', $skipped), 'warning');
        }
    }

    /** @param string[] $names */
    private static function names(array $names): string
    {
        // Joomla shows messages as HTML.
        return implode(', ', array_map(Result::escape(...), \array_slice($names, 0, 10))) . (\count($names) > 10 ? ', …' : '');
    }
}
