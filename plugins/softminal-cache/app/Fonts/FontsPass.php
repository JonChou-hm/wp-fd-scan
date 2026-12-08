<?php

namespace SoftminalCache\App\Fonts;

use SoftminalCache\App\Rewriter\Context;
use SoftminalCache\App\Rewriter\Html\Document;
use SoftminalCache\App\Rewriter\Html\Tag;
use SoftminalCache\App\Rewriter\HtmlRewriter;
use SoftminalCache\App\Rewriter\Pass;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The fonts pass.
 *
 * A Google Fonts stylesheet link is replaced by this site's own copy once that copy exists. Until
 * then the page keeps Google's link (and asks for the copy), so a page is never held up or broken.
 * `font-display: swap` is added to Google links that do not say, and to inline `@font-face` rules.
 * The main local fonts get a preload link, and the connections to Google that are no longer needed
 * are dropped.
 */
final class FontsPass implements Pass
{
    /** @var array<string, mixed> */
    private array $options;

    /** @var callable(string, bool): ?array{url: string, preload: list<string>} */
    private $local;

    /** @var callable(string): void */
    private $queue;

    /**
     * @param array<string, mixed> $options Cleaned settings of the Fonts module.
     * @param array{local?: callable(string, bool): ?array{url: string, preload: list<string>}, queue?: callable(string): void} $files Replaceable in tests.
     */
    public function __construct(array $options, array $files = [])
    {
        $this->options = $options;
        $this->local   = $files['local'] ?? [GoogleFonts::class, 'local'];
        $this->queue   = $files['queue'] ?? [GoogleFonts::class, 'queue'];
    }

    public function id(): string
    {
        return 'fonts';
    }

    public function phase(): int
    {
        return HtmlRewriter::PHASE_FONTS;
    }

    public function process(Document $document, Context $context): void
    {
        $swap        = !empty($this->options['swap']);
        $localOn     = !empty($this->options['local_google']);
        $preload     = $localOn && !empty($this->options['preload']);
        $stillGoogle = false;
        $moved       = false;
        $preloaded   = [];

        foreach ($document->tags('link', 'style') as $tag) {
            if ($tag->inNoscript() || $tag->inTemplate()) {
                continue;
            }
            if ($tag->name() === 'style') {
                if ($swap) {
                    $this->inline($tag);
                }
                continue;
            }
            if (!$this->isStylesheet($tag)) {
                continue;
            }
            $canonical = GoogleFonts::canonical((string) $tag->attr('href'));
            if ($canonical === null) {
                continue;
            }

            $copy = $localOn ? ($this->local)($canonical, $swap) : null;
            if ($copy !== null) {
                $tag->setAttr('href', $copy['url']);
                $moved = true;
                if ($preload) {
                    foreach ($copy['preload'] as $font) {
                        if (!isset($preloaded[$font])) {
                            $preloaded[$font] = true;
                            $tag->insertBefore('<link rel="preload" href="' . htmlspecialchars($font, ENT_QUOTES) . '" as="font" type="font/woff2" crossorigin>');
                        }
                    }
                }
                continue;
            }

            $stillGoogle = true;
            if ($localOn) {
                ($this->queue)($canonical);
            }
            if ($swap && !GoogleFonts::hasDisplay($canonical)) {
                $tag->setAttr('href', $canonical . '&display=swap');
            }
        }

        if ($moved && !$stillGoogle) {
            $this->dropConnections($document);
        }
    }

    private function isStylesheet(Tag $tag): bool
    {
        $rel = preg_split('/\s+/', strtolower(trim((string) $tag->attr('rel')))) ?: [];

        return in_array('stylesheet', $rel, true) && !in_array('alternate', $rel, true);
    }

    /** Add `font-display: swap` to inline font rules that do not choose. */
    private function inline(Tag $tag): void
    {
        $css = $tag->content();
        if (strlen($css) <= 400000 && GoogleFonts::needsSwap($css)) {
            $tag->setContent(GoogleFonts::swap($css));
        }
    }

    /** Remove preconnect and dns-prefetch hints for Google's font hosts, which the page no longer uses. */
    private function dropConnections(Document $document): void
    {
        foreach ($document->tags('link') as $tag) {
            $rel = preg_split('/\s+/', strtolower(trim((string) $tag->attr('rel')))) ?: [];
            if (!array_intersect($rel, ['preconnect', 'dns-prefetch'])) {
                continue;
            }
            $href = (string) $tag->attr('href');
            $host = parse_url(strpos($href, '//') === 0 ? 'https:' . $href : $href, PHP_URL_HOST); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Plain PHP helper, no WordPress needed to read a host name
            $host = is_string($host) ? strtolower($host) : '';
            if ($host === GoogleFonts::CSS_HOST || $host === GoogleFonts::FILE_HOST) {
                $tag->remove();
            }
        }
    }
}
