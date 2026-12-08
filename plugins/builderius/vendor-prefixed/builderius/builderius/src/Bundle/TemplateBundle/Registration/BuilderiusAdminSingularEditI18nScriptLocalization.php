<?php

namespace Builderius\Bundle\TemplateBundle\Registration;

use Builderius\Bundle\BuilderBundle\Registration\AbstractBuilderiusBuilderScriptLocalization;

class BuilderiusAdminSingularEditI18nScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'i18n';

    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        return [
            'editInBuilderius' => __('Edit with Builderius', 'builderius'),
            'deleteBuilderiusPage' => __('Delete Builderius Page', 'builderius'),
            'templateHasBeenDeleted' => __('Builderius page template has been deleted for this page.', 'builderius'),
            'templateHasBeenCreated' => __('Builderius page template has been created.', 'builderius')
        ];
    }
}
