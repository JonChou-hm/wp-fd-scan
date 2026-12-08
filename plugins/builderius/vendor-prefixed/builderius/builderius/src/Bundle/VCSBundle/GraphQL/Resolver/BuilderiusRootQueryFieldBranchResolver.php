<?php

namespace Builderius\Bundle\VCSBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\VCSBundle\Factory\BuilderiusBranchFromPostFactory;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchPostType;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

class BuilderiusRootQueryFieldBranchResolver implements GraphQLFieldResolverInterface
{
    public function __construct(
        private BuilderiusBranchFromPostFactory $branchFromPostFactory,
        private BuilderiusRuntimeObjectCache $cache
    ) {
    }

    public function getTypeNames(): array
    {
        return ['BuilderiusRootQuery'];
    }

    public function getFieldName(): string
    {
        return 'branch';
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
    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        $id = $args['id'];
        $branch = $this->cache->get(sprintf('builderius_branch_%s', $id));
        if (false === $branch) {
            $branchPost = get_post($id);
            if (!$branchPost || $branchPost->post_type !== BuilderiusBranchPostType::POST_TYPE) {
                throw new \Exception('Invalid Branch ID.', 400);
            }
            $this->cache->set(sprintf('builderius_branch_post_%s', $id), $branchPost);
            $branch = $this->branchFromPostFactory->createBranch($branchPost);
            $this->cache->set(sprintf('builderius_branch_%s', $branchPost->ID), $branch);
        }

        return $branch;
    }
}