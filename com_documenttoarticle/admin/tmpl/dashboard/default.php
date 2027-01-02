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
<div class="main-card p-4 mb-3 d-flex flex-wrap align-items-center gap-3" id="document-start">
	<img src="<?php echo Uri::root(true); ?>/media/com_documenttoarticle/images/icon.svg" width="64" height="64" alt="">
	<p class="lead mb-0 flex-grow-1" style="flex-basis: 16rem;"><?php echo Text::_('COM_DOCUMENTTOARTICLE_DASHBOARD_INTRO'); ?></p>
	<div class="d-flex flex-wrap gap-2">
		<a class="btn btn-primary btn-lg" href="<?php echo Route::_('index.php?option=com_documenttoarticle&view=import&target=new'); ?>"><span class="icon-file-plus" aria-hidden="true"></span> <?php echo Text::_('COM_DOCUMENTTOARTICLE_TARGET_NEW'); ?></a>
		<a class="btn btn-secondary btn-lg" href="<?php echo Route::_('index.php?option=com_documenttoarticle&view=import&target=existing'); ?>"><span class="icon-pencil-alt" aria-hidden="true"></span> <?php echo Text::_('COM_DOCUMENTTOARTICLE_TARGET_EXISTING'); ?></a>
		<a class="btn btn-secondary btn-lg" href="<?php echo Route::_('index.php?option=com_documenttoarticle&view=import&target=update'); ?>"><span class="icon-sync" aria-hidden="true"></span> <?php echo Text::_('COM_DOCUMENTTOARTICLE_TARGET_UPDATE'); ?></a>
	</div>
</div>
<div class="row g-3">
	<div class="col-lg-8">
		<div class="main-card p-4" id="document-recent">
			<h2><?php echo Text::_('COM_DOCUMENTTOARTICLE_RECENT'); ?></h2>
			<?php if ($this->recent) : ?>
				<div class="table-responsive">
					<table class="table table-sm mb-0">
						<caption class="visually-hidden"><?php echo Text::_('COM_DOCUMENTTOARTICLE_RECENT'); ?></caption>
						<thead>
							<tr>
								<th scope="col"><?php echo Text::_('JGLOBAL_TITLE'); ?></th>
								<th scope="col"><?php echo Text::_('COM_DOCUMENTTOARTICLE_RECENT_TYPE'); ?></th>
								<th scope="col"><?php echo Text::_('JSTATUS'); ?></th>
								<th scope="col" class="d-none d-xxl-table-cell"><?php echo Text::_('JAUTHOR'); ?></th>
								<th scope="col"><?php echo Text::_('JDATE'); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ($this->recent as $article) : ?>
								<?php [$state, $colour] = $states[(int) $article->state] ?? $states[0]; ?>
								<tr>
									<th scope="row" style="min-width: 9rem;"><a href="<?php echo Route::_('index.php?option=com_content&task=article.edit&id=' . (int) $article->id); ?>"><?php echo $this->escape($article->title); ?></a>
										<a class="d-block small fw-normal" href="<?php echo Route::_('index.php?option=com_documenttoarticle&view=import&target=update&article=' . (int) $article->id); ?>"><?php echo Text::_('COM_DOCUMENTTOARTICLE_RECENT_UPDATE'); ?><span class="visually-hidden">: <?php echo $this->escape($article->title); ?></span></a></th>
									<td><?php echo $this->escape(FileTypes::name($article->type)); ?></td>
									<td><span class="badge <?php echo $colour; ?>"><?php echo Text::_($state); ?></span></td>
									<td class="d-none d-xxl-table-cell"><?php echo $this->escape((string) $article->author); ?></td>
									<td class="text-nowrap"><?php echo HTMLHelper::_('date', $article->created, Text::_('DATE_FORMAT_LC4')); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php else : ?>
				<p class="mb-0"><?php echo Text::_('COM_DOCUMENTTOARTICLE_RECENT_NONE'); ?></p>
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
				<ul class="list-unstyled mb-0">
					<?php foreach ($this->checks as $check) : ?>
						<li class="d-flex gap-2 mb-3">
							<span class="<?php echo $marks[$check['state']][0]; ?> mt-1" aria-hidden="true"></span>
							<div><span class="visually-hidden"><?php echo Text::_('COM_DOCUMENTTOARTICLE_MARK_' . $marks[$check['state']][1]); ?></span> <strong><?php echo $check['name']; ?></strong><br><?php echo $this->escape($check['text']); ?></div>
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
				<p class="mt-3 mb-0 text-muted"><?php echo Text::sprintf('COM_DOCUMENTTOARTICLE_VERSION', $this->escape($this->version)); ?></p>
			<?php endif; ?>
		</div>
	</div>
</div>
