<?php

namespace Builderius\Bundle\TemplateBundle\Registration;

use Builderius\Bundle\BuilderBundle\Registration\AbstractBuilderiusBuilderScriptLocalization;

class BuilderiusAdminSingularEditIsPostsPageScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'isPostsPage';

    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        $owner = get_the_ID();
        return (int)get_option('page_for_posts') === $owner;
    }
}
