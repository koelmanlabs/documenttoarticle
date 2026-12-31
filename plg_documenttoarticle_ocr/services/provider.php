<?php

\defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Koelmanlabs\Plugin\Documenttoarticle\Ocr\Extension\Ocr;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(PluginInterface::class, static fn (): PluginInterface => new Ocr((array) PluginHelper::getPlugin('documenttoarticle', 'ocr')));
    }
};
