<?php

namespace Builderius\Bundle\ModuleBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\ModuleBundle\Factory\BuilderiusSavedCompositeModuleFromPostFactory;
use Builderius\Bundle\ModuleBundle\Registration\BuilderiusSavedCompositeModulePostType;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTechnologyTaxonomy;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

class BuilderiusRootQueryFieldSavedCompositeModulesResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'saved_composite_modules';
    protected array $typeNames = ['BuilderiusRootQuery'];

    public function __construct(private \WP_Query $wpQuery)
    {
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        $queryArgs = [
            'post_type' => BuilderiusSavedCompositeModulePostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
        ];
        if (isset($args['technology'])) {
            $queryArgs['tax_query'][] = [
                'taxonomy' => BuilderiusTemplateTechnologyTaxonomy::NAME,
                'field' => 'slug',
                'include_children' => false,
                'terms' => [$args['technology']]
            ];
        }
        $posts = $this->wpQuery->query($queryArgs);
        $savedCompositeModules = [];
        foreach ($posts as $post) {
            $savedCompositeModules[] = BuilderiusSavedCompositeModuleFromPostFactory::createSavedCompositeModule($post);
        }

        return $savedCompositeModules;
    }
}