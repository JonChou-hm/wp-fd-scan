<?php

namespace Builderius\Bundle\GraphQLBundle\Event;

use Builderius\GraphQL\Language\AST\DocumentNode;
use Builderius\Symfony\Contracts\EventDispatcher\Event;

class GraphQLQueryBeforeExecutionEvent extends Event
{
    public function __construct(private string $query)
    {
    }

    public function getQuery(): DocumentNode|string
    {
        return $this->query;
    }

    public function setQuery(string|DocumentNode $query): static
    {
        $this->query = $query;

        return $this;
    }
}