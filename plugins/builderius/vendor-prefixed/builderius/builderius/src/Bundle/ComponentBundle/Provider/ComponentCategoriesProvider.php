<?php

namespace Builderius\Bundle\ComponentBundle\Provider;

use Builderius\Bundle\CategoryBundle\Factory\BuilderiusCategoryFromTermFactory;
use Builderius\Bundle\CategoryBundle\Model\BuilderiusCategoryInterface;
use Builderius\Bundle\CategoryBundle\Provider\BuilderiusCategoriesProviderInterface;
use Builderius\Bundle\ComponentBundle\Helper\ComponentCategoryHelper;
use Builderius\Bundle\ComponentBundle\Registration\BuilderiusComponentCategoryTaxonomy;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;

/**
 * The component categories (group "component"), from their taxonomy, as saved fragment
 * categories are served (SavedFragmentsCategoriesProvider).
 */
class ComponentCategoriesProvider implements BuilderiusCategoriesProviderInterface
{
    const CACHE_KEY = 'builderius_component_categories';

    public function __construct(private BuilderiusRuntimeObjectCache $cache)
    {
    }

    public function getCategories(?string $group = null): array
    {
        $all = $this->cache->get(self::CACHE_KEY);
        if (false === $all) {
            $all = [];
            // Built-in and Custom exist on every site, made on first use when no migration did
            ComponentCategoryHelper::ensureDefaultTerms();
            $terms = get_terms(['taxonomy' => BuilderiusComponentCategoryTaxonomy::NAME, 'hide_empty' => false]);
            foreach (is_array($terms) ? $terms : [] as $term) {
                $category = BuilderiusCategoryFromTermFactory::createCategory($term);
                $category->setGroups([ComponentCategoryHelper::GROUP]);
                if (ComponentCategoryHelper::isProtected($term->slug)) {
                    $category->setEditable(false);
                }
                $all[$term->slug] = $category;
            }
            $this->cache->set(self::CACHE_KEY, $all);
        }

        if ($group !== null) {
            return $group === ComponentCategoryHelper::GROUP ? $all : [];
        }

        return [ComponentCategoryHelper::GROUP => $all];
    }

    public function getCategory(string $group, string $name): ?BuilderiusCategoryInterface
    {
        return $this->hasCategory($group, $name) ? $this->getCategories()[$group][$name] : null;
    }

    public function hasCategory(string $group, string $name): bool
    {
        return isset($this->getCategories()[$group][$name]);
    }
}
