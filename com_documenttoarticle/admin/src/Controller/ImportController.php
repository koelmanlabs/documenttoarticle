<?php

/**
 * @package    DocumentToArticle
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Controller;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Router\Route;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Converter\ConversionException;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Converter\Result;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Model\ImportModel;

final class ImportController extends BaseController
{
    public function import(): void
    {
        $this->checkToken();

        $back  = Route::_('index.php?option=com_documenttoarticle&view=import', false);
        $data  = $this->app->getInput()->post->get('jform', [], 'array');
        $file  = $this->app->getInput()->files->get('jform', [], 'raw')['document'] ?? null;
        $model = $this->getModel('Import');

        $target = \in_array($data['target'] ?? '', ['existing', 'update'], true) ? $data['target'] : 'new';
        $add    = $target !== 'new';

        // Keep the choices, so that nobody has to make them again after a mistake.
        $this->app->setUserState('com_documenttoarticle.import', [
            'catid'    => (int) ($data['catid'] ?? 0),
            'title'    => (string) ($data['title'] ?? ''),
            'target'   => $target,
            'article'  => (int) ($data['article'] ?? 0),
            'position' => ($data['position'] ?? 'end') === 'start' ? 'start' : 'end',
        ]);

        try {
            $file = \is_array($file) ? $file : null;
            $id   = $add ? $model->add($data, $file) : $model->import($data, $file);
        } catch (ConversionException $exception) {
            $this->setRedirect($back, Text::_($exception->getMessage()), 'error');

            return;
        } catch (\RuntimeException $exception) {
            $this->setRedirect($back, Result::escape($exception->getMessage()), 'error');

            return;
        }

        $this->app->setUserState('com_documenttoarticle.import.title', '');
        $this->app->setUserState('com_documenttoarticle.import.article', 0);

        if ($add) {
            $this->app->setUserState('com_documenttoarticle.import.target', 'new');
            $this->setRedirect(Route::_('index.php?option=com_content&view=article&layout=edit&id=' . $id, false), Text::_('COM_DOCUMENTTOARTICLE_' . ($target === 'update' ? 'UPDATED' : 'ADDED')), 'warning');

            if ($model->getKeptImages()) {
                $this->app->enqueueMessage(Text::plural('COM_DOCUMENTTOARTICLE_N_IMAGES_KEPT', $model->getKeptImages()), 'info');
            }

            foreach ($this->warnings($model, false) as $warning) {
                $this->app->enqueueMessage($warning, 'warning');
            }

            return;
        }

        $edit    = $this->canEdit($id);
        $missing = $model->getMissingImages();
        $hosts   = $model->getImageHosts();
        $repair  = $edit && ($missing || $hosts);

        if ($repair) {
            $url = 'index.php?option=com_documenttoarticle&view=repair&id=' . $id;
        } else {
            $url = $edit ? 'index.php?option=com_content&task=article.edit&id=' . $id : 'index.php?option=com_content&view=articles';
        }

        $this->setRedirect(Route::_($url, false), Text::_('COM_DOCUMENTTOARTICLE_IMPORTED' . ($repair ? '_CHECK' : '')), 'message');

        foreach ($this->warnings($model, $repair) as $warning) {
            $this->app->enqueueMessage($warning, 'warning');
        }
    }

    /** Gives the content of a document to the window that the button below the editor opens. */
    public function insert(): void
    {
        $this->reply(fn (ImportModel $model, ?array $file): array => [
            'html'     => $model->insert($file),
            'warnings' => $this->warnings($model, false),
        ]);
    }

    /** Makes an article of one of the documents that somebody chose at the same time. The browser sends them one by one. */
    public function batch(): void
    {
        $data = $this->app->getInput()->post->get('jform', [], 'array');

        $this->reply(function (ImportModel $model, ?array $file) use ($data): array {
            $id     = $model->import(['catid' => (int) ($data['catid'] ?? 0)], $file);
            $edit   = $this->canEdit($id);
            $repair = $edit && ($model->getMissingImages() || $model->getImageHosts());

            return [
                'title'    => $model->getTitle(),
                'edit'     => $edit ? Route::_('index.php?option=com_content&task=article.edit&id=' . $id, false) : '',
                'repair'   => $repair ? Route::_('index.php?option=com_documenttoarticle&view=repair&id=' . $id, false) : '',
                'warnings' => $this->warnings($model, $repair),
            ];
        });
    }

    private function canEdit(int $id): bool
    {
        $user = $this->app->getIdentity();

        return $user->authorise('core.edit', 'com_content.article.' . $id) || $user->authorise('core.edit.own', 'com_content.article.' . $id);
    }

    /** Answers a script with what comes out of the uploaded document, or with what went wrong. */
    private function reply(callable $convert): void
    {
        $file = $this->app->getInput()->files->get('jform', [], 'raw')['document'] ?? null;

        try {
            if (!$this->checkToken('post', false)) {
                throw new ConversionException('JINVALID_TOKEN_NOTICE');
            }

            $reply = new JsonResponse($convert($this->getModel('Import'), \is_array($file) ? $file : null));
        } catch (ConversionException $exception) {
            $reply = new JsonResponse(null, Text::_($exception->getMessage()), true);
        } catch (\RuntimeException $exception) {
            $reply = new JsonResponse(null, Result::escape($exception->getMessage()), true);
        }

        $this->app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $this->app->sendHeaders();
        echo $reply;
        $this->app->close();
    }

    /**
     * @param bool $repair Whether the next screen tells about each image.
     *
     * @return string[]
     */
    private function warnings(ImportModel|BaseDatabaseModel $model, bool $repair): array
    {
        $warnings = [];
        $missing  = $repair ? [] : $model->getMissingImages();
        $hosts    = $repair ? [] : $model->getImageHosts();

        if ($model->hasMacros()) {
            $warnings[] = Text::_('COM_DOCUMENTTOARTICLE_MACROS_SKIPPED');
        }

        if ($model->hasSkippedCharts()) {
            $warnings[] = Text::_('COM_DOCUMENTTOARTICLE_CHARTS_SKIPPED');
        }

        if ($missing) {
            $warnings[] = Text::plural('COM_DOCUMENTTOARTICLE_N_IMAGES_MISSING', \count($missing), self::names($missing))
                . ' ' . Text::_('COM_DOCUMENTTOARTICLE_REPAIR_LATER');
        }

        if ($hosts) {
            $warnings[] = Text::sprintf('COM_DOCUMENTTOARTICLE_IMAGES_ELSEWHERE', self::names($hosts));
        }

        foreach (array_filter($model->getPages()) as $kind => $pages) {
            $warnings[] = Text::sprintf('COM_DOCUMENTTOARTICLE_PAGES_' . strtoupper($kind), self::names(array_map(strval(...), $pages)));
        }

        if ($model->hasTags()) {
            $warnings[] = Text::_('COM_DOCUMENTTOARTICLE_TAGS_FOUND');
        }

        return $warnings;
    }

    /** @param string[] $names */
    private static function names(array $names): string
    {
        // Joomla shows messages as HTML.
        return implode(', ', array_map(Result::escape(...), \array_slice($names, 0, 10))) . (\count($names) > 10 ? ', …' : '');
    }
}
