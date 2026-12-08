<?php

namespace Builderius\Bundle\ComponentBundle\GraphQL\Resolver;

use Builderius\Bundle\ComponentBundle\Factory\BuilderiusComponentFromPostFactory;
use Builderius\Bundle\ComponentBundle\Registration\BuilderiusComponentPostType;
use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTechnologyTaxonomy;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

class BuilderiusRootQueryFieldComponentsResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'components';
    protected array $typeNames = ['BuilderiusRootQuery'];

    public function __construct(
        private \WP_Query $wpQuery,
        private BuilderiusComponentFromPostFactory $componentFromPostFactory
    ) {
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        $queryArgs = [
            'post_type' => BuilderiusComponentPostType::POST_TYPE,
            'post_status' => array_diff(get_post_stati(), ['trash']),
            'posts_per_page' => -1,
            'no_found_rows' => true,
        ];
        if (isset($args['technology'])) {
            $queryArgs['tax_query'] = [];
            $queryArgs['tax_query'][] = [
                'taxonomy' => BuilderiusTemplateTechnologyTaxonomy::NAME,
                'field' => 'slug',
                'include_children' => false,
                'terms' => [$args['technology']]
            ];
        }
        if (isset($args['author_id'])) {
            $queryArgs['author'] = $args['author_id'];
        }
        if (isset($args['author_name'])) {
            $queryArgs['author_name'] = $args['author_name'];
        }
        $posts = $this->wpQuery->query($queryArgs);
        $components = [];
        foreach ($posts as $post) {
            $components[] = $this->componentFromPostFactory->createComponent($post);
        }

        return $components;
    }
}