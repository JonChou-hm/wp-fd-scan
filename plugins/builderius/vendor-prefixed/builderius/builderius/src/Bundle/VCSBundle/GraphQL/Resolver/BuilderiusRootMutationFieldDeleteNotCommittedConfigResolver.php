<?php

namespace Builderius\Bundle\VCSBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Event\PostContainingEvent;
use Builderius\Bundle\VCSBundle\Factory\BuilderiusBranchFromPostFactory;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchHeadCommitPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchPostType;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

class BuilderiusRootMutationFieldDeleteNotCommittedConfigResolver implements GraphQLFieldResolverInterface
{
    public function __construct(
        private EventDispatcherInterface $eventDispatcher,
        private BuilderiusBranchFromPostFactory $branchFactory,
        private \WP_Query $wpQuery,
        private BuilderiusRuntimeObjectCache $cache
    ) {
    }

    public function getTypeNames(): array
    {
        return ['BuilderiusRootMutation'];
    }

    public function getFieldName(): string
    {
        return 'deleteNotCommittedConfig';
    }

    public function getSortOrder(): int
    {
        return 10;
    }

    public function isApplicable(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        return true;
    }

    /**
     * @throws \Exception
     */
    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): \ArrayObject
    {
        $branchId = $args['branch_id'];
        $currUserId = apply_filters('builderius_get_current_user', wp_get_current_user())->ID;
        $branchPost = get_post((int)$branchId);
        if (empty($branchPost) || empty($branchPost->ID) ||
            BuilderiusBranchPostType::POST_TYPE !== $branchPost->post_type) {
            throw new \Exception('Invalid Branch ID.', 400);
        }
        $currUserHeadCommitsPosts = $this->wpQuery->query([
            'post_type' => BuilderiusBranchHeadCommitPostType::POST_TYPE,
            'post_parent' => $branchId,
            'name' => sprintf('branch_%d_user_%d', $branchId, $currUserId),
            'author' => $currUserId,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
            'orderby' => 'ID',
            'order' => 'DESC'
        ]);
        if (!empty($currUserHeadCommitsPosts)) {
            $branchHeadCommitPost = reset($currUserHeadCommitsPosts);
            // wp_delete_post() returns WP_Post|false|null, never a WP_Error, so
            // the old guard was unreachable. A failed delete then fell through
            // to clearing the cache and dispatching "deleted" — reporting that
            // uncommitted work had been discarded while the commit was still
            // there. Fail before either of those side effects.
            $deletedPost = wp_delete_post($branchHeadCommitPost->ID, true);
            if (!$deletedPost) {
                throw new \Exception('Failed to discard the uncommitted config.', 400);
            }
            $this->cache->delete(
                sprintf('builderius_branch_%d_head_commit_post_user_%d', $branchPost->ID, $currUserId)
            );
            $this->eventDispatcher->dispatch(
                new PostContainingEvent($branchPost),
                'builderius_branch_not_committed_config_deleted'
            );
        }
        $branch = $this->branchFactory->createBranch($branchPost);

        return new \ArrayObject(['branch' => $branch]);
    }
}