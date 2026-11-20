<?php
namespace Hierarchy\Api\Adapter;

use Doctrine\ORM\QueryBuilder;
use Omeka\Api\Adapter\AbstractEntityAdapter;
use Omeka\Api\Request;
use Omeka\Entity\EntityInterface;
use Omeka\Stdlib\ErrorStore;

class HierarchyAdapter extends AbstractEntityAdapter
{
    use RequestValueTrait;

    protected $sortFields = [
        'id' => 'id',
        'label' => 'label',
        'position' => 'position',
    ];

    protected $scalarFields = [
        'id' => 'id',
        'label' => 'label',
        'position' => 'position',
    ];

    public function getEntityClass()
    {
        return 'Hierarchy\Entity\Hierarchy';
    }

    public function getResourceName()
    {
        return 'hierarchy';
    }

    public function getRepresentationClass()
    {
        return 'Hierarchy\Api\Representation\HierarchyRepresentation';
    }

    public function buildQuery(QueryBuilder $qb, array $query)
    {
        if (isset($query['label'])) {
            $qb->andWhere($qb->expr()->eq(
                'omeka_root.label',
                $this->createNamedParameter($qb, $query['label']))
            );
        }
    }

    public function hydrate(Request $request, EntityInterface $entity,
        ErrorStore $errorStore
    ) {
        if ($key = $this->getHydrateKey($request, 'o-module-hierarchy:label', 'label')) {
            $entity->setLabel($request->getValue($key));
        }
        // Use an explicit position if sent; otherwise (re-)order hierarchies
        // by their order in the input
        static $position = 1;
        if ($key = $this->getHydrateKey($request, 'o-module-hierarchy:position', 'position')) {
            $entity->setPosition($this->getPositionFromValue($request->getValue($key), $position));
        }
    }
}
