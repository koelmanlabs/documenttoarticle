<?php

/**
 * @package    Document To Article
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace Koelmanlabs\Plugin\Documenttoarticle\Ocr\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Plugin\CMSPlugin;

/**
 * Lets Document To Article recognise the text in scans. All the work is done in the browser, by media/js/ocr.js, which the
 * component loads when this plugin is enabled.
 */
final class Ocr extends CMSPlugin
{
}
