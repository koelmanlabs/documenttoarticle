<?php

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var \Koelmanlabs\Component\Documenttoarticle\Administrator\View\Import\HtmlView $this */

foreach (['PDF_START', 'PDF_PROGRESS', 'PDF_PAGE', 'ERROR_PASSWORD', 'ERROR_DAMAGED', 'ERROR_TOO_LONG', 'ERROR_UPLOAD_SIZE', 'ERROR_PDF_SCANNED', 'ERROR_PDF_FAILED'] as $key) {
	Text::script('COM_DOCUMENTTOARTICLE_' . $key);
}

$limits = array_filter([(int) HTMLHelper::_('number.bytes', ini_get('upload_max_filesize'), ''), (int) HTMLHelper::_('number.bytes', ini_get('post_max_size'), '') - 20000], static fn ($limit) => $limit > 0);
// Changes with every installation, so that browsers do not keep old scripts.
$version = substr(md5((string) @filemtime(JPATH_ROOT . '/media/com_documenttoarticle/js/import.js')), 0, 8);
$this->getDocument()->addScriptOptions('com_documenttoarticle', [
	'width' => (int) ComponentHelper::getParams('com_documenttoarticle')->get('image_width', 1600),
	'limit' => $limits ? min($limits) : 0,
]);
$this->getDocument()->getWebAssetManager()->useScript('keepalive')->useScript('form.validate')->useScript('messages')
	->registerAndUseScript('com_documenttoarticle.import', 'com_documenttoarticle/import.js', ['version' => $version], ['type' => 'module'], ['core', 'messages']);
?>
<form action="<?php echo Route::_('index.php?option=com_documenttoarticle'); ?>" method="post" enctype="multipart/form-data" id="document-form" class="form-validate main-card p-4">
	<p class="lead"><?php echo Text::_('COM_DOCUMENTTOARTICLE_INTRO'); ?></p>
	<?php echo $this->form->renderField('document'); ?>
	<?php echo $this->form->renderField('catid'); ?>
	<?php echo $this->form->renderField('title'); ?>
	<button type="submit" class="btn btn-primary"><span class="icon-upload" aria-hidden="true"></span> <?php echo Text::_('COM_DOCUMENTTOARTICLE_BUTTON'); ?></button>
	<p class="mt-3 mb-0 fw-bold" id="document-status" role="status" hidden></p>
	<p class="mt-3 mb-0"><?php echo Text::_('COM_DOCUMENTTOARTICLE_AFTER'); ?></p>
	<input type="hidden" name="task" value="import.import">
	<?php echo HTMLHelper::_('form.token'); ?>
</form>
<?php if ($this->unfinished) : ?>
	<div class="main-card p-4 mt-3">
		<h2><?php echo Text::_('COM_DOCUMENTTOARTICLE_UNFINISHED'); ?></h2>
		<ul class="mb-0">
			<?php foreach ($this->unfinished as $article) : ?>
				<li><a href="<?php echo Route::_('index.php?option=com_documenttoarticle&view=repair&id=' . (int) $article->id); ?>"><?php echo $this->escape($article->title); ?></a></li>
			<?php endforeach; ?>
		</ul>
	</div>
<?php endif; ?>
