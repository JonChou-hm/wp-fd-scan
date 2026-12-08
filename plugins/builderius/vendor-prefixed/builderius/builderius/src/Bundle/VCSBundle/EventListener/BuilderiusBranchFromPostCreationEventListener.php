<?php

namespace Builderius\Bundle\VCSBundle\EventListener;

use Builderius\Bundle\VCSBundle\Event\BuilderiusBranchFromPostCreationEvent;
use Builderius\Bundle\VCSBundle\Factory\BuilderiusBranchFromPostFactory;
use Builderius\Bundle\VCSBundle\Model\BuilderiusBranchInterface;

class BuilderiusBranchFromPostCreationEventListener
{
    public function __construct(private BuilderiusBranchFromPostFactory $branchFromPostFactory)
    {
    }

    public function createBranch(BuilderiusBranchFromPostCreationEvent $event): void
    {
        $post = $event->getPost();
        if ($post instanceof \WP_Post) {
            $branch = $this->branchFromPostFactory->createBranch($post);
            if ($branch instanceof BuilderiusBranchInterface) {
                $event->setBranch($branch);
            }
        }
    }
}