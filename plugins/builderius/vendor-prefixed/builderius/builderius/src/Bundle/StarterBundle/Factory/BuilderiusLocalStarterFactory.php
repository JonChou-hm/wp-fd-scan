<?php

namespace Builderius\Bundle\StarterBundle\Factory;

use Builderius\Bundle\StarterBundle\Model\BuilderiusStarter;

class BuilderiusLocalStarterFactory
{
    /**
     * The bundle's Resources folder, located from this file rather than from
     * `plugins/builderius/`: the package can sit anywhere inside the plugin that ships it.
     */
    private static function getResourcesPath(): string
    {
        return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'Resources';
    }

    public function createStarter(array $arguments): BuilderiusStarter
    {
        $relReleaseUrl = $arguments[BuilderiusStarter::RELEASE_URL_FIELD];
        $relThumbnailUrl = $arguments[BuilderiusStarter::THUMBNAIL_URL_FIELD];
        if (str_starts_with($relReleaseUrl, 'starters')) {
            $basePath = self::getResourcesPath();
            $releaseUrl = $basePath . DIRECTORY_SEPARATOR . ltrim($relReleaseUrl, DIRECTORY_SEPARATOR);
            $arguments[BuilderiusStarter::RELEASE_URL_FIELD] = $releaseUrl;
        }
        if ($relThumbnailUrl && str_starts_with($relThumbnailUrl, 'starters')) {
            $baseUrl = plugins_url('Resources', dirname(__DIR__) . '/BuilderiusStarterBundle.php');
            $thumbnailUrl = $baseUrl . DIRECTORY_SEPARATOR . ltrim($relThumbnailUrl, DIRECTORY_SEPARATOR);
            $arguments[BuilderiusStarter::THUMBNAIL_URL_FIELD] = $thumbnailUrl;
        }

        return new BuilderiusStarter($arguments);
    }
}
