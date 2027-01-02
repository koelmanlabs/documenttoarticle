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
use Joomla\CMS\Uri\Uri;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Helper\FileTypes;

/** @var \Koelmanlabs\Component\Documenttoarticle\Administrator\View\Dashboard\HtmlView $this */

$states = [0 => ['JUNPUBLISHED', 'bg-secondary'], 1 => ['JPUBLISHED', 'bg-success'], 2 => ['JARCHIVED', 'bg-info']];
$marks  = ['ok' => ['icon-check text-success', 'OK'], 'warning' => ['icon-exclamation-triangle text-warning', 'WARNING'], 'off' => ['icon-minus-circle text-muted', 'OFF']];
?>
<div class="dta">
<div class="main-card p-4 mb-3" id="document-start">
	<div class="dta-head">
		<img src="<?php echo Uri::root(true); ?>/media/com_documenttoarticle/images/icon.svg" width="56" height="56" alt="">
		<div>
			<p class="dta-title"><?php echo Text::_('COM_DOCUMENTTOARTICLE_DASHBOARD_INTRO'); ?></p>
			<p class="dta-muted"><?php echo Text::_('COM_DOCUMENTTOARTICLE_INTRO'); ?></p>
		</div>
	</div>
	<div class="dta-actions">
		<?php foreach (['new' => 'icon-file-plus', 'existing' => 'icon-pencil-alt', 'update' => 'icon-sync'] as $target => $icon) : ?>
			<a class="dta-action" href="<?php echo Route::_('index.php?option=com_documenttoarticle&view=import&target=' . $target); ?>">
				<span class="dta-icon" aria-hidden="true"><span class="<?php echo $icon; ?>"></span></span>
				<span><strong><?php echo Text::_('COM_DOCUMENTTOARTICLE_TARGET_' . strtoupper($target)); ?></strong>
					<small class="dta-muted"><?php echo Text::_('COM_DOCUMENTTOARTICLE_TARGET_' . strtoupper($target) . '_DESC'); ?></small></span>
			</a>
		<?php endforeach; ?>
	</div>
</div>
<div class="row g-3">
	<div class="col-lg-8">
		<div class="main-card p-4" id="document-recent">
			<h2><?php echo Text::_('COM_DOCUMENTTOARTICLE_RECENT'); ?></h2>
			<?php if ($this->recent) : ?>
				<div class="table-responsive position-relative">
					<table class="table align-middle mb-0">
						<caption class="visually-hidden"><?php echo Text::_('COM_DOCUMENTTOARTICLE_RECENT'); ?></caption>
						<thead>
							<tr>
								<th scope="col"><?php echo Text::_('JGLOBAL_TITLE'); ?></th>
								<th scope="col" class="d-none d-md-table-cell"><?php echo Text::_('COM_DOCUMENTTOARTICLE_RECENT_TYPE'); ?></th>
								<th scope="col"><?php echo Text::_('JSTATUS'); ?></th>
								<th scope="col" class="d-none d-md-table-cell"><?php echo Text::_('JDATE'); ?></th>
								<th scope="col"><span class="visually-hidden"><?php echo Text::_('COM_DOCUMENTTOARTICLE_RECENT_UPDATE'); ?></span></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ($this->recent as $article) : ?>
								<?php [$state, $colour] = $states[(int) $article->state] ?? $states[0]; ?>
								<tr>
									<th scope="row" style="min-width: 7rem;"><a href="<?php echo Route::_('index.php?option=com_content&task=article.edit&id=' . (int) $article->id); ?>"><?php echo $this->escape($article->title); ?></a></th>
									<td class="d-none d-md-table-cell"><span title="<?php echo $this->escape(FileTypes::name($article->type)); ?>">.<?php echo $this->escape($article->type); ?></span></td>
									<td><span class="badge <?php echo $colour; ?>"><?php echo Text::_($state); ?></span></td>
									<td class="text-nowrap d-none d-md-table-cell"><?php echo HTMLHelper::_('date', $article->created, Text::_('DATE_FORMAT_LC4')); ?></td>
									<td class="text-end"><a class="btn btn-sm btn-outline-primary text-nowrap" href="<?php echo Route::_('index.php?option=com_documenttoarticle&view=import&target=update&article=' . (int) $article->id); ?>" title="<?php echo Text::_('COM_DOCUMENTTOARTICLE_RECENT_UPDATE'); ?>" aria-label="<?php echo Text::_('COM_DOCUMENTTOARTICLE_BUTTON_UPDATE') . ': ' . $this->escape($article->title); ?>"><span class="icon-sync" aria-hidden="true"></span><span class="d-none d-xxl-inline"> <?php echo Text::_('COM_DOCUMENTTOARTICLE_BUTTON_UPDATE'); ?></span></a></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php else : ?>
				<p class="dta-empty dta-muted mb-0"><?php echo Text::_('COM_DOCUMENTTOARTICLE_RECENT_NONE'); ?></p>
			<?php endif; ?>
		</div>
		<?php if ($this->unfinished) : ?>
			<div class="main-card p-4 mt-3" id="document-unfinished">
				<h2><?php echo Text::_('COM_DOCUMENTTOARTICLE_UNFINISHED'); ?></h2>
				<p><?php echo Text::_('COM_DOCUMENTTOARTICLE_UNFINISHED_DESC'); ?></p>
				<ul class="mb-0">
					<?php foreach ($this->unfinished as $article) : ?>
						<li><a href="<?php echo Route::_('index.php?option=com_documenttoarticle&view=repair&id=' . (int) $article->id); ?>"><?php echo $this->escape($article->title); ?></a></li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>
	</div>
	<div class="col-lg-4">
		<?php if ($this->checks) : ?>
			<div class="main-card p-4 mb-3" id="document-checks">
				<h2><?php echo Text::_('COM_DOCUMENTTOARTICLE_CHECKS'); ?></h2>
				<ul class="dta-checks">
					<?php foreach ($this->checks as $check) : ?>
						<li>
							<span class="<?php echo $marks[$check['state']][0]; ?> mt-1" aria-hidden="true"></span>
							<div><span class="visually-hidden"><?php echo Text::_('COM_DOCUMENTTOARTICLE_MARK_' . $marks[$check['state']][1]); ?></span> <strong><?php echo $check['name']; ?></strong><small class="dta-muted"><?php echo $this->escape($check['text']); ?></small></div>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>
		<div class="main-card p-4" id="document-help">
			<h2><?php echo Text::_('COM_DOCUMENTTOARTICLE_HELP'); ?></h2>
			<ul class="mb-0">
				<?php foreach (['HELP_MANUAL' => $this->manual, 'HELP_QUESTIONS' => $this->questions, 'HELP_REPORT' => 'https://github.com/koelmanlabs/documenttoarticle/issues'] as $text => $address) : ?>
					<li><a href="<?php echo $address; ?>" target="_blank" rel="noopener noreferrer"><?php echo Text::_('COM_DOCUMENTTOARTICLE_' . $text); ?></a></li>
				<?php endforeach; ?>
			</ul>
			<?php if ($this->version !== '') : ?>
				<p class="mt-3 mb-0 small dta-muted"><?php echo Text::sprintf('COM_DOCUMENTTOARTICLE_VERSION', $this->escape($this->version)); ?></p>
			<?php endif; ?>
		</div>
	</div>
</div>
</div>
