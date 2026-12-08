<?php

namespace Builderius\Bundle\VCSBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;
use Builderius\Bundle\VCSBundle\Model\BuilderiusBranchInterface;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommitInterface;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

class BuilderiusBranchFieldCommitResolver implements GraphQLFieldResolverInterface
{
    public function getTypeNames(): array
    {
        return ['BuilderiusBranch'];
    }

    public function getFieldName(): string
    {
        return 'commit';
    }

    public function getSortOrder(): int
    {
        return 10;
    }

    public function isApplicable(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        return true;
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): ?BuilderiusCommitInterface
    {
        if (isset($args['name']) && $objectValue instanceof BuilderiusBranchInterface) {
            return $objectValue->getCommit($args['name']);
        }

        return null;
    }
}