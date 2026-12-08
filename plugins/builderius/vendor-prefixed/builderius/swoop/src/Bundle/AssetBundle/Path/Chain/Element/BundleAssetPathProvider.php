<?php

namespace Builderius\Swoop\Bundle\AssetBundle\Path\Chain\Element;

use InvalidArgumentException;
use Builderius\Swoop\Bundle\AssetBundle\Model\AssetInterface;
use Builderius\Swoop\Bundle\AssetBundle\Model\ScriptInterface;
use Builderius\Swoop\Bundle\AssetBundle\Model\StyleInterface;
use Builderius\Symfony\Component\DependencyInjection\ContainerInterface;
class BundleAssetPathProvider extends AbstractAssetPathProviderChainElement
{
    private array $bundles = [];
    public function __construct(ContainerInterface $container)
    {
        $this->bundles = $container->get('kernel')->getBundles();
    }
    public function getAssetPath(AssetInterface $asset): ?string
    {
        $subFolder = null;
        if ($asset instanceof ScriptInterface) {
            $subFolder = 'js';
        } elseif ($asset instanceof StyleInterface) {
            $subFolder = 'css';
        }
        if ($subFolder === null) {
            throw new InvalidArgumentException('Not correct asset type');
        }
        $plugins_url = untrailingslashit(plugins_url('/'));
        $plugins_path = ABSPATH . 'wp-content/plugins';
        $assetPathParts = explode(':', $asset->getSource());
        if (isset($this->bundles[$assetPathParts[0]])) {
            $bundleFullPath = $this->bundles[$assetPathParts[0]]->getPath();
            $bundleRelativePath = explode('plugins/', $bundleFullPath)[1];
            $relativePath = sprintf('%s/Resources/assets/%s/%s', $bundleRelativePath, $subFolder, $assetPathParts[1]);
            $absolutePath = sprintf('%s/%s', $plugins_path, $relativePath);
            if (file_exists($absolutePath)) {
                return sprintf('%s/%s', $plugins_url, $relativePath);
            } elseif ($this->getSuccessor()) {
                return $this->getSuccessor()->getAssetPath($asset);
            }
            return null;
        } elseif ($this->getSuccessor()) {
            return $this->getSuccessor()->getAssetPath($asset);
        }
        return null;
    }
}
