<?php

namespace Builderius\Bundle\TemplateBundle\Hook;

use Builderius\Bundle\TemplateBundle\Location\Provider\AvailablePagesProvider;
use Builderius\Bundle\TemplateBundle\Location\Provider\AvailablePostsProvider;
use Builderius\Bundle\TemplateBundle\Provider\Applicant\BuilderiusTemplateApplicantsProvider;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;

class BuilderiusCacheClearOnPluginDeactivationHook extends AbstractAction
{
    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        wp_cache_delete(BuilderiusTemplateApplicantsProvider::CACHE_KEY);
        wp_cache_delete(AvailablePagesProvider::CACHE_KEY);
        wp_cache_delete(AvailablePostsProvider::CACHE_KEY);
    }
}