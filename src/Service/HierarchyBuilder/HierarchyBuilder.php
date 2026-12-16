<?php
namespace Hierarchy\Service\HierarchyBuilder;

use Doctrine\DBAL\Connection;
use Hierarchy\Api\Representation\HierarchyRepresentation;
use Omeka\Api\Manager as ApiManager;

/**
 * Build hierarchies from item set to item set links in relational metadata.
 *
 * A hierarchy is built from a selected item set: the set is its top-level
 * grouping, with every item set linked below it. Each item set has at most one
 * built hierarchy (tracked by hierarchy.item_set_id); building from it again
 * rebuilds that hierarchy in place to match the current metadata.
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
     * Get the item sets a hierarchy can be built from: those with at least
     * one item set linked below them.
     *
     * @param array $relationalProperties Map of property term => 'parent'|'child'
     * @return array Map of item set ID => title (null if untitled), sorted
     *     by title
     */
    public function getBuildableItemSets(array $relationalProperties)
    {
        $children = $this->getLinks($relationalProperties);
        $itemSetIds = array_keys(array_filter($children));
        if (!$itemSetIds) {
            return [];
        }
        $titles = $this->getTitles($itemSetIds);
        $itemSets = [];
        foreach ($this->sortByTitle($itemSetIds, $titles) as $itemSetId) {
            $itemSets[$itemSetId] = $titles[$itemSetId] ?? null;
        }
        return $itemSets;
    }

    /**
     * Get the hierarchy built from an item set, or null if there is none.
     *
     * @param int $itemSetId
     * @return HierarchyRepresentation|null
     */
    public function getBuiltHierarchy($itemSetId)
    {
        $id = $this->connection->fetchOne(
            'SELECT id FROM hierarchy WHERE item_set_id = ? ORDER BY id LIMIT 1',
            [(int) $itemSetId]
        );
        return $id ? $this->api->read('hierarchy', $id)->getContent() : null;
    }

    /**
     * Build or rebuild the hierarchy built from an item set.
     *
     * Groupings are matched to the metadata by their item set path (the item
     * set IDs from the top level down). Matching groupings keep their ID and
     * label; groupings for new paths are created, and all others, including
     * manually added ones, are deleted. Positions follow the metadata order
     * where there is one (see sortChildren()). The hierarchy's own label is
     * only set when it is created.
     *
     * @param array $relationalProperties Map of property term => 'parent'|'child'
     * @param int $itemSetId The item set to build from
     * @param string $label Label used if a new hierarchy is created
     * @return array|null [
     *         'hierarchy' => representation,
     *         'created' => whether the hierarchy was newly created,
     *         'groupings' => total groupings,
     *         'added' => count, 'removed' => count, 'reordered' => count,
     *     ], or null if no item sets are linked below the item set, in which
     *     case an existing hierarchy built from it is left unchanged
     */
    public function build(array $relationalProperties, $itemSetId, $label)
    {
        $itemSetId = (int) $itemSetId;
        $children = $this->getLinks($relationalProperties);
        if (empty($children[$itemSetId])) {
            return null;
        }
        $titles = $this->getTitles(array_keys($children));

        // Map each item set path in the tree, in display order, to its item set.
        $desired = [];
        $walk = function (array $itemSetIds, $parentPath, array $ancestors) use (&$walk, &$desired, $children, $titles) {
            foreach ($itemSetIds as $itemSetId) {
                // Break cycles (A isPartOf B isPartOf A).
                if (isset($ancestors[$itemSetId])) {
                    continue;
                }
                $path = $parentPath === null ? (string) $itemSetId : $parentPath . '/' . $itemSetId;
                $desired[$path] = ['item_set' => $itemSetId, 'parent' => $parentPath];
                if ($children[$itemSetId]) {
                    $walk(
                        $this->sortChildren($children[$itemSetId], $titles),
                        $path,
                        $ancestors + [$itemSetId => true]
                    );
                }
            }
        };
        $walk([$itemSetId], null, []);

        $this->connection->beginTransaction();
        try {
            $hierarchy = $this->getBuiltHierarchy($itemSetId);
            $created = !$hierarchy;
            if ($created) {
                $hierarchy = $this->api->create('hierarchy', ['label' => $label])->getContent();
                // Track the source item set and place the new hierarchy after
                // existing ones.
                $this->connection->executeStatement(
                    'UPDATE hierarchy SET item_set_id = ?, position = (SELECT p FROM (SELECT COALESCE(MAX(position), 0) + 1 AS p FROM hierarchy) h) WHERE id = ?',
                    [$itemSetId, $hierarchy->id()]
                );
            }

            // Match existing groupings to paths, walking down from the top
            // level. A grouping is kept only if its path is still in the tree
            // and its parent was kept; the first grouping for a path wins.
            $rows = $this->connection->executeQuery(
                'SELECT id, parent_grouping, item_set_id, position FROM hierarchy_grouping WHERE hierarchy_id = ? ORDER BY position, id',
                [$hierarchy->id()]
            )->fetchAllAssociative();
            $rowsByParent = [];
            $positions = [];
            foreach ($rows as $row) {
                $rowsByParent[(int) $row['parent_grouping']][] = $row;
                $positions[(int) $row['id']] = (int) $row['position'];
            }
            $groupingIds = [];
            $match = function ($parentId, $parentPath) use (&$match, &$groupingIds, $rowsByParent, $desired) {
                foreach ($rowsByParent[$parentId] ?? [] as $row) {
                    if (!$row['item_set_id']) {
                        continue;
                    }
                    $path = $parentPath === null ? $row['item_set_id'] : $parentPath . '/' . $row['item_set_id'];
                    if (isset($desired[$path]) && !isset($groupingIds[$path])) {
                        $groupingIds[$path] = (int) $row['id'];
                        $match((int) $row['id'], $path);
                    }
                }
            };
            $match(0, null);

            $removeIds = array_values(array_diff(array_keys($positions), $groupingIds));
            if ($removeIds) {
                $this->connection->executeStatement(
                    'DELETE FROM hierarchy_grouping WHERE id IN (?)',
                    [$removeIds],
                    [Connection::PARAM_INT_ARRAY]
                );
            }

            // Create missing groupings and renumber positions in tree order.
            $added = 0;
            $reordered = 0;
            $position = 1;
            foreach ($desired as $path => $node) {
                if (isset($groupingIds[$path])) {
                    $id = $groupingIds[$path];
                    if ($positions[$id] !== $position) {
                        $this->connection->executeStatement(
                            'UPDATE hierarchy_grouping SET position = ? WHERE id = ?',
                            [$position, $id]
                        );
                        $reordered++;
                    }
                } else {
                    $grouping = $this->api->create('hierarchy_grouping', [
                        'hierarchy' => $hierarchy->id(),
                        'item_set' => $node['item_set'],
                        'parent_grouping' => $node['parent'] === null ? 0 : $groupingIds[$node['parent']],
                        'label' => null,
                        'position' => $position,
                    ])->getContent();
                    $groupingIds[$path] = $grouping->id();
                    $added++;
                }
                $position++;
            }

            $this->connection->commit();
        } catch (\Exception $e) {
            $this->connection->rollBack();
            throw $e;
        }

        return [
            'hierarchy' => $hierarchy,
            'created' => $created,
            'groupings' => count($desired),
            'added' => $added,
            'removed' => count($removeIds),
            'reordered' => $reordered,
        ];
    }

    /**
     * Get the item set to item set links made by the relational properties.
     *
     * @param array $relationalProperties Map of property term => 'parent'|'child'
     * @return array Map of parent item set ID => [child item set ID => order],
     *     including every linked item set (with an empty array if it has no
     *     children). The order is the ID of the parent's first value linking
     *     to the child, or null if only the child links to the parent.
     */
    protected function getLinks(array $relationalProperties)
    {
        $directions = $this->getPropertyDirections($relationalProperties);
        if (!$directions) {
            return [];
        }
        $children = [];
        $links = $this->connection->executeQuery(
            'SELECT v.resource_id, v.value_resource_id, v.property_id, v.id
            FROM value v
            INNER JOIN item_set subject ON subject.id = v.resource_id
            INNER JOIN item_set object ON object.id = v.value_resource_id
            WHERE v.property_id IN (?) AND v.resource_id != v.value_resource_id
            ORDER BY v.id',
            [array_keys($directions)],
            [Connection::PARAM_INT_ARRAY]
        )->fetchAllAssociative();
        foreach ($links as $link) {
            if ($directions[$link['property_id']] === 'parent') {
                $parentId = (int) $link['value_resource_id'];
                $childId = (int) $link['resource_id'];
                $order = null;
            } else {
                $parentId = (int) $link['resource_id'];
                $childId = (int) $link['value_resource_id'];
                $order = (int) $link['id'];
            }
            $children[$parentId][$childId] ??= $order;
            $children[$childId] ??= [];
        }
        return $children;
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
     * Sort an item set's children by the order of the parent's values linking
     * to them (Omeka keeps values in ID order), followed by those linked only
     * from the child, by title.
     *
     * @param array $children Map of child item set ID => order, from getLinks()
     * @param array $titles Map of item set ID => title
     * @return array Item set IDs
     */
    protected function sortChildren(array $children, array $titles)
    {
        $ordered = array_filter($children);
        asort($ordered);
        $unordered = array_diff_key($children, $ordered);
        return array_merge(
            array_keys($ordered),
            $this->sortByTitle(array_keys($unordered), $titles)
        );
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
