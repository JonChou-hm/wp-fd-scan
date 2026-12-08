<?php

namespace Builderius\Bundle\VCSBundle\Model;

class BuilderiusDeletedOwnersAwareCommitGroup extends BuilderiusCommitGroup implements BuilderiusDeletedOwnersAwareCommitGroupInterface
{
    const DELETED_OWNERS_FIELD = 'deleted_owners';

    /**
     * @inheritDoc
     */
    public function getDeletedOwners(): array
    {
        return $this->get(self::DELETED_OWNERS_FIELD) ?? [];
    }

    public function getDeletedOwner(int $ownerId): ?BuilderiusVCSOwnerInterface
    {
        return $this->getDeletedOwners()[$ownerId] ?? null;
    }
}
