<?php

namespace Builderius\Bundle\GraphQLBundle\Event;

use Builderius\GraphQL\Executor\ExecutionResult;
use Builderius\GraphQL\Language\AST\DocumentNode;
use Builderius\Symfony\Contracts\EventDispatcher\Event;

class GraphQLQueryExecutedEvent extends Event
{
    public function __construct(private DocumentNode|string $query, private ExecutionResult $result)
    {
    }

    public function getQuery(): DocumentNode|string
    {
        return $this->query;
    }

    public function getResult(): ExecutionResult
    {
        return $this->result;
    }

    public function setResult(ExecutionResult $result): static
    {
        $this->result = $result;

        return $this;
    }
}