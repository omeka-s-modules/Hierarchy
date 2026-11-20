<?php
namespace Hierarchy\Service\Controller;

use Interop\Container\ContainerInterface;
use Laminas\ServiceManager\Factory\FactoryInterface;
use Hierarchy\Service\HierarchyBuilder\HierarchyBuilder;
use Hierarchy\Service\HierarchyUpdater\HierarchyUpdater;

class IndexControllerFactory implements FactoryInterface
{
    public function __invoke(ContainerInterface $container, $requestedName, ?array $options = null)
    {
        return new \Hierarchy\Controller\IndexController(
            $container->get(HierarchyUpdater::class),
            $container->get(HierarchyBuilder::class)
        );
    }
}
