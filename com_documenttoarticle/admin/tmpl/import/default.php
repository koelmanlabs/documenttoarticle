<?php

/**
 * @package    DocumentToArticle
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var \Koelmanlabs\Component\Documenttoarticle\Administrator\View\Import\HtmlView $this */

$this->useScript('import');
?>
<form action="<?php echo Route::_('index.php?option=com_documenttoarticle'); ?>" method="post" enctype="multipart/form-data" id="document-form" class="form-validate main-card p-4">
	<p class="lead"><?php echo Text::_('COM_DOCUMENTTOARTICLE_INTRO'); ?></p>
	<?php echo $this->form->renderField('document'); ?>
	<?php foreach (['target', 'catid', 'title', 'article', 'position'] as $name) : ?>
		<?php echo $this->form->renderField($name); ?>
	<?php endforeach; ?>
	<button type="submit" class="btn btn-primary"><span class="icon-upload" aria-hidden="true"></span> <?php echo Text::_('COM_DOCUMENTTOARTICLE_BUTTON'); ?></button>
	<p class="mt-3 mb-0 fw-bold" id="document-status" role="status" hidden></p>
	<p class="mt-3 mb-0" data-showon='[{"field":"jform[target]","values":["new"],"sign":"=","op":""}]'><?php echo Text::_('COM_DOCUMENTTOARTICLE_AFTER'); ?></p>
	<p class="mt-3 mb-0" data-showon='[{"field":"jform[target]","values":["existing"],"sign":"=","op":""}]'><?php echo Text::_('COM_DOCUMENTTOARTICLE_AFTER_EXISTING'); ?><?php echo $this->hasButton ? ' ' . Text::_('COM_DOCUMENTTOARTICLE_INSERT_ELSEWHERE') : ''; ?></p>
	<input type="hidden" name="task" value="import.import">
	<?php echo HTMLHelper::_('form.token'); ?>
</form>
