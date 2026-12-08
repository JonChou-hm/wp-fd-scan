<?php
namespace OwnerTrail\Scan;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Api\SvnLogClient;
use OwnerTrail\Model\Snapshot;

final class InventoryCollector
{
    /** @var array */
    private $installed;

    /** @param array $installedPlugins The array shape returned by get_plugins(). */
    public function __construct(array $installedPlugins)
    {
        $this->installed = $installedPlugins;
    }

    /** @return array<string, array{file:string, name:string, version:string, origin_hint:string|null}> */
    public function collect(): array
    {
        $collected = array();

        foreach ($this->installed as $file => $data) {
            $slug = self::slugFromFile((string) $file);
            if ($slug === null) {
                continue;
            }

            $data = is_array($data) ? $data : array();

            $collected[$slug] = array(
                'file' => (string) $file,
                'name' => isset($data['Name']) ? (string) $data['Name'] : '',
                'version' => isset($data['Version']) ? (string) $data['Version'] : '',
                'origin_hint' => self::originHint($data),
            );
        }

        return $collected;
    }

    /**
     * Single-file plugins whose wordpress.org slug is not their file name.
     * Hello Dolly ships with WordPress as hello.php but is listed as hello-dolly.
     */
    const DIRECTORY_SLUGS = array('hello.php' => 'hello-dolly');

    /**
     * A plugin's folder (or single file) name as it is on disk. wordpress.org
     * slugs are lowercase with hyphens, but premium plugins are not:
     * js_composer (WPBakery), LayerSlider. Those are plugins all the same;
     * they are simply never looked up on wordpress.org.
     */
    const LOCAL_SLUG = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,119}$/';

    public static function isLocalSlug(string $slug): bool
    {
        return (bool) preg_match(self::LOCAL_SLUG, $slug) && strpos($slug, '..') === false;
    }

    public static function slugFromFile(string $pluginFile): ?string
    {
        if ($pluginFile === '') {
            return null;
        }
        if (isset(self::DIRECTORY_SLUGS[$pluginFile])) {
            return self::DIRECTORY_SLUGS[$pluginFile];
        }

        $slug = strpos($pluginFile, '/') === false
            ? basename($pluginFile, '.php')
            : substr($pluginFile, 0, strpos($pluginFile, '/'));

        return self::isLocalSlug($slug) ? $slug : null;
    }

    public static function originHint(array $pluginData): ?string
    {
        $uri = isset($pluginData['UpdateURI']) ? trim((string) $pluginData['UpdateURI']) : '';
        if ($uri === '') {
            return null;
        }

        $host = strtolower((string) wp_parse_url($uri, PHP_URL_HOST));
        if ($host === '' && strpos($uri, 'w.org/') === 0) {
            return null;
        }

        if ($host === 'wordpress.org' || $host === 'w.org' || substr($host, -14) === '.wordpress.org') {
            return null;
        }

        return Snapshot::ORIGIN_PREMIUM;
    }
}
