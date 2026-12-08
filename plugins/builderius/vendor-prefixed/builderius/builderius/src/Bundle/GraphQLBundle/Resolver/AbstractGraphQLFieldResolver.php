<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

abstract class AbstractGraphQLFieldResolver implements GraphQLFieldResolverInterface
{
    protected string $fieldName = '';
    protected array $typeNames = ['Root'];

    public function setFieldName(string $fieldName): AbstractGraphQLFieldResolver
    {
        $this->fieldName = $fieldName;

        return $this;
    }

    public function getFieldName(): string
    {
        return $this->fieldName;
    }

    public function setTypeNames(array $typeNames): AbstractGraphQLFieldResolver
    {
        $this->typeNames = $typeNames;

        return $this;
    }

    public function getTypeNames(): array
    {
        return $this->typeNames;
    }


    public function getSortOrder(): int
    {
        return 10;
    }

    public function isApplicable(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        return true;
    }
}