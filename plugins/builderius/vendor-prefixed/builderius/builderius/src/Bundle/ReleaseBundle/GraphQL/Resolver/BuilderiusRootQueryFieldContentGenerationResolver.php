<?php

namespace Builderius\Bundle\ReleaseBundle\GraphQL\Resolver;

use Builderius\Bundle\DeliverableBundle\Model\BuilderiusContentGeneration;
use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

/**
 * The site's CURRENT content generation, so an open builder can tell whether
 * the entities it booted against have since been replaced.
 *
 * Each window captures its own generation at load and never refreshes it (see
 * store/contentGeneration.js); this field is what it compares against. The
 * builder asks for it on the entity-list refresh it already runs whenever the
 * window regains focus, so the check costs no extra request.
 */
class BuilderiusRootQueryFieldContentGenerationResolver implements GraphQLFieldResolverInterface
{
    public function getTypeNames(): array
    {
        return ['BuilderiusRootQuery'];
    }

    public function getSortOrder(): int
    {
        return 10;
    }

    public function getFieldName(): string
    {
        return 'content_generation';
    }

    public function isApplicable(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        return true;
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        return BuilderiusContentGeneration::get();
    }
}
