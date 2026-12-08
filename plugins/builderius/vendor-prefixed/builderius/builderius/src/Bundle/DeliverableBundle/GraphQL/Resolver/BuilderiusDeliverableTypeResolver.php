<?php

namespace Builderius\Bundle\DeliverableBundle\GraphQL\Resolver;

use Builderius\Bundle\DeliverableBundle\Event\DeliverableTypeResolvingEvent;
use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableInterface;
use Builderius\Bundle\GraphQLBundle\Provider\Type\GraphQLTypesProviderInterface;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLTypeResolverInterface;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\EventDispatcher;

class BuilderiusDeliverableTypeResolver implements GraphQLTypeResolverInterface
{
    public function __construct(
        private EventDispatcher $eventDispatcher,
        private GraphQLTypesProviderInterface $typesProvider
    ) {
    }

    public function resolve(mixed $value, mixed $context, ResolveInfo $info): mixed
    {
        if ($value instanceof BuilderiusDeliverableInterface) {
            $event = new DeliverableTypeResolvingEvent($value);
            $this->eventDispatcher->dispatch($event, 'builderius_deliverable_graphql_type_resolving');
            $type = $event->getTypeName();
            if ($type) {
                return $this->typesProvider->getType($type);
            }
        }

        return $this->typesProvider->getType('BuilderiusRelease');
    }
}