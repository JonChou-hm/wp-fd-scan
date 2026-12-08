<?php

namespace Builderius\Bundle\ComponentBundle\EventListener;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;
use Builderius\Bundle\VCSBundle\Event\BuilderiusVCSOwnersResolveEvent;

class BuilderiusComponentVCSOwnersResolveEventListener
{
    public function __construct(
        private GraphQLFieldResolverInterface $componentsResolver
    ) {
    }

    public function onResolve(BuilderiusVCSOwnersResolveEvent $event): void
    {
        $args = $event->getArgs();
        $args['type'] = 'component';
        $components = $this->componentsResolver->resolve(
            $event->getObjectValue(),
            $args,
            $event->getContext(),
            $event->getInfo()
        );
        $owners = array_merge($event->getVscOwners(), $components);
        $event->setVscOwners($owners);
    }
}