<?php

namespace Builderius\Bundle\SavedFragmentBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\SavedFragmentBundle\Factory\BuilderiusSavedFragmentFromPostFactory;
use Builderius\Bundle\SavedFragmentBundle\Registration\BuilderiusSavedFragmentPostType;
use Builderius\Bundle\SavedFragmentBundle\Registration\BuilderiusSavedFragmentTypeTaxonomy;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTechnologyTaxonomy;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

class BuilderiusRootQueryFieldSavedFragmentsResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'saved_fragments';
    protected array $typeNames = ['BuilderiusRootQuery'];

    public function __construct(private \WP_Query $wpQuery)
    {
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        $queryArgs = [
            'post_type' => BuilderiusSavedFragmentPostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
        ];
        if (isset($args['type']) || isset($args['technology'])) {
            $queryArgs['tax_query'] = [];
            if (isset($args['type'])) {
                $queryArgs['tax_query'][] = [
                    'taxonomy' => BuilderiusSavedFragmentTypeTaxonomy::NAME,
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
        $savedFragments = [];
        foreach ($posts as $post) {
            $savedFragments[] = BuilderiusSavedFragmentFromPostFactory::createSavedFragment($post);
        }

        return $savedFragments;
    }
}