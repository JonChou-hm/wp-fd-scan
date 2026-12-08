<?php

namespace Builderius\Bundle\TemplateBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;
use Builderius\Bundle\TemplateBundle\Factory\BuilderiusTemplateFromPostFactory;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTechnologyTaxonomy;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTypeTaxonomy;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

class BuilderiusRootQueryFieldTemplatesResolver implements GraphQLFieldResolverInterface
{
    public function __construct(
        private \WP_Query $wpQuery,
        private BuilderiusTemplateFromPostFactory $templateFromPostFactory
    ) {
    }

    public function getTypeNames(): array
    {
        return ['BuilderiusRootQuery'];
    }

    public function getFieldName(): string
    {
        return 'templates';
    }

    public function getSortOrder(): int
    {
        return 10;
    }

    public function isApplicable(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        return true;
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        $queryArgs = [
            'post_type' => BuilderiusTemplatePostType::POST_TYPE,
            'post_status' => array_diff(get_post_stati(), ['trash']),
            'posts_per_page' => -1,
            'no_found_rows' => true,
        ];
        if (isset($args['type']) || isset($args['technology'])) {
            $queryArgs['tax_query'] = [];
            if (isset($args['type'])) {
                $queryArgs['tax_query'][] = [
                    'taxonomy' => BuilderiusTemplateTypeTaxonomy::NAME,
                    'field' => 'slug',
                    'include_children' => false,
                    'terms' => [$args['type']]
                ];
            }
            if (isset($args['technology'])) {
                $queryArgs['tax_query'][] = [
                    'taxonomy' => BuilderiusTemplateTechnologyTaxonomy::NAME,
                    'field' => 'slug',
                    'include_children' => false,
                    'terms' => [$args['technology']]
                ];
            }
        }
        if (isset($args['author_id'])) {
            $queryArgs['author'] = $args['author_id'];
        }
        if (isset($args['author_name'])) {
            $queryArgs['author_name'] = $args['author_name'];
        }
        $posts = $this->wpQuery->query($queryArgs);
        $templates = [];
        foreach ($posts as $post) {
            $templates[] = $this->templateFromPostFactory->createTemplate($post);
        }

        return $templates;
    }
}