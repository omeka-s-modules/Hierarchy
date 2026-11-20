<?php
namespace Hierarchy\Service\HierarchyBuilder;

use Interop\Container\ContainerInterface;
use Laminas\ServiceManager\Factory\FactoryInterface;

class HierarchyBuilderFactory implements FactoryInterface
{
    public function __invoke(ContainerInterface $container, $requestedName, ?array $options = null)
    {
        return new HierarchyBuilder(
            $container->get('Omeka\ApiManager'),
            $container->get('Omeka\Connection')
        );
    }
}
