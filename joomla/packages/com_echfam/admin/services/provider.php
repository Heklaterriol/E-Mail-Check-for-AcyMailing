<?php
defined('_JEXEC') or die;

use Joomla\CMS\Dispatcher\ComponentDispatcherFactoryInterface;
use Joomla\CMS\Extension\ComponentInterface;
use Joomla\CMS\Extension\Service\Provider\ComponentDispatcherFactory;
use Joomla\CMS\Extension\Service\Provider\MVCFactory;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Heklaterriol\Component\Echfam\Administrator\Extension\EchfamComponent;

return new class () implements ServiceProviderInterface {
    public function register(Container $container)
    {
        $container->registerServiceProvider(new MVCFactory('\\Heklaterriol\\Component\\Echfam'));
        $container->registerServiceProvider(new ComponentDispatcherFactory('\\Heklaterriol\\Component\\Echfam'));
        $container->set(ComponentInterface::class, function (Container $c) {
            $component = new EchfamComponent($c->get(ComponentDispatcherFactoryInterface::class));
            $component->setMVCFactory($c->get(MVCFactoryInterface::class));
            return $component;
        });
    }
};
