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

$chosen  = $this->form->getValue('target') ?: 'new';
$targets = ['new' => 'icon-file-plus', 'existing' => 'icon-pencil-alt', 'update' => 'icon-sync'];
$after   = ['new' => 'AFTER', 'existing' => 'AFTER_EXISTING', 'update' => 'AFTER_UPDATE'];
// Shows something only with one of the three choices.
$only    = static fn (string $target): string => 'data-showon=\'[{"field":"jform[target]","values":["' . $target . '"],"sign":"=","op":""}]\'';
?>
<form action="<?php echo Route::_('index.php?option=com_documenttoarticle'); ?>" method="post" enctype="multipart/form-data" id="document-form" class="form-validate main-card p-4 dta">
	<div class="dta-form">
		<fieldset class="dta-actions">
			<legend class="visually-hidden"><?php echo Text::_('COM_DOCUMENTTOARTICLE_FIELD_TARGET'); ?></legend>
			<?php foreach (array_keys($targets) as $index => $target) : ?>
				<div>
					<input class="visually-hidden" type="radio" name="jform[target]" id="jform_target<?php echo $index; ?>" value="<?php echo $target; ?>"<?php echo $target === $chosen ? ' checked' : ''; ?>>
					<label class="dta-action" for="jform_target<?php echo $index; ?>">
						<span class="dta-icon" aria-hidden="true"><span class="<?php echo $targets[$target]; ?>"></span></span>
						<span><strong><?php echo Text::_('COM_DOCUMENTTOARTICLE_TARGET_' . strtoupper($target)); ?></strong>
							<small class="dta-muted"><?php echo Text::_('COM_DOCUMENTTOARTICLE_TARGET_' . strtoupper($target) . '_DESC'); ?></small></span>
					</label>
				</div>
			<?php endforeach; ?>
		</fieldset>
		<?php require __DIR__ . '/drop.php'; ?>
		<div class="dta-fields">
			<?php foreach (['catid', 'title', 'article', 'position'] as $name) : ?>
				<?php echo $this->form->renderField($name); ?>
			<?php endforeach; ?>
		</div>
		<?php foreach ($after as $target => $text) : ?>
			<p class="dta-note" <?php echo $only($target); ?>><span class="icon-info-circle" aria-hidden="true"></span>
				<span><?php echo Text::_('COM_DOCUMENTTOARTICLE_' . $text); ?><?php echo $target === 'existing' && $this->hasButton ? ' ' . Text::_('COM_DOCUMENTTOARTICLE_INSERT_ELSEWHERE') : ''; ?></span></p>
		<?php endforeach; ?>
		<button type="submit" class="btn btn-primary btn-lg">
			<?php foreach ($targets as $target => $icon) : ?>
				<span <?php echo $only($target); ?>><span class="<?php echo $icon; ?>" aria-hidden="true"></span> <?php echo Text::_('COM_DOCUMENTTOARTICLE_BUTTON_' . strtoupper($target)); ?></span>
			<?php endforeach; ?>
		</button>
		<button type="button" class="btn btn-outline-primary btn-lg" id="document-stop" hidden><?php echo Text::_('COM_DOCUMENTTOARTICLE_MANY_STOP'); ?></button>
		<p class="mt-3 mb-0 fw-bold" id="document-status" role="status" hidden></p>
		<progress class="dta-progress" id="document-progress" aria-labelledby="document-status" hidden></progress>
		<ol class="list-group mt-3" id="document-list" hidden></ol>
	</div>
	<input type="hidden" name="task" value="import.import">
	<?php echo HTMLHelper::_('form.token'); ?>
</form>
