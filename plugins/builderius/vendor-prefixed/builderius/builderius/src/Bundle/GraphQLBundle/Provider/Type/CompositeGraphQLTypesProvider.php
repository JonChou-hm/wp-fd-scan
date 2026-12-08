<?php

namespace Builderius\Bundle\GraphQLBundle\Provider\Type;

use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\GraphQL\Type\Definition\Type;

class CompositeGraphQLTypesProvider implements GraphQLTypesProviderInterface
{
    /**
     * @var GraphQLTypesProviderInterface[]
     */
    private array $providers = [];

    public function __construct(private BuilderiusRuntimeObjectCache $cache)
    {
    }

    public function addProvider(GraphQLTypesProviderInterface $provider): static
    {
        $this->providers[] = $provider;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getTypes(): array
    {
        $types = $this->cache->get('builderius_graphql_types');
        if (false === $types) {
            $types = [];
            foreach ($this->providers as $provider) {
                $types = array_merge($types, $provider->getTypes());
            }
            $this->cache->set('builderius_graphql_types', $types);
        }

        return $types;
    }

    public function getType(string $name): ?Type
    {
        return $this->hasType($name) ? $this->getTypes()[$name] : null;
    }

    public function hasType(string $name): bool
    {
        return isset($this->getTypes()[$name]);
    }
}