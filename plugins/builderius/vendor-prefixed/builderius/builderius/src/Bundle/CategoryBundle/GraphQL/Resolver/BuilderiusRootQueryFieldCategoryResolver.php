<?php

namespace Builderius\Bundle\CategoryBundle\GraphQL\Resolver;

use Builderius\Bundle\CategoryBundle\Provider\BuilderiusCategoriesProviderInterface;
use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

class BuilderiusRootQueryFieldCategoryResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'category';
    protected array $typeNames = ['BuilderiusRootQuery'];

    public function __construct(private BuilderiusCategoriesProviderInterface $categoriesProvider)
    {
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        $category = $this->categoriesProvider->getCategory($args['group'], $args['name']);
        if (!$category) {
            throw new \Exception('There is no Builderius Category with provided name and group', 400);
        }

        return $category;
    }
}