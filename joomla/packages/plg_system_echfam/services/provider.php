<?php
defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;
use Heklaterriol\Plugin\System\Echfam\Extension\Echfam;

return new class () implements ServiceProviderInterface {
    public function register(Container $container)
    {
        $container->set(PluginInterface::class, function (Container $container) {
            $plugin = new Echfam((array) PluginHelper::getPlugin('system', 'echfam'));
            $plugin->setApplication(Factory::getApplication());
            if (method_exists($plugin, 'setDispatcher') && !$plugin instanceof \Joomla\CMS\Plugin\CMSPlugin) {
                $plugin->setDispatcher($container->get(DispatcherInterface::class));
            }
            return $plugin;
        });
    }
};
