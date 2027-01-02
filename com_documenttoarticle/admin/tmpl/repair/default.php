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
use Koelmanlabs\Component\Documenttoarticle\Administrator\Helper\Assets;

/** @var \Koelmanlabs\Component\Documenttoarticle\Administrator\View\Repair\HtmlView $this */

$edit   = Route::_('index.php?option=com_content&task=article.edit&id=' . (int) $this->article->id);
$colors = ['missing' => 'bg-danger', 'broken' => 'bg-danger', 'remote' => 'bg-warning text-dark'];

Text::script('COM_DOCUMENTTOARTICLE_REMOTE_WORKS');
Text::script('COM_DOCUMENTTOARTICLE_REMOTE_FAILS');
$manager = $this->getDocument()->getWebAssetManager();
$manager->useScript('core')->useScript('messages')->useScript('keepalive')->addInlineScript(
    // The browser looks whether an image loads, so that the server never has to visit an address from a document.
    <<<'JS'
    document.addEventListener('DOMContentLoaded', () => {
      document.querySelectorAll('img[data-check]').forEach((image) => {
        const show = (works) => {
          const status = image.closest('tr').querySelector('[data-status]');
          status.textContent = Joomla.Text._(works ? 'COM_DOCUMENTTOARTICLE_REMOTE_WORKS' : 'COM_DOCUMENTTOARTICLE_REMOTE_FAILS');
          status.classList.add(works ? 'text-success' : 'text-danger');
          image.hidden = !works;
        };
        image.addEventListener('load', () => show(true));
        image.addEventListener('error', () => show(false));
        image.src = image.dataset.check;
      });
    });
    JS
);
Assets::style($manager);
Assets::script($manager, 'drop');
?>
<div class="main-card p-4 dta">
	<h2><?php echo $this->escape($this->article->title); ?></h2>
	<?php if (!$this->images) : ?>
		<p><?php echo Text::_('COM_DOCUMENTTOARTICLE_REPAIR_DONE'); ?></p>
		<a class="btn btn-primary" href="<?php echo $edit; ?>"><?php echo Text::_('COM_DOCUMENTTOARTICLE_TO_ARTICLE'); ?></a>
	<?php else : ?>
		<form action="<?php echo Route::_('index.php?option=com_documenttoarticle'); ?>" method="post" enctype="multipart/form-data">
			<p><?php echo Text::_('COM_DOCUMENTTOARTICLE_REPAIR_INTRO'); ?></p>
			<div class="mb-4">
				<label class="form-label fw-bold" for="files"><?php echo Text::_('COM_DOCUMENTTOARTICLE_REPAIR_MANY'); ?></label>
				<div class="dta-drop" data-drop>
					<div data-drop-hint>
						<span class="dta-icon" aria-hidden="true"><span class="icon-images"></span></span>
						<strong><?php echo Text::_('COM_DOCUMENTTOARTICLE_DROP_IMAGES'); ?></strong>
					</div>
					<ul></ul>
					<input class="form-control" type="file" id="files" name="files[]" accept="image/jpeg,image/png,image/gif,image/webp" multiple>
				</div>
				<div class="form-text"><?php echo Text::sprintf('COM_DOCUMENTTOARTICLE_REPAIR_MANY_DESC', max(1, (int) ini_get('max_file_uploads'))); ?></div>
			</div>
			<table class="table" id="document-images">
				<caption class="visually-hidden"><?php echo Text::_('COM_DOCUMENTTOARTICLE_REPAIR'); ?></caption>
				<thead>
					<tr>
						<th scope="col"><?php echo Text::_('COM_DOCUMENTTOARTICLE_REPAIR_IMAGE'); ?></th>
						<th scope="col"><?php echo Text::_('COM_DOCUMENTTOARTICLE_REPAIR_FOUND'); ?></th>
						<th scope="col"><?php echo Text::_('COM_DOCUMENTTOARTICLE_REPAIR_REPLACE'); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($this->images as $key => $image) : ?>
						<tr>
							<th scope="row" class="text-break">
								<?php echo $this->escape($image['name']); ?>
								<?php if ($image['type'] === 'remote') : ?>
									<div class="small fw-normal"><?php echo $this->escape($image['address']); ?></div>
									<img data-check="<?php echo $this->escape($image['address']); ?>" alt="" referrerpolicy="no-referrer" style="max-width: 12rem; max-height: 8rem;">
								<?php endif; ?>
							</th>
							<td>
								<span class="badge <?php echo $colors[$image['type']]; ?>"><?php echo Text::_('COM_DOCUMENTTOARTICLE_FOUND_' . strtoupper($image['type'])); ?></span>
								<div class="small"><?php echo Text::_('COM_DOCUMENTTOARTICLE_FOUND_' . strtoupper($image['type']) . '_DESC'); ?></div>
								<?php if ($image['type'] === 'remote') : ?>
									<div class="small fw-bold" data-status></div>
								<?php endif; ?>
							</td>
							<td>
								<input class="form-control" type="file" name="replace[<?php echo $key; ?>]" accept="image/jpeg,image/png,image/gif,image/webp"
									aria-label="<?php echo $this->escape(Text::sprintf('COM_DOCUMENTTOARTICLE_REPAIR_FILE_FOR', $image['name'])); ?>">
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<button type="submit" class="btn btn-primary"><span class="icon-upload" aria-hidden="true"></span> <?php echo Text::_('COM_DOCUMENTTOARTICLE_REPAIR_BUTTON'); ?></button>
			<a class="btn btn-outline-primary" href="<?php echo $edit; ?>"><?php echo Text::_('COM_DOCUMENTTOARTICLE_TO_ARTICLE'); ?></a>
			<input type="hidden" name="task" value="repair.save">
			<input type="hidden" name="id" value="<?php echo (int) $this->article->id; ?>">
			<?php echo HTMLHelper::_('form.token'); ?>
		</form>
	<?php endif; ?>
</div>
