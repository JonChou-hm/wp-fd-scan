<?php
namespace OwnerTrail\Integrity;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

/**
 * The zips a part of the site has been verified against: the vendor's zip
 * an owner uploaded, or a wordpress.org theme's official one.
 *
 * One manifest per part, for one version: an update makes the old zip
 * useless, so get() answers only for the version it was made for. The
 * summaries live in one small option; each file list lives in an option of
 * its own, neither loaded on every page, so a 5,000-file theme costs
 * nothing until the code check asks for it.
 */
final class ManifestStore
{
    const INDEX_OPTION = 'ownertrail_manifests';
    const FILES_PREFIX = 'ownertrail_manifest_';

    const SOURCE_VENDOR = 'vendor';
    const SOURCE_WORDPRESS = 'wordpress.org';

    /**
     * @param string $component a code-check part: "plugin:<slug>", "theme:<stylesheet>"...
     * @param string $source    SOURCE_VENDOR or SOURCE_WORDPRESS
     * @param array  $manifest  ZipManifest::fromZip()'s array
     * @param array  $meta      what to show about it: file name, user id, time
     */
    public function put(string $component, string $version, string $source, array $manifest, array $meta): void
    {
        if (!in_array($source, array(self::SOURCE_VENDOR, self::SOURCE_WORDPRESS), true)) {
            throw new \InvalidArgumentException('Unknown manifest source.');
        }
        $files = isset($manifest['files']) && is_array($manifest['files']) ? $manifest['files'] : array();
        update_option(self::filesOption($component), array('component' => $component, 'version' => $version, 'files' => $files), false);
        $index = $this->all();
        $index[$component] = array(
            'source' => $source,
            'version' => $version,
            'meta' => $meta + array('root' => isset($manifest['root']) ? (string) $manifest['root'] : ''),
            'count' => count($files),
        );
        update_option(self::INDEX_OPTION, $index, false);
    }

    /** @return array{source: string, version: string, meta: array, files: array}|null only for the version it was made for */
    public function get(string $component, string $version): ?array
    {
        $index = $this->all();
        if (!isset($index[$component]) || $index[$component]['version'] !== $version) {
            return null;
        }
        $stored = get_option(self::filesOption($component), array());
        // The file list must be the one the summary describes: same part, same version.
        if (!is_array($stored) || !isset($stored['component'], $stored['version'], $stored['files'])
            || $stored['component'] !== $component || $stored['version'] !== $version || !is_array($stored['files'])) {
            return null;
        }

        return array(
            'source' => (string) $index[$component]['source'],
            'version' => $version,
            'meta' => $index[$component]['meta'],
            'files' => $stored['files'],
        );
    }

    public function delete(string $component): void
    {
        delete_option(self::filesOption($component));
        $index = $this->all();
        if (isset($index[$component])) {
            unset($index[$component]);
            update_option(self::INDEX_OPTION, $index, false);
        }
    }

    /** @return array<string, array{source: string, version: string, meta: array, count: int}> part => summary, never the file lists */
    public function all(): array
    {
        $index = get_option(self::INDEX_OPTION, array());
        if (!is_array($index)) {
            return array();
        }

        return array_filter($index, static function ($row): bool {
            return is_array($row) && isset($row['source'], $row['version']) && is_string($row['version']) && isset($row['meta']) && is_array($row['meta']);
        });
    }

    /** md5 keeps any part key inside the option-name length limit. */
    private static function filesOption(string $component): string
    {
        return self::FILES_PREFIX . md5($component);
    }
}
