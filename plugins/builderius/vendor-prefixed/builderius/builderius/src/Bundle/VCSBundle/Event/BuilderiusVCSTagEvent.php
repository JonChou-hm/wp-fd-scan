<?php

namespace Builderius\Bundle\VCSBundle\Event;

use Builderius\Bundle\VCSBundle\Model\BuilderiusCommitInterface;
use Builderius\Symfony\Contracts\EventDispatcher\Event;

class BuilderiusVCSTagEvent extends Event
{
    public function __construct(
        private BuilderiusCommitInterface $commit,
        private string $tag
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

    public function getTag(): string
    {
        return $this->tag;
    }

    public function setTag(string $tag): static
    {
        $this->tag = $tag;

        return $this;
    }
}