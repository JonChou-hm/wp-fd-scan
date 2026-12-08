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
 * createCategory for the group "component": a component category from its label (the
 * name is the label's slug unless given).
 */
class BuilderiusRootMutationFieldCreateComponentCategoryResolver extends AbstractGraphQLFieldResolver
{
    protected string $fieldName = 'createCategory';
    protected array $typeNames = ['BuilderiusRootMutation'];

    public function __construct(
        private BuilderiusCategoriesProviderInterface $categoriesProvider,
        private BuilderiusRuntimeObjectCache $cache
    ) {
    }

    public function isApplicable(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        return in_array(ComponentCategoryHelper::GROUP, (array)($args['input']['groups'] ?? []), true);
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): mixed
    {
        $input = $args['input'];
        $label = trim((string)($input[BuilderiusCategory::LABEL_FIELD] ?? ''));
        if ('' === $label) {
            throw new \Exception(__('A category needs a name.', 'builderius'), 400);
        }
        $name = sanitize_title($input[BuilderiusCategory::NAME_FIELD] ?? $label);
        if ('' === $name) {
            throw new \Exception(__('A category needs a name.', 'builderius'), 400);
        }
        ComponentCategoryHelper::ensureDefaultTerms();
        $this->cache->delete(ComponentCategoriesProvider::CACHE_KEY);
        foreach ($this->categoriesProvider->getCategories(ComponentCategoryHelper::GROUP) as $existing) {
            if ($existing->getName() === $name || 0 === strcasecmp($existing->getLabel(false), $label)) {
                throw new \Exception(__('A component category with this name already exists.', 'builderius'), 400);
            }
        }

        $result = wp_insert_term($name, BuilderiusComponentCategoryTaxonomy::NAME, ['slug' => $name]);
        if (is_wp_error($result)) {
            throw new \Exception($result->get_error_message(), 400);
        }
        $termId = (int)$result['term_id'];
        add_term_meta($termId, BuilderiusCategory::LABEL_FIELD, $label, true);
        add_term_meta($termId, BuilderiusCategory::SORT_ORDER_FIELD, (int)($input[BuilderiusCategory::SORT_ORDER_FIELD] ?? 100), true);
        add_term_meta($termId, BuilderiusCategory::DEFAULT_FIELD, false, true);
        $this->cache->delete(ComponentCategoriesProvider::CACHE_KEY);

        $category = BuilderiusCategoryFromTermFactory::createCategory(get_term($termId, BuilderiusComponentCategoryTaxonomy::NAME));
        $category->setGroups([ComponentCategoryHelper::GROUP]);

        return new \ArrayObject(['category' => $category]);
    }
}
