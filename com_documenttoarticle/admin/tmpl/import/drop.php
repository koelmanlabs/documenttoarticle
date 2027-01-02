<?php

/**
 * @package    DocumentToArticle
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Koelmanlabs\Component\Documenttoarticle\Administrator\Helper\FileTypes;

/** @var \Koelmanlabs\Component\Documenttoarticle\Administrator\View\Import\HtmlView $this */
?>
<?php echo $this->form->getLabel('document'); ?>
<div class="dta-drop mt-1" data-drop>
	<div data-drop-hint>
		<span class="dta-icon" aria-hidden="true"><span class="icon-upload"></span></span>
		<strong><?php echo Text::_('COM_DOCUMENTTOARTICLE_DROP'); ?></strong>
		<p id="document-many" class="mb-1" hidden><?php echo Text::_('COM_DOCUMENTTOARTICLE_MANY_DESC'); ?></p>
	</div>
	<ul></ul>
	<?php echo $this->form->getInput('document'); ?>
</div>
<ul class="dta-types" aria-label="<?php echo Text::_('COM_DOCUMENTTOARTICLE_CHECK_TYPES'); ?>">
	<?php foreach (FileTypes::names() ?: [FileTypes::describe()] as $name) : ?>
		<li><?php echo $this->escape($name); ?></li>
	<?php endforeach; ?>
</ul>
