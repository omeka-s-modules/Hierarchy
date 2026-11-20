<?php
namespace Hierarchy\Service\HierarchyBuilder;

use Doctrine\DBAL\Connection;
use Omeka\Api\Manager as ApiManager;

/**
 * Build a hierarchy from item set to item set links in relational metadata.
 */
class HierarchyBuilder
{
    /** @var ApiManager */
    protected $api;

    /** @var Connection */
    protected $connection;

    public function __construct(ApiManager $api, Connection $connection)
    {
        $this->api = $api;
        $this->connection = $connection;
    }

    /**
     * Create a new hierarchy from relational properties.
     *
     * @param array $relationalProperties Map of property term => 'parent'|'child'
     * @param string $label Label of the new hierarchy
     * @return array|null ['hierarchy' => representation, 'groupings' => count],
     *     or null if no item sets are linked by the given properties
     */
    public function build(array $relationalProperties, $label)
    {
        $directions = $this->getPropertyDirections($relationalProperties);
        if (!$directions) {
            return null;
        }

        // Map parent item set ID => [child item set ID => true]
        $children = [];
        $hasParent = [];
        $links = $this->connection->executeQuery(
            'SELECT v.resource_id, v.value_resource_id, v.property_id
            FROM value v
            INNER JOIN item_set subject ON subject.id = v.resource_id
            INNER JOIN item_set object ON object.id = v.value_resource_id
            WHERE v.property_id IN (?) AND v.resource_id != v.value_resource_id',
            [array_keys($directions)],
            [Connection::PARAM_INT_ARRAY]
        )->fetchAllAssociative();
        foreach ($links as $link) {
            if ($directions[$link['property_id']] === 'parent') {
                $parentId = (int) $link['value_resource_id'];
                $childId = (int) $link['resource_id'];
            } else {
                $parentId = (int) $link['resource_id'];
                $childId = (int) $link['value_resource_id'];
            }
            $children[$parentId][$childId] = true;
            $hasParent[$childId] = true;
            $children[$childId] ??= [];
        }
        if (!$children) {
            return null;
        }

        $titles = $this->getTitles(array_keys($children));
        $roots = $this->sortByTitle(array_keys(array_diff_key($children, $hasParent)), $titles);
        if (!$roots) {
            // Every linked item set is part of a cycle; there is no top level.
            return null;
        }

        $this->connection->beginTransaction();
        try {
            $hierarchy = $this->api->create('hierarchy', ['label' => $label])->getContent();
            // Place the new hierarchy after existing ones.
            $this->connection->executeStatement(
                'UPDATE hierarchy SET position = (SELECT p FROM (SELECT COALESCE(MAX(position), 0) + 1 AS p FROM hierarchy) h) WHERE id = ?',
                [$hierarchy->id()]
            );

            $count = 0;
            $createGroupings = function (array $itemSetIds, $parentGroupingId, array $ancestors) use (&$createGroupings, &$count, $children, $titles, $hierarchy) {
                foreach ($itemSetIds as $itemSetId) {
                    // Break cycles (A isPartOf B isPartOf A).
                    if (isset($ancestors[$itemSetId])) {
                        continue;
                    }
                    $grouping = $this->api->create('hierarchy_grouping', [
                        'hierarchy' => $hierarchy->id(),
                        'item_set' => $itemSetId,
                        'parent_grouping' => $parentGroupingId,
                        'label' => null,
                    ])->getContent();
                    $count++;
                    if ($children[$itemSetId]) {
                        $createGroupings(
                            $this->sortByTitle(array_keys($children[$itemSetId]), $titles),
                            $grouping->id(),
                            $ancestors + [$itemSetId => true]
                        );
                    }
                }
            };
            $createGroupings($roots, null, []);

            $this->connection->commit();
        } catch (\Exception $e) {
            $this->connection->rollBack();
            throw $e;
        }

        return ['hierarchy' => $hierarchy, 'groupings' => $count];
    }

    /**
     * Resolve property terms to IDs, skipping terms that don't exist.
     *
     * @return array Map of property ID => 'parent'|'child'
     */
    protected function getPropertyDirections(array $relationalProperties)
    {
        $directions = [];
        foreach ($relationalProperties as $term => $direction) {
            if (!in_array($direction, ['parent', 'child'], true)) {
                continue;
            }
            $properties = $this->api->search('properties', ['term' => $term, 'limit' => 1])->getContent();
            if ($properties) {
                $directions[$properties[0]->id()] = $direction;
            }
        }
        return $directions;
    }

    protected function getTitles(array $itemSetIds)
    {
        return $this->connection->executeQuery(
            'SELECT id, title FROM resource WHERE id IN (?)',
            [$itemSetIds],
            [Connection::PARAM_INT_ARRAY]
        )->fetchAllKeyValue();
    }

    /**
     * Sort item set IDs by title, untitled last.
     */
    protected function sortByTitle(array $itemSetIds, array $titles)
    {
        usort($itemSetIds, function ($a, $b) use ($titles) {
            $titleA = $titles[$a] ?? null;
            $titleB = $titles[$b] ?? null;
            if ($titleA === null || $titleB === null) {
                return ($titleA === null) <=> ($titleB === null) ?: $a <=> $b;
            }
            return strnatcasecmp($titleA, $titleB) ?: $a <=> $b;
        });
        return $itemSetIds;
    }
}
