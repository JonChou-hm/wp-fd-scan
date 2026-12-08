<?php

namespace Builderius\Bundle\SettingBundle\EventListener;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;
use Builderius\Bundle\VCSBundle\Event\BuilderiusVCSOwnersResolveEvent;

class BuilderiusGlobalSettingSetVCSOwnersResolveEventListener
{
    public function __construct(private GraphQLFieldResolverInterface $gssResolver)
    {
    }

    /**
     * @noinspection PhpUnused
     */
    public function onResolve(BuilderiusVCSOwnersResolveEvent $event): void
    {
        $gss = $this->gssResolver->resolve(
            $event->getObjectValue(),
            $event->getArgs(),
            $event->getContext(),
            $event->getInfo()
        );
        $owners = array_merge($event->getVscOwners(), $gss);
        $event->setVscOwners($owners);
    }
}