<?php

/**
 * @package    Document To Article
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later; see https://www.gnu.org/licenses/gpl-3.0.html
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;
use Koelmanlabs\Plugin\EditorsXtd\Documenttoarticle\Extension\Documenttoarticle;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(PluginInterface::class, static function (Container $container): PluginInterface {
            // Joomla 5.0 cannot do without the dispatcher.
            $plugin = new Documenttoarticle($container->get(DispatcherInterface::class), (array) PluginHelper::getPlugin('editors-xtd', 'documenttoarticle'));
            $plugin->setApplication(Factory::getApplication());

            return $plugin;
        });
    }
};
