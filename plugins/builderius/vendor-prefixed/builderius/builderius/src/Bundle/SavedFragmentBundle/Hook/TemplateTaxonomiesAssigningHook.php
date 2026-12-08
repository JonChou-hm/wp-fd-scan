<?php

namespace Builderius\Bundle\SavedFragmentBundle\Hook;

use Builderius\Bundle\SavedFragmentBundle\Registration\BuilderiusSavedFragmentPostType;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTechnologyTaxonomy;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;

class TemplateTaxonomiesAssigningHook extends AbstractAction
{
    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        register_taxonomy_for_object_type(
            BuilderiusTemplateTechnologyTaxonomy::NAME,
            BuilderiusSavedFragmentPostType::POST_TYPE
        );
    }
}