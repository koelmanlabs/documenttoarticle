<?php

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\ApplicationHelper;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\FormModel;
use Joomla\Database\ParameterType;
use Joomla\Filesystem\Folder;
use Joomla\String\StringHelper;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Converter\ConversionException;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Converter\DocumentConverter;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Helper\ImageStorage;

final class ImportModel extends FormModel
{
    private bool $hasMacros = false;

    private bool $hasTags = false;

    /** @var array{scanned: int[], broken: int[]} */
    private array $pages = ['scanned' => [], 'broken' => []];

    /** @var string[] */
    private array $missingImages = [];

    /** @var string[] */
    private array $imageHosts = [];

    public function getForm($data = [], $loadData = true): Form|bool
    {
        return $this->loadForm('com_documenttoarticle.import', 'import', ['control' => 'jform', 'load_data' => $loadData]);
    }

    protected function loadFormData(): array
    {
        return (array) Factory::getApplication()->getUserState('com_documenttoarticle.import', []);
    }

    public function hasMacros(): bool
    {
        return $this->hasMacros;
    }

    /** @return string[] */
    public function getMissingImages(): array
    {
        return $this->missingImages;
    }

    /** @return string[] */
    public function getImageHosts(): array
    {
        return $this->imageHosts;
    }

    /** @return array{scanned: int[], broken: int[]} The pages of a PDF without text, and those that could not be read. */
    public function getPages(): array
    {
        return $this->pages;
    }

    /** Whether the text has something like {loadposition x}, which a plugin of the site can act on. */
    public function hasTags(): bool
    {
        return $this->hasTags;
    }

    /**
     * Makes an unpublished article of an uploaded document.
     *
     * @param array<string, mixed>      $data The posted form.
     * @param array<string, mixed>|null $file The uploaded file.
     */
    public function import(array $data, ?array $file): int
    {
        $category = (int) ($data['catid'] ?? 0);

        if ($category < 1 || !$this->categoryExists($category)) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_CATEGORY');
        }

        if (!$this->getCurrentUser()->authorise('core.create', 'com_content.category.' . $category)) {
            throw new ConversionException('JLIB_APPLICATION_ERROR_CREATE_RECORD_NOT_PERMITTED');
        }

        $this->checkUpload($file);

        $result = DocumentConverter::convert($file['tmp_name'], (string) $file['name']);
        $html   = $result->html();

        if ($html === '' && $result->title === '') {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_EMPTY');
        }

        $title = trim(strip_tags((string) ($data['title'] ?? ''))) ?: $result->title ?: trim(pathinfo((string) $file['name'], PATHINFO_FILENAME));
        $title = StringHelper::substr($title, 0, 255) ?: Text::_('COM_DOCUMENTTOARTICLE_UNTITLED');
        [$title, $alias] = $this->uniqueTitle($title, $category);

        $folder = null;

        try {
            if ($result->images) {
                [$folder, $addresses] = ImageStorage::store($result->images, $alias);

                foreach ($addresses as $index => $address) {
                    $html = str_replace('[[document-image-' . $index . ']]', $address, $html);
                }
            }

            $id = $this->saveArticle($title, $alias, $category, $html);
        } catch (\Throwable $exception) {
            if ($folder !== null && is_dir($folder)) {
                Folder::delete($folder);
            }

            throw $exception;
        }

        $this->hasMacros     = $result->hasMacros;
        $this->pages         = ['scanned' => $result->scannedPages, 'broken' => $result->brokenPages];
        $this->missingImages = array_values(array_unique($result->missingImages));
        $this->imageHosts    = array_values(array_unique($result->imageHosts));
        $this->hasTags       = preg_match('/\{\/?[a-z][\w-]*(\s[^{}]*)?\}/i', strip_tags($html)) === 1;

        return $id;
    }

    /** @param array<string, mixed>|null $file */
    private function checkUpload(?array $file): void
    {
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;

        if (\in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_UPLOAD_SIZE');
        }

        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_NO_FILE');
        }
    }

    private function categoryExists(int $id): bool
    {
        $database = $this->getDatabase();
        $query    = $database->getQuery(true)
            ->select('COUNT(*)')
            ->from($database->quoteName('#__categories'))
            ->where($database->quoteName('id') . ' = :id')
            ->where($database->quoteName('extension') . ' = ' . $database->quote('com_content'))
            ->bind(':id', $id, ParameterType::INTEGER);

        return (int) $database->setQuery($query)->loadResult() === 1;
    }

    /** @return array{0: string, 1: string} */
    private function uniqueTitle(string $title, int $category): array
    {
        $alias    = $this->alias($title);
        $database = $this->getDatabase();
        $query    = $database->getQuery(true)
            ->select('COUNT(*)')
            ->from($database->quoteName('#__content'))
            ->where($database->quoteName('catid') . ' = :category')
            ->where($database->quoteName('alias') . ' = :alias')
            ->bind(':category', $category, ParameterType::INTEGER)
            ->bind(':alias', $alias);

        while ((int) $database->setQuery($query)->loadResult() > 0) {
            $title = StringHelper::increment($title);
            $alias = StringHelper::increment($alias, 'dash');
        }

        return [$title, $alias];
    }

    private function alias(string $title): string
    {
        // Leave room for a number behind it.
        $alias = trim(StringHelper::substr(ApplicationHelper::stringURLSafe($title), 0, 380), '-');

        return $alias !== '' ? $alias : Factory::getDate()->format('Y-m-d-H-i-s');
    }

    private function saveArticle(string $title, string $alias, int $category, string $html): int
    {
        $model = Factory::getApplication()->bootComponent('com_content')->getMVCFactory()
            ->createModel('Article', 'Administrator', ['ignore_request' => true]);

        $saved = $model->save([
            'id'          => 0,
            'title'       => $title,
            'alias'       => $alias,
            'catid'       => $category,
            'articletext' => ComponentHelper::filterText($html),
            'state'       => 0,
            'access'      => (int) Factory::getApplication()->get('access', 1),
            'language'    => '*',
            'created_by'  => (int) $this->getCurrentUser()->id,
            'metakey'     => '',
            'metadesc'    => '',
            'metadata'    => ['robots' => '', 'author' => '', 'rights' => ''],
        ]);

        if (!$saved) {
            throw new \RuntimeException($model->getError() ?: Text::_('COM_DOCUMENTTOARTICLE_ERROR_SAVE'));
        }

        return (int) $model->getState('article.id');
    }
}
