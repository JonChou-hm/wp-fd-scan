<?php

namespace Builderius\Bundle\ComponentBundle\Hook;

use Builderius\Bundle\ComponentBundle\Helper\ComponentCategoryHelper;
use Builderius\Bundle\ComponentBundle\Registration\BuilderiusComponentCategoryTaxonomy;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;

/**
 * Notes the component categories that lost a component in this request, so the ones left
 * empty can be deleted at its end (PruneEmptyComponentCategoriesHook). Hooked in on
 * set_object_terms (object, terms, tt_ids, taxonomy, append, old tt_ids) and on
 * deleted_term_relationships (object, tt_ids, taxonomy: a component deleted).
 */
class RecordRemovedComponentCategoriesHook extends AbstractAction
{
    public function getFunction(...$args)
    {
        if (6 <= count($args)) {
            [, , $ttIds, $taxonomy, $append, $oldTtIds] = $args;
            if (BuilderiusComponentCategoryTaxonomy::NAME === $taxonomy && !$append) {
                ComponentCategoryHelper::recordRemoved(array_diff(array_map('intval', (array)$oldTtIds), array_map('intval', (array)$ttIds)));
            }
        } elseif (3 <= count($args)) {
            [, $ttIds, $taxonomy] = $args;
            if (BuilderiusComponentCategoryTaxonomy::NAME === $taxonomy) {
                ComponentCategoryHelper::recordRemoved((array)$ttIds);
            }
        }
    }
}
