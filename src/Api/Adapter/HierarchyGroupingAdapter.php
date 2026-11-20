<?php
namespace Hierarchy\Api\Adapter;

use Doctrine\ORM\QueryBuilder;
use Omeka\Api\Adapter\AbstractEntityAdapter;
use Omeka\Api\Request;
use Omeka\Entity\EntityInterface;
use Omeka\Stdlib\ErrorStore;

class HierarchyGroupingAdapter extends AbstractEntityAdapter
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
        'hierarchy' => 'hierarchy',
        'parent_grouping' => 'parent_grouping',
        'item_set' => 'item_set',
    ];

    public function getEntityClass()
    {
        return 'Hierarchy\Entity\HierarchyGrouping';
    }

    public function getResourceName()
    {
        return 'hierarchy_grouping';
    }

    public function getRepresentationClass()
    {
        return 'Hierarchy\Api\Representation\HierarchyGroupingRepresentation';
    }

    public function buildQuery(QueryBuilder $qb, array $query)
    {
        if (isset($query['item_set'])) {
            $qb->andWhere($qb->expr()->eq(
                'omeka_root.item_set',
                $this->createNamedParameter($qb, $query['item_set']))
            );
        }
        if (isset($query['parent_grouping'])) {
            $qb->andWhere($qb->expr()->eq(
                'omeka_root.parent_grouping',
                $this->createNamedParameter($qb, $query['parent_grouping']))
            );
        }
        if (isset($query['label'])) {
            $qb->andWhere($qb->expr()->eq(
                'omeka_root.label',
                $this->createNamedParameter($qb, $query['label']))
            );
        }
        if (isset($query['hierarchy'])) {
            $qb->andWhere($qb->expr()->eq(
                'omeka_root.hierarchy',
                $this->createNamedParameter($qb, $query['hierarchy']))
            );
        }
        if (isset($query['position'])) {
            $qb->andWhere($qb->expr()->eq(
                'omeka_root.position',
                $this->createNamedParameter($qb, $query['position']))
            );
        }
    }

    public function validateEntity(EntityInterface $entity, ErrorStore $errorStore)
    {
        if (!$entity->getHierarchy()) {
            $errorStore->addError('o-module-hierarchy:hierarchy', 'A grouping must belong to a hierarchy.'); // @translate
        }
    }

    /**
     * Delete a grouping along with all of its descendant groupings.
     *
     * parent_grouping has no foreign key, so descendants are not removed by
     * the database and would otherwise point to a missing parent.
     */
    public function deleteEntity(Request $request)
    {
        $entity = parent::deleteEntity($request);
        $repository = $this->getEntityManager()->getRepository($this->getEntityClass());
        $parentIds = [$entity->getId()];
        $visited = [$entity->getId() => true];
        while ($parentIds) {
            $children = $repository->findBy([
                'hierarchy' => $entity->getHierarchy(),
                'parent_grouping' => $parentIds,
            ]);
            $parentIds = [];
            foreach ($children as $child) {
                // Guard against cycles in parent_grouping
                if (isset($visited[$child->getId()])) {
                    continue;
                }
                $visited[$child->getId()] = true;
                $this->authorize($child, Request::DELETE);
                $this->getEntityManager()->remove($child);
                $parentIds[] = $child->getId();
            }
        }
        return $entity;
    }

    public function hydrate(Request $request, EntityInterface $entity,
        ErrorStore $errorStore
    ) {
        if ($key = $this->getHydrateKey($request, 'o:item_set', 'item_set')) {
            // If no itemSet, save to DB as null
            $itemSet = null;
            $itemSetId = $this->getIdFromValue($request->getValue($key));
            if ($itemSetId) {
                $itemSet = $this->getAdapter('item_sets')->findEntity($itemSetId);
            }
            $entity->setItemSet($itemSet);
        }
        if ($key = $this->getHydrateKey($request, 'o-module-hierarchy:parent_grouping', 'parent_grouping')) {
            // Store top-level groupings with a parent of 0, matching the admin
            // UI, whether the parent is sent as null, '' or 0
            $entity->setParentGrouping((int) $this->getIdFromValue($request->getValue($key)));
        }
        if ($key = $this->getHydrateKey($request, 'o-module-hierarchy:label', 'label')) {
            $entity->setLabel($request->getValue($key));
        }
        if ($key = $this->getHydrateKey($request, 'o-module-hierarchy:hierarchy', 'hierarchy')) {
            // If no hierarchy is given, leave it unset so validateEntity()
            // reports the error instead of findEntity() throwing
            $hierarchyId = $this->getIdFromValue($request->getValue($key));
            if ($hierarchyId) {
                $entity->setHierarchy($this->getAdapter('hierarchy')->findEntity($hierarchyId));
            }
        }
        // Use an explicit position if sent; otherwise (re-)order groupings by
        // their order in the input
        static $position = 1;
        if ($key = $this->getHydrateKey($request, 'o-module-hierarchy:position', 'position')) {
            $entity->setPosition($this->getPositionFromValue($request->getValue($key), $position));
        }
    }
}
