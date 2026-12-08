<?php

namespace Builderius\Bundle\VCSBundle\Model;

/**
 * Implemented by commit groups that reference VCS owners (templates/components)
 * which have been PERMANENTLY deleted since the group was created. The group
 * carries enough identity data to recreate those entities on checkout.
 */
interface BuilderiusDeletedOwnersAwareCommitGroupInterface extends BuilderiusCommitGroupInterface
{
    /**
     * @return BuilderiusVCSOwnerInterface[] keyed by the deleted owner's old post ID
     */
    public function getDeletedOwners(): array;

    public function getDeletedOwner(int $ownerId): ?BuilderiusVCSOwnerInterface;
}
