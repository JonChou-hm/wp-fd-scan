<?php

namespace Builderius\Bundle\ComponentBundle\GraphQL\Resolver;

use Builderius\Bundle\CategoryBundle\Factory\BuilderiusCategoryFromTermFactory;
use Builderius\Bundle\CategoryBundle\Model\BuilderiusCategory;
use Builderius\Bundle\CategoryBundle\Provider\BuilderiusCategoriesProviderInterface;
use Builderius\Bundle\ComponentBundle\Helper\ComponentCategoryHelper;
use Builderius\Bundle\ComponentBundle\Provider\ComponentCategoriesProvider;
use Builderius\Bundle\ComponentBundle\Registration\BuilderiusComponentCategoryTaxonomy;
use Builderius\Bundle\GraphQLBundle\Resolver\AbstractGraphQLFieldResolver;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\GraphQL\Type\Definition\ResolveInfo;

/**
 * updateCategory for a component category: a new label (and sort order). Its name (slug)
 * stays, so the components in it keep it; Built-in and Custom cannot be renamed.
 */
class BuilderiusRootMutationFieldUpdateComponentCategoryResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'updateCategory';
    protected array $typeNames = ['BuilderiusRootMutation'];

    public function __construct(
        private BuilderiusCategoriesProviderInterface $categoriesProvider,
        private BuilderiusRuntimeObjectCache $cache
    ) {
    }

    public function isApplicable(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        return (bool)get_term_by('term_id', (int)($args['input']['id'] ?? 0), BuilderiusComponentCategoryTaxonomy::NAME);
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        $input = $args['input'];
        $term = get_term_by('term_id', (int)$input['id'], BuilderiusComponentCategoryTaxonomy::NAME);
        if (!$term) {
            throw new \Exception(__('Invalid category ID.', 'builderius'), 400);
        }
        if (ComponentCategoryHelper::isProtected($term->slug)) {
            throw new \Exception(__('Built-in and Custom cannot be renamed.', 'builderius'), 400);
        }
        if (array_key_exists(BuilderiusCategory::LABEL_FIELD, $input)) {
            $label = trim((string)$input[BuilderiusCategory::LABEL_FIELD]);
            if ('' === $label) {
                throw new \Exception(__('A category needs a name.', 'builderius'), 400);
            }
            $this->cache->delete(ComponentCategoriesProvider::CACHE_KEY);
            foreach ($this->categoriesProvider->getCategories(ComponentCategoryHelper::GROUP) as $existing) {
                if ($existing->getId() !== (int)$term->term_id && 0 === strcasecmp($existing->getLabel(false), $label)) {
                    throw new \Exception(__('A component category with this name already exists.', 'builderius'), 400);
                }
            }
            update_term_meta($term->term_id, BuilderiusCategory::LABEL_FIELD, $label);
        }
        if (array_key_exists(BuilderiusCategory::SORT_ORDER_FIELD, $input)) {
            update_term_meta($term->term_id, BuilderiusCategory::SORT_ORDER_FIELD, (int)$input[BuilderiusCategory::SORT_ORDER_FIELD]);
        }
        $this->cache->delete(ComponentCategoriesProvider::CACHE_KEY);

        $category = BuilderiusCategoryFromTermFactory::createCategory(get_term($term->term_id, BuilderiusComponentCategoryTaxonomy::NAME));
        $category->setGroups([ComponentCategoryHelper::GROUP]);

        return new \ArrayObject(['category' => $category]);
    }
}
