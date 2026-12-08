<?php

namespace Builderius\Bundle\GraphQLBundle\Provider\Type;

use Builderius\GraphQL\Type\Definition\ListOfType;
use Builderius\GraphQL\Type\Definition\NonNull;
use Builderius\GraphQL\Type\Definition\Type;

class StandardGraphQLTypesProvider implements GraphQLTypesProviderInterface
{
    /**
     * @var Type[]
     */
    private array $types = [];

    public function addType(Type $type): static
    {
        if ($type->name) {
            $this->types[$type->name] = $type;
        }

        return $this;
    }

    public function getTypes(): array
    {
        return $this->types;
    }

    public function getType(string $name): ?Type
    {
        $nonNull = str_ends_with($name, '!');
        if ($nonNull) {
            $name = substr($name, 0, -1);
        }
        $listOf = str_starts_with($name, '[') && str_ends_with($name, ']');
        if ($listOf) {
            $name = substr(substr($name, 0, -1), 1);
        }
        $type = $this->hasType($name) ? $this->types[$name] : null;

        return $nonNull ? new NonNull($type) : ($listOf ? new ListOfType($type) : $type);
    }

    public function hasType(string $name): bool
    {
        return isset($this->types[$name]);
    }
}