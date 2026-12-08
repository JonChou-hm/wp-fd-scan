<?php

namespace Builderius\Bundle\GraphQLBundle\Event;

use Builderius\Symfony\Contracts\EventDispatcher\Event;

class GraphQLSubfieldsResolvedEvent extends Event
{
    public function __construct(
        private array $results,
        private \ArrayObject $fieldNodes
    ) {
    }

    public function getFieldNodes(): \ArrayObject
    {
        return $this->fieldNodes;
    }

    public function getResults(): array
    {
        return $this->results;
    }

    public function setResults(array $results): static
    {
        $this->results = $results;

        return $this;
    }
}