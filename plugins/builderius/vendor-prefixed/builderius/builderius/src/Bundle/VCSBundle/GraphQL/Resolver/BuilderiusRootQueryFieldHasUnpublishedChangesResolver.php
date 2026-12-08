<?php

namespace Builderius\Bundle\VCSBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;
use Builderius\Bundle\VCSBundle\Factory\BuilderiusBranchFromPostFactory;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommit;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchPostType;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use WP_Query;

/**
 * Does the site have anything saved but not live?
 *
 * The builder's Publish button used to derive this from the ACTIVE entity's branch
 * alone, which was wrong once publishing became group-wide: a template the user had
 * not opened could hold an unpublished commit for weeks while the button sat greyed
 * out, insisting there was nothing to publish.
 *
 * Publishing now marks every commit in the group published, so "anything left to
 * publish" is simply: does any branch's active commit lack the flag.
 */
class BuilderiusRootQueryFieldHasUnpublishedChangesResolver implements GraphQLFieldResolverInterface
{
    public function __construct(
        private WP_Query $wpQuery,
        private BuilderiusBranchFromPostFactory $branchFactory
    ) {
    }

    public function getTypeNames(): array
    {
        return ['BuilderiusRootQuery'];
    }

    public function getFieldName(): string
    {
        return 'hasUnpublishedChanges';
    }

    public function getSortOrder(): int
    {
        return 10;
    }

    public function isApplicable(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        return true;
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        $branchPosts = $this->wpQuery->query([
            'post_type' => BuilderiusBranchPostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
        ]);
        foreach ($branchPosts as $branchPost) {
            $ownerPost = get_post($branchPost->post_parent);
            if (!$ownerPost || $ownerPost->post_status === 'trash') {
                continue;
            }
            $branch = $this->branchFactory->createBranch($branchPost);
            $activeCommit = $branch ? $branch->getActiveCommit() : null;
            if (!$activeCommit || !$activeCommit->getId()) {
                // A branch with no commit yet has nothing to publish.
                continue;
            }
            if (!get_post_meta($activeCommit->getId(), BuilderiusCommit::AUTOPUBLISHED_FIELD, true)) {
                return true;
            }
        }

        return false;
    }
}
