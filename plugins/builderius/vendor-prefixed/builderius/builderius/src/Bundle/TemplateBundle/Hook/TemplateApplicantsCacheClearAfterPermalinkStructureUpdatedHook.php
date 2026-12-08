<?php

namespace Builderius\Bundle\TemplateBundle\Hook;

use Builderius\Bundle\TemplateBundle\Provider\Applicant\BuilderiusTemplateApplicantsProvider;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;

class TemplateApplicantsCacheClearAfterPermalinkStructureUpdatedHook extends AbstractAction
{
    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        $optionName = $args[0];
        $oldValue = $args[1];
        $newValue = $args[2];
        if ($optionName === 'permalink_structure' && $oldValue !== $newValue) {
            $cache = wp_cache_get(BuilderiusTemplateApplicantsProvider::CACHE_KEY);
            if (false !== $cache && is_array($cache)) {
                wp_cache_delete(BuilderiusTemplateApplicantsProvider::CACHE_KEY);
            }
        }
    }
}