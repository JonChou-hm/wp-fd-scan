<?php

namespace EasyContent\WordPress\Source\Entity;

use EasyContent\WordPress\Source\Api\Entity\EntityInterface;

final class CacheCheckResult
{
    /** @var EntityInterface[] $delete */
    private $delete;
    /** @var EntityInterface[] $insert */
    private $insert;
    /** @var EntityInterface[] $checkUpdate */
    private $checkUpdate;
    /** @var EntityInterface[] $indexedFreshData */
    private $indexedFreshData;

    /**
     * @param EntityInterface[] $delete
     * @param EntityInterface[] $insert
     * @param EntityInterface[] $checkUpdate
     * @param array<int, EntityInterface> $indexedFreshData
     */
    public function __construct(array $delete, array $insert, array $checkUpdate, array $indexedFreshData)
    {
        $this->delete = $delete;
        $this->insert = $insert;
        $this->checkUpdate = $checkUpdate;
        $this->indexedFreshData = $indexedFreshData;
    }

    /**
     * @return EntityInterface[]
     */
    public function getDelete()
    {
        return $this->delete;
    }

    /**
     * @return EntityInterface[]
     */
    public function getInsert()
    {
        return $this->insert;
    }

    /**
     * @return EntityInterface[]
     */
    public function getCheckUpdate()
    {
        return $this->checkUpdate;
    }

    /**
     * @param mixed $id
     * @return null|EntityInterface
     */
    public function getFreshRowById($id)
    {
        return isset($this->indexedFreshData[$id]) ? $this->indexedFreshData[$id] : null;
    }
}
