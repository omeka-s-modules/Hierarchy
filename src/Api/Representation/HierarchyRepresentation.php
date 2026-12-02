<?php
namespace Hierarchy\Api\Representation;

use Doctrine\ORM\EntityNotFoundException;
use Omeka\Api\Representation\AbstractEntityRepresentation;

class HierarchyRepresentation extends AbstractEntityRepresentation
{
    public function getJsonLdType()
    {
        return 'o-module-hierarchy:Hierarchy';
    }

    public function getJsonLd()
    {
        return [
            'o-module-hierarchy:label' => $this->getLabel(),
            'o-module-hierarchy:position' => $this->getPosition(),
        ];
    }

    public function getLabel()
    {
        return $this->resource->getLabel();
    }

    public function getPosition()
    {
        return $this->resource->getPosition();
    }

    /**
     * Get the item set this hierarchy was built from, or null if it was not
     * built from metadata or the current user cannot view the item set.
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
}
