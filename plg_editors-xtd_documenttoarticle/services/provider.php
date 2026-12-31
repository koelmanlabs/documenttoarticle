<?php

\defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Koelmanlabs\Plugin\EditorsXtd\Documenttoarticle\Extension\Documenttoarticle;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(PluginInterface::class, static function (): PluginInterface {
            $plugin = new Documenttoarticle((array) PluginHelper::getPlugin('editors-xtd', 'documenttoarticle'));
            $plugin->setApplication(Factory::getApplication());

            return $plugin;
        });
    }
};
