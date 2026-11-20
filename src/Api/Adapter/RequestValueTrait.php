<?php
namespace Hierarchy\Api\Adapter;

use Omeka\Api\Request;

/**
 * Lets adapters accept both the prefixed keys that reads return (e.g.
 * "o-module-hierarchy:label") and the original unprefixed keys (e.g. "label").
 */
trait RequestValueTrait
{
    /**
     * Get the request key to hydrate from, or null if the value should not be
     * hydrated. The prefixed key wins when both are present.
     *
     * @param Request $request
     * @param string $prefixedKey
     * @param string $key
     * @return string|null
     */
    protected function getHydrateKey(Request $request, $prefixedKey, $key)
    {
        if (array_key_exists($prefixedKey, $request->getContent())) {
            return $prefixedKey;
        }
        return $this->shouldHydrate($request, $key) ? $key : null;
    }

    /**
     * Get a resource ID from a value that is either an ID or a reference
     * array as returned by reads (e.g. ["o:id" => 1]).
     *
     * @param mixed $value
     * @return mixed
     */
    protected function getIdFromValue($value)
    {
        return is_array($value) ? ($value['o:id'] ?? null) : $value;
    }

    /**
     * Get the position to store: an explicit numeric value if one was sent,
     * otherwise the next value of the per-request counter.
     *
     * @param mixed $value
     * @param int $counter
     * @return int
     */
    protected function getPositionFromValue($value, &$counter)
    {
        if (is_numeric($value)) {
            return (int) $value;
        }
        return $counter++;
    }
}
