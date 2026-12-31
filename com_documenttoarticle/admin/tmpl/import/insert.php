<?php

/**
 * @package    Document To Article
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var \Koelmanlabs\Component\Documenttoarticle\Administrator\View\Import\HtmlView $this */

// The window that the button below the editor opens. The script turns the button on.
$this->useScript('insert');
?>
<form action="<?php echo Route::_('index.php?option=com_documenttoarticle&format=json'); ?>" method="post" enctype="multipart/form-data" id="document-form" class="form-validate p-4">
	<p><?php echo Text::_('COM_DOCUMENTTOARTICLE_INSERT_INTRO'); ?></p>
	<?php echo $this->form->renderField('document'); ?>
	<button type="submit" class="btn btn-primary" disabled><span class="icon-upload" aria-hidden="true"></span> <?php echo Text::_('COM_DOCUMENTTOARTICLE_INSERT_BUTTON'); ?></button>
	<p class="mt-3 mb-0 fw-bold" id="document-status" role="status" hidden></p>
	<input type="hidden" name="task" value="import.insert">
	<?php echo HTMLHelper::_('form.token'); ?>
</form>
