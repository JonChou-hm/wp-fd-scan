<?php

namespace Builderius\Bundle\VCSBundle\Event;

use Builderius\Bundle\VCSBundle\Model\BuilderiusCommitInterface;
use Builderius\Symfony\Contracts\EventDispatcher\Event;

class BuilderiusCommitContainingEvent extends Event
{
    public function __construct(
        private BuilderiusCommitInterface $commit
    ) {
    }

    public function getCommit(): BuilderiusCommitInterface
    {
        return $this->commit;
    }

    public function setCommit(BuilderiusCommitInterface $commit): static
    {
        $this->commit = $commit;

        return $this;
    }
}
