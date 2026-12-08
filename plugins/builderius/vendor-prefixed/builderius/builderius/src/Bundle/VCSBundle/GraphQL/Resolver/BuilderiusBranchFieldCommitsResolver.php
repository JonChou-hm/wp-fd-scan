<?php

namespace Builderius\Bundle\VCSBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;
use Builderius\Bundle\VCSBundle\Model\BuilderiusBranch;
use Builderius\Bundle\VCSBundle\Model\BuilderiusBranchInterface;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommitInterface;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

class BuilderiusBranchFieldCommitsResolver implements GraphQLFieldResolverInterface
{
    public function getTypeNames(): array
    {
        return ['BuilderiusBranch'];
    }

    public function getFieldName(): string
    {
        return BuilderiusBranch::COMMITS_FIELD;
    }

    public function getSortOrder(): int
    {
        return 10;
    }

    public function isApplicable(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        return true;
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): ?array
    {
        if ($objectValue instanceof BuilderiusBranchInterface) {
            $commits = $objectValue->getCommits();
            if (isset($args['newer_than'])) {
                $commitToCompare = $objectValue->getCommit($args['newer_than']);
                if ($commitToCompare instanceof BuilderiusCommitInterface) {
                    $newerCommits = [];
                    $commitToCompareId = $commitToCompare->getId();
                    foreach ($commits as $commit) {
                        if ($commit->getId() > $commitToCompareId) {
                            $newerCommits[] = $commit;
                        }
                    }

                    return $newerCommits;
                }
            }

            return $commits;
        }

        return null;
    }
}