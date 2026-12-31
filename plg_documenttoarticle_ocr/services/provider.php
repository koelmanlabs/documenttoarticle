<?php

/**
 * @package    Document To Article
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;
use Koelmanlabs\Plugin\Documenttoarticle\Ocr\Extension\Ocr;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        // Joomla 5.0 cannot do without the dispatcher.
        $container->set(PluginInterface::class, static fn (Container $container): PluginInterface => new Ocr(
            $container->get(DispatcherInterface::class),
            (array) PluginHelper::getPlugin('documenttoarticle', 'ocr')
        ));
    }
};
