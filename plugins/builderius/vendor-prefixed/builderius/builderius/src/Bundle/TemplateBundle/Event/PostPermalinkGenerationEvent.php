<?php

namespace Builderius\Bundle\TemplateBundle\Event;

use Builderius\Symfony\Contracts\EventDispatcher\Event;

class PostPermalinkGenerationEvent extends Event
{
    private string $permalink;

    public function __construct(
        private \WP_Post $post,
        string $permalink
    ) {
        $this->permalink = $permalink;
    }

    public function getPost(): \WP_Post
    {
        return $this->post;
    }

    public function getPermalink(): string
    {
        return $this->permalink;
    }

    public function setPermalink(string $permalink): static
    {
        $this->permalink = $permalink;

        return $this;
    }
}