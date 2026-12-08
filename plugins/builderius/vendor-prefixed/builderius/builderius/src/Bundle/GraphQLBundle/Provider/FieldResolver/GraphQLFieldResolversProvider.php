<?php

namespace Builderius\Bundle\GraphQLBundle\Provider\FieldResolver;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;

class GraphQLFieldResolversProvider implements GraphQLFieldResolversProviderInterface
{
    private array $resolvers = [];

    public function addResolver(GraphQLFieldResolverInterface $resolver): static
    {
        if(!empty($resolver->getTypeNames())) {
            foreach ($resolver->getTypeNames() as $typeName) {
                $this->resolvers[$typeName][$resolver->getFieldName()][] = $resolver;
            }
        } else {
            $this->resolvers['all_types'][$resolver->getFieldName()][] = $resolver;
        }

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getResolvers(string $typeName, string $fieldName): array
    {
        if ($this->hasResolvers($typeName, $fieldName)) {
            $resolvers = $this->resolvers[$typeName][$fieldName] ?? $this->resolvers['all_types'][$fieldName];

            usort($resolvers, function(GraphQLFieldResolverInterface $a, GraphQLFieldResolverInterface $b) {
                $aSortOrder = $a->getSortOrder();
                $bSortOrder = $b->getSortOrder();
                if ($aSortOrder < $bSortOrder) {
                    return -1;
                } elseif ($aSortOrder > $bSortOrder) {
                    return 1;
                } else {
                    return 0;
                }
            });

            return $resolvers;
        }

        return [];
    }

    public function hasResolvers(string $typeName, string $fieldName): bool
    {
        return isset($this->resolvers[$typeName][$fieldName]) || isset($this->resolvers['all_types'][$fieldName]);
    }
}