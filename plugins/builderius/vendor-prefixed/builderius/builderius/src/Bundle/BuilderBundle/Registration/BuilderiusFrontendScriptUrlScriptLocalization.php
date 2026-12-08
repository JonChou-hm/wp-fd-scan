<?php

namespace Builderius\Bundle\BuilderBundle\Registration;

use Builderius\Swoop\Bundle\AssetBundle\Model\Script;
use Builderius\Swoop\Bundle\AssetBundle\Path\AssetPathProviderInterface;

class BuilderiusFrontendScriptUrlScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const OBJECT_NAME = 'builderiusFrontend';
    const PROPERTY_NAME = 'scriptUrl';

    public function __construct(private AssetPathProviderInterface $pathProvider, private string $version)
    {
    }

    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        $script = new Script([
            Script::SOURCE_FIELD => 'builderius:webcomponents/frontend.js'
        ]);
        $url = $this->pathProvider->getAssetPath($script);

        return sprintf("%s?ver=%s", $url, $this->version);
    }
}
