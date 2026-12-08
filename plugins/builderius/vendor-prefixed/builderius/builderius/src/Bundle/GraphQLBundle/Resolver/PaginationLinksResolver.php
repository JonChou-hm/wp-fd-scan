<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class PaginationLinksResolver extends AbstractLocalVarsAwareResolver
{
    protected string $fieldName = 'links';
    protected array $typeNames = ['WP_Query_Pagination_Limited'];
    
    private CurrentUrlResolver $currentUrlResolver;
    
    public function __construct(CurrentUrlResolver $currentUrlResolver)
    {
        $this->currentUrlResolver = $currentUrlResolver;
    }

    /**
     * @throws \Exception
     */
    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): string
    {
        // Get clean current URL from CurrentUrlResolver (without builderius params)
        $cleanUrl = $this->currentUrlResolver->getCurrentUrl();
        
        // Parse existing query parameters from the clean URL
        $urlParts = parse_url($cleanUrl);
        $params = [];
        if (isset($urlParts['query'])) {
            parse_str($urlParts['query'], $params);
        }
        if (isset($objectValue->_context['pagination_link_arguments'])) {
            $args = array_merge($args, $objectValue->_context['pagination_link_arguments']);
        }
        // Get pagination_url_param_name from the context (passed by PaginationResolver)
        $pagedQueryVarName = null;
        if (isset($args['pagination_url_param_name'])) {
            $pagedQueryVarName = $args['pagination_url_param_name'];
            unset($args['pagination_url_param_name']);
        }
        
        // Validate and set default pagination_url_param_name
        if ($pagedQueryVarName === 'paged') {
            throw new \Exception('It is not allowed to use "paged" as pagination_url_param_name');
        } elseif (!$pagedQueryVarName) {
            $pagedQueryVarName = 'paged';
        }
        
        // Build the base URL with the pagination parameter placeholder
        $params[$pagedQueryVarName] = '%#%';
        $base = add_query_arg($params, $cleanUrl);

        // Configure paginate_links arguments
        $paginateArgs = [
            'base' => $base,
            'format' => '', // Empty format since we're using query args
            'current' => $objectValue->current_page,
            'total' => $objectValue->total_pages,
            'type' => 'plain',
            'add_args' => false, // Important: prevent adding current $_GET params
        ];
        
        // Merge with any display options from the query
        if (!empty($args)) {
            $paginateArgs = array_merge($paginateArgs, $args);
        }
        
        // Generate pagination links
        $links = paginate_links($paginateArgs);

        return html_entity_decode($links ?: '');
    }
}