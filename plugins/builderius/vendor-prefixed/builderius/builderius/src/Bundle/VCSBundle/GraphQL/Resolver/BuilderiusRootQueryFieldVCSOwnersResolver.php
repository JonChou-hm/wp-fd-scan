<?php

namespace Builderius\Bundle\VCSBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;
use Builderius\Bundle\VCSBundle\Event\BuilderiusVCSOwnersResolveEvent;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\EventDispatcher;

class BuilderiusRootQueryFieldVCSOwnersResolver implements GraphQLFieldResolverInterface
{
    public function __construct(
        private EventDispatcher $eventDispatcher
    ) {
    }

    public function getTypeNames(): array
    {
        return ['BuilderiusRootQuery'];
    }

    public function getFieldName(): string
    {
        return 'vcs_owners';
    }

    public function getSortOrder(): int
    {
        return 10;
    }

    public function isApplicable(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        return true;
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): array
    {
        $event = new BuilderiusVCSOwnersResolveEvent($objectValue, $args, $context, $info);
        $this->eventDispatcher->dispatch($event, 'builderius_vcs_owners_resolve');

        $vcsOwners = $event->getVscOwners();
        $data = [];

        foreach ($vcsOwners as $vcsOwner) {
            $entityType = $vcsOwner->getEntityType();

            if (isset($args['exclude_entity_types']) && in_array($entityType, $args['exclude_entity_types'])) {
                continue;
            }

            if (empty($args['include_entity_types']) || in_array($entityType, $args['include_entity_types'])) {
                $data[] = $vcsOwner;
            }
        }

        return $data ?: $vcsOwners;
    }
}