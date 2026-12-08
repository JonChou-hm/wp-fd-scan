<?php

namespace Builderius\Swoop\Bundle\AssetBundle\Path\Chain\Element;

use InvalidArgumentException;
use Builderius\Swoop\Bundle\AssetBundle\Model\AssetInterface;
use Builderius\Swoop\Bundle\AssetBundle\Model\ScriptInterface;
use Builderius\Swoop\Bundle\AssetBundle\Model\StyleInterface;
use Builderius\Symfony\Component\DependencyInjection\ContainerInterface;
class PluginAssetPathProvider extends AbstractAssetPathProviderChainElement
{
    const BASE_FOLDER = 'plugins';
    /**
     * @var ContainerInterface|null
     */
    private $container;
    /**
     * Read at call time rather than compiled in: a package's URL depends on the site
     * URL, and the compiled container outlives a change of it.
     *
     * @param ContainerInterface $container
     */
    public function setContainer(ContainerInterface $container)
    {
        $this->container = $container;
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
        $packageUrl = $this->getPackageAssetUrl($asset, $subFolder);
        if ($packageUrl !== null) {
            return $packageUrl;
        }
        $base_url = untrailingslashit(get_site_url(null, sprintf('/wp-content/%s/', static::BASE_FOLDER)));
        $plugins_path = sprintf('%swp-content/%s', ABSPATH, static::BASE_FOLDER);
        if ($asset->getSource() && (strpos($asset->getSource(), ':') !== \false && strpos($asset->getSource(), 'http://') === \false && strpos($asset->getSource(), 'https://') === \false)) {
            $assetPathParts = explode(':', $asset->getSource());
            $relativePath = sprintf('%s/assets/%s/%s', $assetPathParts[0], $subFolder, $assetPathParts[1]);
            $absolutePath = sprintf('%s/%s', $plugins_path, $relativePath);
        } else {
            $absolutePath = '';
        }
        if (file_exists($absolutePath)) {
            return sprintf('%s/%s', $base_url, $relativePath);
        } elseif ($this->getSuccessor()) {
            return $this->getSuccessor()->getAssetPath($asset);
        }
        return null;
    }
    /**
     * `package:file` for a plugin assembled from packages: the prefix names a package, and
     * the plugin keeps that package's built files in its own `assets/<package>` folder.
     *
     * @param AssetInterface $asset
     * @param string $subFolder
     * @return string|null
     */
    private function getPackageAssetUrl(AssetInterface $asset, string $subFolder): ?string
    {
        $source = $asset->getSource();
        if (!$this->container || !$source || strpos($source, ':') === \false || strpos($source, 'http://') !== \false || strpos($source, 'https://') !== \false) {
            return null;
        }
        $packages = $this->container->get('kernel')->getPackages();
        [$packageName, $file] = explode(':', $source, 2);
        if (!isset($packages[$packageName])) {
            return null;
        }
        $package = $packages[$packageName];
        if (!isset($package['assets_path'], $package['assets_url'])) {
            return null;
        }
        $relativePath = sprintf('%s/%s', $subFolder, $file);
        if (!file_exists(sprintf('%s/%s', $package['assets_path'], $relativePath))) {
            return null;
        }
        return sprintf('%s/%s', untrailingslashit($package['assets_url']), $relativePath);
    }
}
