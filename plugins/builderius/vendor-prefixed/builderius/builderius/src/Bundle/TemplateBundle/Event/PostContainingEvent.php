<?php

namespace Builderius\Bundle\TemplateBundle\Event;

use Builderius\Symfony\Contracts\EventDispatcher\Event;

class PostContainingEvent extends Event
{
    private ?\WP_Error $error = null;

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

    public function getError(): ?\WP_Error
    {
        return $this->error;
    }

    public function setError(\WP_Error $error): static
    {
        $this->error = $error;

        return $this;
    }
}