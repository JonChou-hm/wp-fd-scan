<?php

namespace Builderius\Bundle\DeliverableBundle\Registration;

use Builderius\Bundle\BuilderBundle\Registration\AbstractBuilderiusBuilderScriptLocalization;

class BuilderiusReleasesPageUrlScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'releasesPageUrl';

    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        global $_parent_pages;

        if (!isset($_parent_pages['builderius-releases'])) {
            $_parent_pages['builderius-releases'] = 'builderius-releases';
        }

        return menu_page_url('builderius-releases', false);
    }
}
