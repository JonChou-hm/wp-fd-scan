<?php

namespace Builderius\Bundle\BuilderBundle\Registration;

class BuilderiusStaticPagesUrlScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'staticPagesUrl';

    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        return admin_url('edit.php?post_type=page');
    }
}
