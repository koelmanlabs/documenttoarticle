<?php

/**
 * @package    Document To Article
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Database\ParameterType;
use Joomla\Filesystem\Folder;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Converter\ConversionException;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Converter\Result;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Helper\ArticleImages;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Helper\ImageStorage;

/** Puts images in an article on the places where they are missing. */
final class RepairModel extends BaseDatabaseModel
{
    private const MAX_SIZE = 25 * 1024 * 1024;

    public function getArticle(int $id): object
    {
        $database = $this->getDatabase();
        $query    = $database->getQuery(true)
            ->select($database->quoteName(['id', 'title', 'alias', 'catid', 'introtext', 'fulltext', 'created_by', 'checked_out']))
            ->from($database->quoteName('#__content'))
            ->where($database->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $article  = $database->setQuery($query)->loadObject();

        if (!$article || !$this->canEdit($article)) {
            throw new ConversionException('JLIB_APPLICATION_ERROR_EDIT_NOT_PERMITTED');
        }

        return $article;
    }

    /** @return object[] The last articles that still have a marked place, and that this user may edit. */
    public function getUnfinished(): array
    {
        $database = $this->getDatabase();
        $query    = $database->getQuery(true)
            ->select($database->quoteName(['id', 'title', 'created_by']))
            ->from($database->quoteName('#__content'))
            ->where($database->quoteName('state') . ' >= 0')
            ->where('(' . $database->quoteName('introtext') . ' LIKE ' . $database->quote('%data-document-image="%')
                . ' OR ' . $database->quoteName('fulltext') . ' LIKE ' . $database->quote('%data-document-image="%') . ')')
            ->order($database->quoteName('id') . ' DESC');

        return array_values(array_filter($database->setQuery($query, 0, 20)->loadObjectList(), $this->canEdit(...)));
    }

    private function canEdit(object $article): bool
    {
        $user  = $this->getCurrentUser();
        $asset = 'com_content.article.' . $article->id;

        return $user->authorise('core.edit', $asset)
            || ($user->authorise('core.edit.own', $asset) && $user->id > 0 && (int) $article->created_by === (int) $user->id);
    }

    /**
     * @param array<string, array<string, mixed>> $files One file for one image, by the key of that image.
     * @param array<int, array<string, mixed>>    $many  Files that find their place by their name.
     *
     * @return array{placed: int, unknown: string[], refused: string[]}
     */
    public function repair(int $id, array $files, array $many): array
    {
        $article = $this->getArticle($id);
        $user    = $this->getCurrentUser();

        if ((int) $article->checked_out > 0 && (int) $article->checked_out !== (int) $user->id) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_CHECKED_OUT');
        }

        $found   = ArticleImages::find($article->introtext . $article->fulltext);
        $result  = ['placed' => 0, 'unknown' => [], 'refused' => []];
        $chosen  = [];

        foreach ($many as $file) {
            $name = mb_strtolower((string) ($file['name'] ?? ''));
            $keys = array_keys(array_filter($found, static fn ($image) => mb_strtolower(basename($image['name'])) === $name));

            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            if (!$keys) {
                $result['unknown'][] = (string) $file['name'];
            }

            foreach ($keys as $key) {
                $chosen[$key] = $file;
            }
        }

        foreach ($files as $key => $file) {
            if (isset($found[$key]) && \is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $chosen[$key] = $file;
            }
        }

        $images = [];
        $places = [];

        foreach ($chosen as $key => $file) {
            $image = $this->read($file);

            if ($image === null) {
                $result['refused'][] = (string) ($file['name'] ?? '?');
                continue;
            }

            // One file can belong in several places.
            $same = array_search($image, $images, true);

            if ($same === false) {
                $images[] = $image;
                $same     = array_key_last($images);
            }

            $places[$key] = $same;
        }

        $result['refused'] = array_values(array_unique($result['refused']));

        if (!$images) {
            return $result;
        }

        [$folder, $addresses] = ImageStorage::store($images, $article->alias);

        try {
            $new = [];

            foreach ($places as $key => $index) {
                $size      = getimagesize(JPATH_ROOT . '/' . $addresses[$index]);
                $new[$key] = ['src' => $addresses[$index], 'width' => (int) $size[0], 'height' => (int) $size[1]];
            }

            $this->saveText(
                $article,
                ArticleImages::replace($article->introtext, $new),
                ArticleImages::replace($article->fulltext, $new)
            );
        } catch (\Throwable $exception) {
            Folder::delete($folder);

            throw $exception;
        }

        $result['placed'] = \count($places);

        return $result;
    }

    /**
     * @param array<string, mixed> $file
     *
     * @return ?array{data: string, extension: string}
     */
    private function read(array $file): ?array
    {
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '') || filesize($file['tmp_name']) > self::MAX_SIZE) {
            return null;
        }

        $data      = (string) file_get_contents($file['tmp_name']);
        $extension = Result::imageType($data);

        return $extension === null ? null : ['data' => $data, 'extension' => $extension];
    }

    private function saveText(object $article, string $intro, string $full): void
    {
        $model = Factory::getApplication()->bootComponent('com_content')->getMVCFactory()
            ->createModel('Article', 'Administrator', ['ignore_request' => true]);
        $item  = $model->getItem($article->id);

        $saved = $model->save([
            'id'          => (int) $article->id,
            'title'       => $article->title,
            'alias'       => $article->alias,
            'catid'       => (int) $article->catid,
            'articletext' => $intro . (trim($full) === '' ? '' : '<hr id="system-readmore">' . $full),
            // Without these, Joomla would take them off the article.
            'tags'        => array_filter(explode(',', (string) ($item->tags->tags ?? ''))),
        ]);

        if (!$saved) {
            throw new \RuntimeException($model->getError() ?: Text::_('COM_DOCUMENTTOARTICLE_ERROR_SAVE'));
        }
    }
}
