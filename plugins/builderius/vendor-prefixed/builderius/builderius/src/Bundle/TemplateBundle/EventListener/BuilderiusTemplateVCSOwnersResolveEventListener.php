<?php

namespace Builderius\Bundle\TemplateBundle\EventListener;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;
use Builderius\Bundle\VCSBundle\Event\BuilderiusVCSOwnersResolveEvent;

class BuilderiusTemplateVCSOwnersResolveEventListener
{
    public function __construct(
        private GraphQLFieldResolverInterface $templateResolver
    ) {
    }

    public function onResolve(BuilderiusVCSOwnersResolveEvent $event): void
    {
        $args = $event->getArgs();
        $args['standalone'] = true;
        $templates = $this->templateResolver->resolve(
            $event->getObjectValue(),
            $args,
            $event->getContext(),
            $event->getInfo()
        );
        $owners = array_merge($event->getVscOwners(), $templates);
        $event->setVscOwners($owners);
    }
}