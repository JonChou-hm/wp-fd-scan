<?php

namespace Builderius\Bundle\ComponentBundle\GraphQL\Resolver;

use Builderius\Bundle\ComponentBundle\Helper\ComponentCategoryHelper;
use Builderius\Bundle\ComponentBundle\Provider\ComponentCategoriesProvider;
use Builderius\Bundle\ComponentBundle\Registration\BuilderiusComponentCategoryTaxonomy;
use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

/**
 * deleteCategory for a component category. Its components stay; any left without a category
 * go to Custom (Built-in for the header and footer). Built-in and Custom cannot be deleted.
 */
class BuilderiusRootMutationFieldDeleteComponentCategoryResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'deleteCategory';
    protected array $typeNames = ['BuilderiusRootMutation'];

    public function __construct(private BuilderiusRuntimeObjectCache $cache)
    {
    }

    public function isApplicable(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        return (bool)get_term_by('term_id', (int)($args['id'] ?? 0), BuilderiusComponentCategoryTaxonomy::NAME);
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        $term = get_term_by('term_id', (int)$args['id'], BuilderiusComponentCategoryTaxonomy::NAME);
        if (!$term) {
            throw new \Exception(__('Invalid category ID.', 'builderius'), 400);
        }
        if (ComponentCategoryHelper::isProtected($term->slug)) {
            throw new \Exception(__('Built-in and Custom cannot be deleted.', 'builderius'), 400);
        }
        $postIds = get_objects_in_term($term->term_id, BuilderiusComponentCategoryTaxonomy::NAME);
        $deleted = wp_delete_term($term->term_id, BuilderiusComponentCategoryTaxonomy::NAME);
        if (is_wp_error($deleted)) {
            throw new \Exception($deleted->get_error_message(), 400);
        }
        foreach (is_array($postIds) ? $postIds : [] as $postId) {
            if (empty(ComponentCategoryHelper::getCategoryNames((int)$postId))) {
                ComponentCategoryHelper::setCategories((int)$postId, []);
            }
        }
        $this->cache->delete(ComponentCategoriesProvider::CACHE_KEY);

        return new \ArrayObject(['result' => true, 'message' => __('Category was deleted.', 'builderius')]);
    }
}
