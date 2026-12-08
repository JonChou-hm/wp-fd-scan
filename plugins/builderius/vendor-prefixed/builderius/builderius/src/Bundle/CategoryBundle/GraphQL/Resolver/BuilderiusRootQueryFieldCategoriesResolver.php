<?php

namespace Builderius\Bundle\CategoryBundle\GraphQL\Resolver;

use Builderius\Bundle\CategoryBundle\Provider\BuilderiusCategoriesProviderInterface;
use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

class BuilderiusRootQueryFieldCategoriesResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'categories';
    protected array $typeNames = ['BuilderiusRootQuery'];

    public function __construct(private BuilderiusCategoriesProviderInterface $categoriesProvider)
    {
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        return $this->categoriesProvider->getCategories(
            array_key_exists('group', $args) ? $args['group'] : null
        );
    }
}