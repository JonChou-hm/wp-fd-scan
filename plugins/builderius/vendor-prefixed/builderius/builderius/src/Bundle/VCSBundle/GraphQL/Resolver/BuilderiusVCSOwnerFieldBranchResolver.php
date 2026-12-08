<?php

namespace Builderius\Bundle\VCSBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;
use Builderius\Bundle\VCSBundle\Model\AbstractBuilderiusVCSOwner;
use Builderius\Bundle\VCSBundle\Model\BuilderiusBranchInterface;
use Builderius\Bundle\VCSBundle\Model\BuilderiusVCSOwnerInterface;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

class BuilderiusVCSOwnerFieldBranchResolver implements GraphQLFieldResolverInterface
{
    public function getTypeNames(): array
    {
        return ['BuilderiusVCSOwner'];
    }

    public function getFieldName(): string
    {
        return AbstractBuilderiusVCSOwner::BRANCH_GRAPHQL;
    }

    public function getSortOrder(): int
    {
        return 10;
    }

    public function isApplicable(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        return true;
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): ?BuilderiusBranchInterface
    {
        if (isset($args['name']) && $objectValue instanceof BuilderiusVCSOwnerInterface) {
            return $objectValue->getBranch($args['name']);
        }

        return null;
    }
}