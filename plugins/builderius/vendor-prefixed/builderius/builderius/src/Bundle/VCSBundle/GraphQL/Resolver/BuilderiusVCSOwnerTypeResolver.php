<?php

namespace Builderius\Bundle\VCSBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Provider\Type\GraphQLTypesProviderInterface;
use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLTypeResolverInterface;
use Builderius\Bundle\VCSBundle\Event\VCSOwnerTypeResolvingEvent;
use Builderius\Bundle\VCSBundle\Model\BuilderiusVCSOwnerInterface;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Builderius\GraphQL\Type\Definition\Type;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\EventDispatcher;

class BuilderiusVCSOwnerTypeResolver implements GraphQLTypeResolverInterface
{
    public function __construct(
        private EventDispatcher $eventDispatcher,
        private GraphQLTypesProviderInterface $typesProvider
    ) {
    }

    public function resolve(mixed $value, mixed $context, ResolveInfo $info): ?Type
    {
        if ($value instanceof BuilderiusVCSOwnerInterface) {
            $event = new VCSOwnerTypeResolvingEvent($value);
            $this->eventDispatcher->dispatch($event, 'builderius_vcs_owner_graphql_type_resolving');
            $type = $event->getTypeName();
            if ($type) {
                return $this->typesProvider->getType($type);
            }
        }

        return $this->typesProvider->getType('BuilderiusTemplate');
    }
}