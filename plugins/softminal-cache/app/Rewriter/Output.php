<?php

namespace SoftminalCache\App\Rewriter;

use SoftminalCache\App\Check\SelfCheck;
use SoftminalCache\App\Core\Compat;
use SoftminalCache\App\Core\SafeMode;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Holds the finished page until WordPress is done, runs the rewriter over it
 * and sends the result. It starts after the cache writer's buffer, so the
 * cache stores the optimised page. With no passes registered it does nothing.
 */
final class Output
{
    /** Pages larger than this are sent as they are. */
    const MAX_BYTES = 4194304;

    private HtmlRewriter $rewriter;
    private string $buffer = '';

    public function __construct(HtmlRewriter $rewriter)
    {
        $this->rewriter = $rewriter;
    }

    public function init(): void
    {
        // The cache writer starts at priority 0; this must be the inner buffer.
        add_action('template_redirect', [$this, 'start'], 1);
    }

    public function start(): void
    {
        if (!$this->rewriter->hasPasses() || !$this->eligible()) {
            return;
        }

        ob_start([$this, 'handle']);
    }

    /** Output-buffer callback: hold everything until the final chunk, then rewrite. */
    public function handle(string $chunk, int $phase): string
    {
        $this->buffer .= $chunk;
        if (!($phase & PHP_OUTPUT_HANDLER_FINAL)) {
            return '';
        }

        $html = $this->buffer;
        $this->buffer = '';

        return $this->rewrite($html);
    }

    /** Front-end HTML pages only, and never in Safe Mode. */
    private function eligible(): bool
    {
        $skip = is_admin() || wp_doing_ajax() || wp_doing_cron()
            || (defined('REST_REQUEST') && REST_REQUEST)
            || (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST)
            || is_feed() || is_robots() || is_trackback() || is_embed()
            || is_preview() || is_customize_preview()
            || Compat::builderRequest() !== null;
        // Safe Mode stops the optimisations, but the self-check still needs its collector in the page.
        if ($skip || (SafeMode::active() && SelfCheck::probeToken() === null)) {
            return false;
        }

        /**
         * Return false to leave the current page unoptimised.
         *
         * @param bool $rewrite
         */
        return (bool) apply_filters('softminal_cache_rewrite', true);
    }

    private function rewrite(string $html): string
    {
        if (strlen($html) > self::MAX_BYTES || stripos($html, '<html') === false || !$this->isHtmlResponse()) {
            return $html;
        }

        try {
            return $this->rewriter->rewrite($html, new Context(trailingslashit(home_url()), is_user_logged_in()));
        } catch (\Throwable $error) {
            return $html;
        }
    }

    private function isHtmlResponse(): bool
    {
        foreach (headers_list() as $header) {
            if (stripos($header, 'content-type:') === 0 && stripos($header, 'text/html') === false) {
                return false;
            }
        }

        return true;
    }
}
