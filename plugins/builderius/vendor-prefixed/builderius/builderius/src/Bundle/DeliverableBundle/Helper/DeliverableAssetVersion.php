<?php

namespace Builderius\Bundle\DeliverableBundle\Helper;

use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableInterface;

/**
 * The `?ver=` on a published CSS or JS file.
 *
 * Generated asset file names are stable - `global.css`, `<slug>-<type>.css`,
 * `<prefix>-<snippet>.js` - and are overwritten in place, so the query string is
 * the only thing telling a browser or a CDN that the bytes behind a URL have
 * changed. Six listeners each built it, from the release, with the same six
 * lines:
 *
 *     $combined = $release->getCreatedAt();
 *     $tags = $release->getTags();
 *     if (!empty($tags)) {
 *         $combined = $combined . '|' . implode('|', $tags);
 *         $prefix = md5($combined);
 *     }
 *     // $release->getVersion() . ($prefix ? '-' . $prefix : '')
 *
 * Which describes the release, and the release is the thing that does not change
 * when the assets do. Publishing a commit group - the Publish button in the
 * builder - reuses one rolling release post and leaves its title, date and `auto`
 * tag exactly as they were, so every publish rewrote global.css and every
 * component's CSS under a `ver` that never moved. Behind a CDN, or in a browser
 * that still had the file, the old stylesheet stayed. And with no tags at all
 * there is no md5 either, so two untagged releases both called "1.0" were
 * indistinguishable.
 *
 * The version now follows the FILE. `<release version>-<first 8 of its md5>`:
 * still legible, still tied to the release a visitor is being served, and it
 * moves exactly when the bytes do.
 *
 * Not the modification time, which is the obvious cheaper answer and is wrong
 * here. Publishing rewrites all of these files whether or not their content
 * changed, and the JS writers delete and rewrite a whole directory, so mtime
 * changes on every publish - which would make every visitor re-download every
 * asset after any publish. A hash is the only thing that distinguishes "rewritten"
 * from "different".
 *
 * The read it costs is a few hundred microseconds for a file of this size, on
 * requests that are already rendering a page from scratch - a cache hit never
 * reaches here, because the boot service has answered and exited long before.
 */
final class DeliverableAssetVersion
{
    /**
     * How much of the hash goes in the URL. Eight hex digits is four billion
     * values, against a handful of versions of one file; a collision would mean
     * one stale asset, not a broken site.
     */
    private const HASH_LENGTH = 8;

    /**
     * @param BuilderiusDeliverableInterface|null $release the published release
     * @param string $path absolute path of the generated file
     */
    public static function forFile($release, string $path): string
    {
        $version = $release instanceof BuilderiusDeliverableInterface
            ? (string)$release->getVersion()
            : '';

        // No file is not an error worth a different answer: the callers all check
        // for it themselves, and one of them is mid-way through having the file
        // generated. Falling back to the release version is what they did before.
        $hash = is_file($path) ? @md5_file($path) : false;
        if ($hash === false) {
            return $version;
        }

        return $version . '-' . substr($hash, 0, self::HASH_LENGTH);
    }
}
