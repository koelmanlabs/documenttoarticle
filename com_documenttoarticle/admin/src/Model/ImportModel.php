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
use Joomla\Filesystem\Path;
use Joomla\String\StringHelper;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Converter\ConversionException;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Converter\DocumentConverter;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Converter\ImageCleaner;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Converter\Result;

final class ImportModel extends FormModel
{
    /** Larger pictures need more memory to resize than most websites have. */
    private const MAX_RESIZE_PIXELS = 40000000;

    private int $skippedImages = 0;

    private bool $hasMacros = false;

    private bool $hasTags = false;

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

    public function getSkippedImages(): int
    {
        return $this->skippedImages;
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
            throw new ConversionException($result->skippedImages ? 'COM_DOCUMENTTOARTICLE_ERROR_ONLY_UNSUPPORTED' : 'COM_DOCUMENTTOARTICLE_ERROR_EMPTY');
        }

        $title = trim(strip_tags((string) ($data['title'] ?? ''))) ?: $result->title ?: trim(pathinfo((string) $file['name'], PATHINFO_FILENAME));
        $title = StringHelper::substr($title, 0, 255) ?: Text::_('COM_DOCUMENTTOARTICLE_UNTITLED');
        [$title, $alias] = $this->uniqueTitle($title, $category);

        $folder = null;

        try {
            if ($result->images) {
                [$folder, $html] = $this->storeImages($result, $html, $alias);
            }

            $id = $this->saveArticle($title, $alias, $category, $html);
        } catch (\Throwable $exception) {
            if ($folder !== null && is_dir($folder)) {
                Folder::delete($folder);
            }

            throw $exception;
        }

        $this->skippedImages = $result->skippedImages;
        $this->hasMacros     = $result->hasMacros;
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

    /** @return array{0: string, 1: string} The folder on the server, and the HTML with the addresses of the images. */
    private function storeImages(Result $result, string $html, string $alias): array
    {
        $parameters = ComponentHelper::getParams('com_documenttoarticle');
        $root       = trim(ComponentHelper::getParams('com_media')->get('image_path', 'images'), '/');
        $base       = trim(preg_replace('#[^\w/-]+#', '', (string) $parameters->get('image_folder', 'documents')) ?? '', '/');
        $name       = trim(preg_replace('/[^a-z0-9-]+/', '', strtolower($alias)) ?? '', '-');
        $name       = trim(substr($name, 0, 60), '-') ?: 'document';
        $parent     = $root . ($base === '' ? '' : '/' . $base);
        $folder     = $parent . '/' . $name;

        for ($i = 2; file_exists(JPATH_ROOT . '/' . $folder); $i++) {
            $folder = $parent . '/' . $name . '-' . $i;
        }

        $path = Path::check(JPATH_ROOT . '/' . $folder);

        if (!Folder::create($path)) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_FOLDER');
        }

        $width = (int) $parameters->get('image_width', 1600);

        foreach ($result->images as $index => $image) {
            $file        = $name . '-' . ($index + 1) . '.' . $image['extension'];
            $orientation = $image['extension'] === 'jpg' ? ImageCleaner::orientation($image['data']) : 1;
            $data        = ImageCleaner::clean($this->resize($image['data'], $image['extension'], $width), $image['extension'], $orientation);

            if (file_put_contents($path . '/' . $file, $data) === false) {
                Folder::delete($path);

                throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_FOLDER');
            }

            $html = str_replace('[[document-image-' . $index . ']]', $folder . '/' . $file, $html);
        }

        return [$path, $html];
    }

    /** Makes a large photo smaller. Gives back the original when that is not possible or not needed. */
    private function resize(string $data, string $extension, int $width): string
    {
        $size = getimagesizefromstring($data);

        if (
            $width < 1 || $size[0] <= $width || $size[0] * $size[1] > self::MAX_RESIZE_PIXELS
            || !\in_array($extension, ['jpg', 'png'], true) || !\function_exists('imagecreatefromstring')
        ) {
            return $data;
        }

        $source = @imagecreatefromstring($data);
        $scaled = $source ? imagescale($source, $width, -1, IMG_BICUBIC) : false;

        if (!$scaled) {
            return $data;
        }

        ob_start();

        if ($extension === 'jpg') {
            imagejpeg($scaled, null, 85);
        } else {
            imagesavealpha($scaled, true);
            imagepng($scaled);
        }

        $smaller = (string) ob_get_clean();

        return $smaller !== '' && \strlen($smaller) < \strlen($data) ? $smaller : $data;
    }
}
