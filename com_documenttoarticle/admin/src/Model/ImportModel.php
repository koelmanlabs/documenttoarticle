<?php

/**
 * @package    DocumentToArticle
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Component\Documenttoarticle\Administrator\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\ApplicationHelper;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Model\FormModel;
use Joomla\Database\ParameterType;
use Joomla\Filesystem\Folder;
use Joomla\String\StringHelper;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Converter\ConversionException;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Converter\DocumentConverter;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Converter\NumberFormat;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Converter\Result;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Helper\ArticleImages;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Helper\FileTypes;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Helper\ImageStorage;

final class ImportModel extends FormModel
{
    private string $title = '';

    private int $keptImages = 0;

    private bool $hasMacros = false;

    private bool $hasTags = false;

    private bool $skippedCharts = false;

    /** @var array{scanned: int[], broken: int[]} */
    private array $pages = ['scanned' => [], 'broken' => []];

    /** @var string[] */
    private array $missingImages = [];

    /** @var string[] */
    private array $imageHosts = [];

    public function getForm($data = [], $loadData = true): Form|bool
    {
        $form = $this->loadForm('com_documenttoarticle.import', 'import', ['control' => 'jform', 'load_data' => $loadData]);

        if ($form) {
            $form->setFieldAttribute('document', 'accept', FileTypes::accept());
            $form->setFieldAttribute('document', 'description', FileTypes::describe());
        }

        return $form;
    }

    protected function loadFormData(): array
    {
        $app    = Factory::getApplication();
        $data   = (array) $app->getUserState('com_documenttoarticle.import', []);
        $target = $app->getInput()->getCmd('target', '');

        // The buttons on the dashboard lead to one of the three.
        if (\in_array($target, ['new', 'existing', 'update'], true)) {
            $data['target']  = $target;
            $data['article'] = $app->getInput()->getInt('article', 0);
        }

        $data['catid'] = ($data['catid'] ?? 0) ?: (int) ComponentHelper::getParams('com_documenttoarticle')->get('category', 0);

        return $data;
    }

    /** The title that the article got. */
    public function getTitle(): string
    {
        return $this->title;
    }

    /** The number of images that somebody added to the article by hand, and that were placed in the new text again. */
    public function getKeptImages(): int
    {
        return $this->keptImages;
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

    /** Whether a spreadsheet has charts or pictures, which do not come along. */
    public function hasSkippedCharts(): bool
    {
        return $this->skippedCharts;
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

        $result = $this->convert($file, true);
        $title = trim(strip_tags((string) ($data['title'] ?? ''))) ?: $result->title ?: trim(str_replace('_', ' ', pathinfo((string) $file['name'], PATHINFO_FILENAME)));
        $title = StringHelper::substr($title, 0, 255) ?: Text::_('COM_DOCUMENTTOARTICLE_UNTITLED');
        [$title, $alias] = $this->uniqueTitle($title, $category);

        $folder = null;

        try {
            [$html, $folder] = $this->storeImages($result, $alias, (int) ComponentHelper::getParams('com_documenttoarticle')->get('read_more', 0));
            $id              = $this->saveArticle($title, $alias, $category, $html);
        } catch (\Throwable $exception) {
            if ($folder !== null && is_dir($folder)) {
                Folder::delete($folder);
            }

            throw $exception;
        }

        $this->remember($result, $html);
        $this->log($id, $result->type);
        $this->title = $title;

        return $id;
    }

    /**
     * Opens an existing article with the content of an uploaded document in it, or with that content instead of the old
     * text. Nothing changes on the website until the user saves the article.
     *
     * @param array<string, mixed>      $data The posted form.
     * @param array<string, mixed>|null $file The uploaded file.
     */
    public function add(array $data, ?array $file): int
    {
        $id = (int) ($data['article'] ?? 0);

        if ($id < 1) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_ARTICLE');
        }

        $app     = Factory::getApplication();
        $user    = $this->getCurrentUser();
        $article = $app->bootComponent('com_documenttoarticle')->getMVCFactory()->createModel('Repair', 'Administrator')->getArticle($id);

        if ((int) $article->checked_out > 0 && (int) $article->checked_out !== (int) $user->id) {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_CHECKED_OUT');
        }

        $update = ($data['target'] ?? '') === 'update';
        $old    = $article->introtext . $article->fulltext;
        // The article keeps its own title, so that of the document would be there twice.
        $result = $this->convert($file, $update);

        if ($result->html() === '') {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_EMPTY');
        }

        // Keep the "Read more" where it was, as far as that can be told.
        $readMore        = $update && trim($article->fulltext) !== '' ? max(1, preg_match_all('#<p\b[^>]*>(?!\s*</p>)#', $article->introtext)) : 0;
        [$html, $folder] = $this->storeImages($result, $article->alias, $readMore);
        $placed          = [];

        if ($update) {
            $html            = $folder === null ? $html : ImageStorage::reuse($html, $folder, ArticleImages::files($old));
            [$html, $placed] = ArticleImages::keep($html, $old);
        }

        $html  = ComponentHelper::filterText($html);
        $model = $app->bootComponent('com_content')->getMVCFactory()->createModel('Article', 'Administrator', ['ignore_request' => true]);

        if (!$model->checkout($id)) {
            if ($folder !== null && is_dir($folder)) {
                Folder::delete($folder);
            }

            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_CHECKED_OUT');
        }

        $item              = $model->getItem($id);
        $item->articletext = match (true) {
            $update                                  => $html,
            ($data['position'] ?? 'end') === 'start' => $html . "\n" . $item->articletext,
            default                                  => $item->articletext . "\n" . $html,
        };
        // The helper of Joomla cannot be kept in the session; the field takes the numbers as well.
        $item->tags = (string) ($item->tags->tags ?? '');

        // This is how Joomla itself keeps an article that is not saved yet.
        $open = (array) $app->getUserState('com_content.edit.article.id', []);
        $app->setUserState('com_content.edit.article.id', array_values(array_unique([...array_map(intval(...), $open), $id])));
        $app->setUserState('com_content.edit.article.data', $item);
        $this->remember($result, $html);
        $this->forgetPlaced($placed, $html);

        return $id;
    }

    /**
     * Images that were placed again need no warning.
     *
     * @param array<int, array{type: string, name: string, address: string}> $placed
     */
    private function forgetPlaced(array $placed, string $html): void
    {
        $this->keptImages    = \count($placed);
        $names               = array_map(basename(...), array_column($placed, 'name'));
        $this->missingImages = array_values(array_filter($this->missingImages, static fn (string $name): bool => !\in_array(basename($name), $names, true)));

        if (\in_array('remote', array_column($placed, 'type'), true)) {
            $left             = implode(' ', array_column(ArticleImages::find($html), 'address'));
            $this->imageHosts = array_values(array_filter($this->imageHosts, static fn (string $host): bool => str_contains($left, $host)));
        }
    }

    /**
     * Gives the content of an uploaded document, to put in an article that somebody is writing.
     *
     * @param array<string, mixed>|null $file The uploaded file.
     */
    public function insert(?array $file): string
    {
        $user = $this->getCurrentUser();

        // The same check as Joomla does for its own buttons below the editor.
        if (
            !$user->authorise('core.create', 'com_content') && !$user->getAuthorisedCategories('com_content', 'core.create')
            && !(array) Factory::getApplication()->getUserState('com_content.edit.article.id')
        ) {
            throw new ConversionException('JLIB_APPLICATION_ERROR_CREATE_RECORD_NOT_PERMITTED');
        }

        $result = $this->convert($file, false);
        [$html] = $this->storeImages($result, $this->alias(pathinfo((string) $file['name'], PATHINFO_FILENAME)));
        $this->remember($result, $html);

        return ComponentHelper::filterText($html);
    }

    /** @param array<string, mixed>|null $file */
    private function convert(?array $file, bool $takeTitle): Result
    {
        $this->checkUpload($file);

        $months  = ['JANUARY', 'FEBRUARY', 'MARCH', 'APRIL', 'MAY', 'JUNE', 'JULY', 'AUGUST', 'SEPTEMBER', 'OCTOBER', 'NOVEMBER', 'DECEMBER'];
        $numbers = new NumberFormat(
            Text::_('DECIMALS_SEPARATOR'),
            Text::_('THOUSANDS_SEPARATOR'),
            Text::_('DATE_FORMAT_LC4'),
            array_map(Text::_(...), $months),
            array_map(static fn (string $month): string => Text::_($month . '_SHORT'), $months),
            array_map(Text::_(...), ['SUNDAY', 'MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY']),
            array_map(Text::_(...), ['SUN', 'MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT'])
        );
        $result  = DocumentConverter::convert($file['tmp_name'], (string) $file['name'], $takeTitle, $numbers, FileTypes::allowed());

        if ($result->html() === '' && $result->title === '') {
            throw new ConversionException('COM_DOCUMENTTOARTICLE_ERROR_EMPTY');
        }

        return $result;
    }

    /** @return array{0: string, 1: ?string} The content with the addresses of the images, and the folder they are in. */
    private function storeImages(Result $result, string $alias, int $readMore = 0): array
    {
        $html = self::styleTables($result->html($readMore));

        if (!$result->images) {
            return [$html, null];
        }

        [$folder, $addresses] = ImageStorage::store($result->images, $alias);

        foreach ($addresses as $index => $address) {
            $html = str_replace('[[document-image-' . $index . ']]', $address, $html);
        }

        return [$html, $folder];
    }

    /** Gives the tables the look that the administrator chose. */
    private static function styleTables(string $html): string
    {
        $params = ComponentHelper::getParams('com_documenttoarticle');
        $styles = ['plain' => 'table', 'striped' => 'table table-striped', 'bordered' => 'table table-bordered', 'both' => 'table table-striped table-bordered'];
        $class  = $styles[$params->get('table_style', 'plain')] ?? 'table';
        $html   = str_replace('<table class="table">', '<table class="' . $class . '">', $html);

        return $params->get('table_scroll', 0)
            ? str_replace(['<table class="', '</table>'], ['<div class="table-responsive"><table class="', '</table></div>'], $html)
            : $html;
    }

    /** Remembers for the dashboard which article was made of what. The name of the file is not kept. */
    private function log(int $article, string $type): void
    {
        $row = (object) ['article_id' => $article, 'type' => $type, 'created' => Factory::getDate()->toSql()];

        try {
            $this->getDatabase()->insertObject('#__documenttoarticle_imports', $row);
        } catch (\RuntimeException $exception) {
            // The article is there; that it is not in the list is no reason to stop.
            Log::add($exception->getMessage(), Log::WARNING, 'com_documenttoarticle');
        }
    }

    /** Keeps what the user has to know about the document. */
    private function remember(Result $result, string $html): void
    {
        $this->hasMacros     = $result->hasMacros;
        $this->skippedCharts = $result->skippedCharts;
        $this->pages         = ['scanned' => $result->scannedPages, 'broken' => $result->brokenPages, 'recognised' => $result->recognisedPages];
        $this->missingImages = array_values(array_unique($result->missingImages));
        $this->imageHosts    = array_values(array_unique($result->imageHosts));
        $this->hasTags       = preg_match('/\{\/?[a-z][\w-]*(\s[^{}]*)?\}/i', strip_tags($html)) === 1;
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
            // The column takes 255 characters: leave room for the number.
            $title = StringHelper::increment(StringHelper::strlen($title) > 245 ? rtrim(StringHelper::substr($title, 0, 240)) : $title);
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
            'access'      => (int) ComponentHelper::getParams('com_documenttoarticle')->get('access', 0) ?: (int) Factory::getApplication()->get('access', 1),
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
