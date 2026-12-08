<?php

namespace Builderius\Bundle\BuilderBundle\Hook;

use Builderius\Swoop\Bundle\HookBundle\Model\AbstractFilter;

/**
 * In the builder and its canvas, a Builderius asset's URL carries its file's modification
 * time: `?ver=<plugin version>.<mtime>`.
 *
 * The assets are versioned with the plugin version only, so a rebuilt file keeps its URL and
 * the browser goes on running its cached copy; the canvas (an iframe) even survives a hard
 * reload of the builder that way. With the file time in the URL every build is fetched anew.
 * The site's own front end is left as it is.
 *
 * Hooked on script_loader_src and style_loader_src (services.yml).
 */
class BuilderAssetVersionHook extends AbstractFilter
{
    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        $src = $args[0];

        if (!is_string($src) || '' === $src || !$this->isBuilderRequest()) {
            return $src;
        }

        $contentUrl = content_url();
        $path = strtok($src, '?');

        if (false === $path || 0 !== strpos($path, $contentUrl . '/plugins/builderius')) {
            return $src;
        }

        $file = WP_CONTENT_DIR . substr($path, strlen($contentUrl));
        $mtime = is_file($file) ? filemtime($file) : false;

        if (!$mtime) {
            return $src;
        }

        $query = (string) wp_parse_url($src, PHP_URL_QUERY);
        parse_str($query, $params);
        $version = isset($params['ver']) && '' !== $params['ver'] ? $params['ver'] : '0';

        return add_query_arg('ver', rawurlencode($version . '.' . $mtime), $src);
    }

    /**
     * The builder page (?builderius) or its canvas (?builderius_inner_preview).
     *
     * @return bool
     */
    private function isBuilderRequest(): bool
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only, no action taken
        return isset($_GET['builderius']) || isset($_GET['builderius_inner_preview']);
    }
}
