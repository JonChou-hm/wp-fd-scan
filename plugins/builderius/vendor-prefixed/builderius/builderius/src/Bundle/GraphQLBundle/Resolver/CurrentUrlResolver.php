<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class CurrentUrlResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'current_url';

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): string
    {
        return $this->getCurrentUrl();
    }
    
    public function getCurrentUrl(): string
    {
        $url = (!empty($_SERVER['HTTPS']) ? "https" : "http") . "://" . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
        
        // Remove builderius-specific parameters
        $builderiusParams = [
            'builderius_data_request',
        ];
        
        foreach ($builderiusParams as $param) {
            $url = remove_query_arg($param, $url);
        }
        
        return $url;
    }
}