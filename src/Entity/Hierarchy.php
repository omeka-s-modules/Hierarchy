<?php
namespace Hierarchy\Entity;

use Omeka\Entity\AbstractEntity;
use Omeka\Entity\ItemSet;

/**
 * @Entity
 */
class Hierarchy extends AbstractEntity
{
    /**
     * @Id
     * @Column(type="integer")
     * @GeneratedValue
     */
    protected $id;

    /**
     * @Column(type="string", nullable=true)
     */
    protected $label;

    /**
     * @Column(type="integer")
     */
    protected $position;

    /**
     * The item set this hierarchy was built from, if it was built from
     * relational metadata.
     *
     * @ManyToOne(
     *     targetEntity="Omeka\Entity\ItemSet"
     * )
     * @JoinColumn(
     *     nullable=true,
     *     onDelete="SET NULL"
     * )
     */
    protected $item_set;

    public function getId()
    {
        return $this->id;
    }

    public function setLabel($label)
    {
        $this->label = $label;
    }

    public function getLabel()
    {
        return $this->label;
    }

    public function setPosition($position)
    {
        $this->position = $position;
    }

    public function getPosition()
    {
        return $this->position;
    }

    public function setItemSet(?ItemSet $itemSet = null)
    {
        $this->item_set = $itemSet;
    }

    public function getItemSet()
    {
        return $this->item_set;
    }
}
