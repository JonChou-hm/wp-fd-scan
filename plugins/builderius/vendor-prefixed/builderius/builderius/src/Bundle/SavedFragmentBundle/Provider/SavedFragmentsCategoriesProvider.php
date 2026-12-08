<?php

namespace Builderius\Bundle\SavedFragmentBundle\Provider;

use Builderius\Bundle\CategoryBundle\Factory\BuilderiusCategoryFromTermFactory;
use Builderius\Bundle\CategoryBundle\Model\BuilderiusCategoryInterface;
use Builderius\Bundle\CategoryBundle\Provider\BuilderiusCategoriesProviderInterface;
use Builderius\Bundle\SavedFragmentBundle\Registration\BuilderiusSavedFragmentCategoryTaxonomy;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;

class SavedFragmentsCategoriesProvider implements BuilderiusCategoriesProviderInterface
{
    public function __construct(private BuilderiusRuntimeObjectCache $cache)
    {
    }
    
    /**
     * @inheritDoc
     */
    public function getCategories(?string $group = null): array
    {
        $allCategories = $this->cache->get('builderius_sf_categories');
        if (false === $allCategories) {
            $allCategories = [];
            $sfCategoriesTerms = get_terms( [
                'taxonomy' => BuilderiusSavedFragmentCategoryTaxonomy::NAME,
                'hide_empty' => false,
            ] );
            foreach ($sfCategoriesTerms as $term) {
                $category = BuilderiusCategoryFromTermFactory::createCategory($term);
                $category->setGroups(['saved_fragment']);
                $allCategories[$term->name] = $category;
            }

            $this->cache->set('builderius_sf_categories', $allCategories);
        }

        if ($group !== null) {
            return $group === 'saved_fragment' ? $allCategories : [];
        }

        return ['saved_fragment' => $allCategories];
    }

    public function getCategory(string $group, string $name): ?BuilderiusCategoryInterface
    {
        if ($this->hasCategory($group, $name)) {
            return $this->getCategories()[$group][$name];
        }

        return null;
    }

    public function hasCategory(string $group, string $name): bool
    {
        if (isset($this->getCategories()[$group][$name])) {
            return true;
        }

        return false;
    }
}