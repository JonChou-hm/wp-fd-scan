<?php

namespace Builderius\Bundle\ComponentBundle\Hook;

use Builderius\Bundle\ComponentBundle\Helper\ComponentCategoryHelper;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;

/**
 * At the end of the request (shutdown): deletes the component categories that lost their
 * last component in it. Once per request, not on every change, so a release extract (it
 * deletes every component and creates them again) keeps its categories and costs one count
 * per category.
 */
class PruneEmptyComponentCategoriesHook extends AbstractAction
{
    public function getFunction(...$args)
    {
        ComponentCategoryHelper::pruneRecorded();
    }
}
