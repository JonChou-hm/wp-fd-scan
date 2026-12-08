<?php

namespace Builderius\Bundle\VCSBundle\Factory;

use Builderius\Bundle\VCSBundle\Manager\BuilderiusDeletedOwnersTermMetaManager;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommitGroup;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommitGroupInterface;
use Builderius\Bundle\VCSBundle\Model\BuilderiusDeletedOwnersAwareCommitGroup;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusVCSTagTaxonomy;

/**
 * Builds a commit group model from its save_* term. Returns the
 * DeletedOwnersAware variant only when the group carries a stash of permanently
 * deleted owners — consumers detect the capability via instanceof.
 */
class BuilderiusCommitGroupFromTermFactory
{
    public function __construct(
        private BuilderiusDeletedOwnersTermMetaManager $deletedOwnersTermMetaManager,
        private BuilderiusVCSOwnerFromAttributesFactory $ownerFromAttributesFactory
    ) {
    }

    public function createCommitGroup(string $tagSlug): ?BuilderiusCommitGroupInterface
    {
        $term = get_term_by('slug', $tagSlug, BuilderiusVCSTagTaxonomy::NAME);
        if (!$term || is_wp_error($term)) {
            return null;
        }

        $tagTs = (int)(explode('_', $tagSlug)[1] ?? 0);
        $fields = [
            BuilderiusCommitGroup::TAG_FIELD => $tagSlug,
            BuilderiusCommitGroup::CREATED_AT_FIELD => $tagTs > 0
                ? get_date_from_gmt(gmdate('Y-m-d H:i:s', $tagTs))
                : '',
            BuilderiusCommitGroup::DESCRIPTION_FIELD => $term->description !== '' ? $term->description : null,
        ];

        $deletedOwnersMap = $this->deletedOwnersTermMetaManager->getDeletedOwnersMap($tagSlug);
        if (empty($deletedOwnersMap)) {
            return new BuilderiusCommitGroup($fields);
        }

        $deletedOwners = [];
        foreach ($deletedOwnersMap as $ownerId => $attributes) {
            $owner = $this->ownerFromAttributesFactory->createOwner((array)$attributes);
            if ($owner) {
                $deletedOwners[(int)$ownerId] = $owner;
            }
        }

        return new BuilderiusDeletedOwnersAwareCommitGroup($fields + [
            BuilderiusDeletedOwnersAwareCommitGroup::DELETED_OWNERS_FIELD => $deletedOwners,
        ]);
    }
}
