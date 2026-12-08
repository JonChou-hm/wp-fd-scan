<?php

namespace Builderius\Bundle\VCSBundle\Event;

use Builderius\Bundle\VCSBundle\Model\BuilderiusBranchInterface;
use Builderius\Symfony\Contracts\EventDispatcher\Event;

class BuilderiusBranchFromPostCreationEvent extends Event
{
    private BuilderiusBranchInterface $branch;

    public function __construct(private \WP_Post $post)
    {
    }

    public function getPost(): \WP_Post
    {
        return $this->post;
    }

    public function setPost(\WP_Post $post): static
    {
        $this->post = $post;

        return $this;
    }

    public function getBranch(): BuilderiusBranchInterface
    {
        return $this->branch;
    }

    public function setBranch(BuilderiusBranchInterface $branch): static
    {
        $this->branch = $branch;

        return $this;
    }
}