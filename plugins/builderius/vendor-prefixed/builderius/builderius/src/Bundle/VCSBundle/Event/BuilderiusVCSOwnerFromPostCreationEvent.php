<?php

namespace Builderius\Bundle\VCSBundle\Event;

use Builderius\Bundle\VCSBundle\Model\BuilderiusVCSOwnerInterface;
use Builderius\Symfony\Contracts\EventDispatcher\Event;

class BuilderiusVCSOwnerFromPostCreationEvent extends Event
{
    private BuilderiusVCSOwnerInterface $owner;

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

    public function getOwner(): BuilderiusVCSOwnerInterface
    {
        return $this->owner;
    }

    public function setOwner(BuilderiusVCSOwnerInterface $owner): static
    {
        $this->owner = $owner;

        return $this;
    }
}