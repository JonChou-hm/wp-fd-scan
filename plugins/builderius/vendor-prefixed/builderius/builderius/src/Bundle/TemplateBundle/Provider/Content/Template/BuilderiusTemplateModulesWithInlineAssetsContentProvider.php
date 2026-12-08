<?php

namespace Builderius\Bundle\TemplateBundle\Provider\Content\Template;

use Builderius\Swoop\Bundle\AssetBundle\Model\AssetAwareInterface;

class BuilderiusTemplateModulesWithInlineAssetsContentProvider extends BuilderiusTemplateModulesWithAssetsContentProvider
{
    const CONTENT_TYPE = 'modulesWithInlineAssets';

    const CONTENT_EXTRA_TYPE = 'html';

    protected function checkAssets(AssetAwareInterface $module): bool
    {
        return !empty($module->getInlineAssets());
    }
}