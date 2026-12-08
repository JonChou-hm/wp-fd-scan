<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class PostDateResolver extends AbstractGraphQLFieldResolver
{
    protected array $typeNames = ['Post'];
    public function __construct(private string $field, private string $alias)
    {
    }

    public function getFieldName(): string
    {
        return $this->alias;
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): string
    {
        $field = $this->field;
        $formatted = $args['formatted'] ?? true;
        
        // If formatted is false, return just the date (Y-m-d format)
        if ($formatted === false || $formatted === 'false') {
            // Get first 10 characters which is the date part "YYYY-MM-DD"
            return substr($objectValue->$field, 0, 10);
        }
        
        // Otherwise, format the date using WordPress date format
        $dateFormat = get_option('date_format');
        return date_i18n($dateFormat, strtotime($objectValue->$field));
    }
}