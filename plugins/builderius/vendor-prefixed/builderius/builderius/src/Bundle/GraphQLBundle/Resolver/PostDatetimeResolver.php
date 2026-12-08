<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class PostDatetimeResolver extends AbstractGraphQLFieldResolver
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
        
        // If formatted is false, return the raw datetime
        if ($formatted === false || $formatted === 'false') {
            return $objectValue->$field;
        }
        
        // Otherwise, format the datetime using WordPress date and time formats
        $dateFormat = get_option('date_format');
        $timeFormat = get_option('time_format');

        $postDate = date_i18n($dateFormat, strtotime($objectValue->$field));
        $postTime = date_i18n($timeFormat, strtotime($objectValue->$field));

        return sprintf('%s %s', $postDate, $postTime);
    }
}