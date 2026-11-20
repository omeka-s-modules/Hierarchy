<?php
namespace Hierarchy\Api\Representation;

use Doctrine\ORM\EntityNotFoundException;
use Omeka\Api\Representation\AbstractEntityRepresentation;

class HierarchyGroupingRepresentation extends AbstractEntityRepresentation
{
    public function getJsonLdType()
    {
        return 'o-module-hierarchy:HierarchyGrouping';
    }

    public function getJsonLd()
    {
        $itemSet = $this->getItemSet();
        return [
            'o-module-hierarchy:parent_grouping' => $this->getParentGrouping(),
            'o-module-hierarchy:label' => $this->getLabel(),
            'o:item_set' => $itemSet ? $itemSet->getReference() : null,
            'o-module-hierarchy:hierarchy' => $this->getAdapter('hierarchy')->getRepresentation($this->resource->getHierarchy()),
            'o-module-hierarchy:position' => $this->getPosition(),
        ];
    }

    public function getParentGrouping()
    {
        return $this->resource->getParentGrouping();
    }

    public function getLabel()
    {
        return $this->resource->getLabel();
    }

    /**
     * Get the grouping's item set, or null if there is none or the current
     * user cannot view it (e.g. a private item set read anonymously).
     */
    public function getItemSet()
    {
        $itemSet = $this->resource->getItemSet();
        if (!$itemSet) {
            return null;
        }
        try {
            // Force-load the proxy so visibility filtering is applied here.
            $itemSet->getTitle();
        } catch (EntityNotFoundException $e) {
            return null;
        }
        return $this->getAdapter('item_sets')->getRepresentation($itemSet);
    }

    // Returns the raw Hierarchy entity — used internally by view helpers for
    // identity comparison and direct API queries.
    public function getHierarchy()
    {
        return $this->resource->getHierarchy();
    }

    public function getPosition()
    {
        return $this->resource->getPosition();
    }
}
