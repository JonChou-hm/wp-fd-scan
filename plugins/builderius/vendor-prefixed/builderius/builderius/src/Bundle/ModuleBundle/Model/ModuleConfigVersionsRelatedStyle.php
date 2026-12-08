<?php

namespace Builderius\Bundle\ModuleBundle\Model;

use Builderius\Swoop\Bundle\AssetBundle\Model\Style;

class ModuleConfigVersionsRelatedStyle extends Style implements ModuleConfigVersionsRelatedAssetInterface
{
    const CONFIG_VERSIONS_FIELD = 'config_versions';

    public function getConfigVersions(): array
    {
        return $this->get(self::CONFIG_VERSIONS_FIELD);
    }
}