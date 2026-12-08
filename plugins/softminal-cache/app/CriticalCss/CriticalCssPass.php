<?php

namespace SoftminalCache\App\CriticalCss;

use SoftminalCache\App\Rewriter\Assets;
use SoftminalCache\App\Rewriter\Context;
use SoftminalCache\App\Rewriter\ExclusionList;
use SoftminalCache\App\Rewriter\Html\Document;
use SoftminalCache\App\Rewriter\Html\Tag;
use SoftminalCache\App\Rewriter\HtmlRewriter;
use SoftminalCache\App\Rewriter\Pass;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Applies the CSS the browser generator stored for this kind of page.
 *
 * - Remove unused CSS: each stylesheet of this site that was generated is replaced, in place, by its
 *   used copy; the full original stays in the page as `media="print"` and is switched on at the
 *   visitor's first interaction, so anything the samples missed is styled as soon as someone scrolls.
 * - Critical CSS: the first screen's rules are inlined, and every stylesheet loads without holding the
 *   page back (`media="print"` and `onload`, with a `<noscript>` copy).
 *
 * A page with a stylesheet of this site that the generator never saw (a plugin was updated, a block
 * adds its own file) is left exactly as it is, and the screen asks to generate again: stored CSS is
 * never applied to a page it does not fit.
 */
final class CriticalCssPass implements Pass
{
    /** @var array<string, mixed> */
    private array $options;

    /** @var list<string> */
    private array $hosts;

    /** @var callable(): ?string */
    private $template;

    /** @var callable(string): ?array<string, mixed> */
    private $entry;

    /** @var callable(string): string */
    private $critical;

    /** @var callable(string): void */
    private $mismatch;

    /** @var callable(string): bool */
    private $local;

    /**
     * @param array<string, mixed> $options Cleaned settings of the CSS module.
     * @param list<string>         $hosts   Hosts this site answers on.
     * @param array<string, callable> $data Replaceable in tests: template, entry, critical, mismatch, local.
     */
    public function __construct(array $options, array $hosts, array $data = [])
    {
        $this->options  = $options;
        $this->hosts    = $hosts;
        $this->template = $data['template'] ?? [CriticalCss::class, 'currentTemplate'];
        $this->entry    = $data['entry'] ?? [CriticalCss::class, 'entry'];
        $this->critical = $data['critical'] ?? [CriticalCss::class, 'critical'];
        $this->mismatch = $data['mismatch'] ?? [CriticalCss::class, 'noteMismatch'];
        $this->local    = $data['local'] ?? fn(string $href): bool => Assets::localFile($href, ['css'], $this->hosts) !== null;
    }

    public function id(): string
    {
        return 'critical-css';
    }

    public function phase(): int
    {
        return HtmlRewriter::PHASE_CSS;
    }

    public function process(Document $document, Context $context): void
    {
        $key = ($this->template)();
        if ($key === null) {
            return;
        }
        $entry = ($this->entry)($key);
        if (!is_array($entry)) {
            return;
        }

        $links = [];
        foreach ($document->tags('link') as $tag) {
            if ($this->isStylesheet($tag) && !$tag->inNoscript() && !$tag->inTemplate()) {
                $links[] = $tag;
            }
        }
        if ($links === []) {
            return;
        }

        $home   = $context->homeUrl();
        $sheets = (array) ($entry['sheets'] ?? []);
        foreach ($links as $tag) {
            $href = CriticalCss::normalize((string) $tag->attr('href'), $home);
            if (!isset($sheets[$href]) && !$this->excluded($tag) && ($this->local)($href)) {
                ($this->mismatch)($key);

                return;
            }
        }

        if (!empty($this->options['unused']) && $sheets !== []) {
            $this->useUsedCopies($document, $links, $sheets, $home);

            return;
        }
        if (!empty($this->options['critical'])) {
            $css = ($this->critical)($key);
            if ($css !== '') {
                $this->inlineCritical($links, $css);
            }
        }
    }

    /**
     * @param list<Tag>                  $links
     * @param array<array-key, mixed>    $sheets
     */
    private function useUsedCopies(Document $document, array $links, array $sheets, string $home): void
    {
        $swapped = 0;
        foreach ($links as $tag) {
            $href  = CriticalCss::normalize((string) $tag->attr('href'), $home);
            $sheet = $sheets[$href] ?? null;
            if (!is_array($sheet) || $this->excluded($tag) || $this->deferredAlready($tag)) {
                continue;
            }
            $media = trim((string) $tag->attr('media'));
            // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- Swaps a stylesheet in place inside the finished page
            $tag->insertBefore('<link rel="stylesheet" id="' . htmlspecialchars(trim((string) $tag->attr('id')) . '-used', ENT_QUOTES) . '" href="' . htmlspecialchars((string) $sheet['file'], ENT_QUOTES) . '"'
                . ($media !== '' ? ' media="' . htmlspecialchars($media, ENT_QUOTES) . '"' : '') . '>');
            $tag->setAttr('data-smc-media', $media !== '' ? $media : 'all');
            $tag->setAttr('media', 'print');
            ++$swapped;
        }
        if ($swapped > 0) {
            $document->appendToBody(self::fullCssLoader());
        }
    }

    /**
     * @param list<Tag> $links
     */
    private function inlineCritical(array $links, string $css): void
    {
        $first = null;
        foreach ($links as $tag) {
            if ($this->excluded($tag) || $this->deferredAlready($tag)) {
                continue;
            }
            if ($first === null && $tag->inHead()) {
                $first = $tag;
            }
            $media = trim((string) $tag->attr('media'));
            $media = $media !== '' ? $media : 'all';
            $tag->insertAfter('<noscript>' . $tag->html() . '</noscript>');
            $tag->setAttr('media', 'print');
            $tag->setAttr('onload', 'this.media=' . (string) wp_json_encode($media) . ';this.onload=null');
        }
        if ($first !== null) {
            $first->insertBefore('<style id="softminal-cache-critical">' . CriticalCss::cleanCss($css) . '</style>');
        }
    }

    /** Switches the full stylesheets on at the first sign of a visitor (or at once for the self-check). */
    public static function fullCssLoader(): string
    {
        return '<script id="softminal-cache-full-css" data-no-delay>(function(){var d=document,e=["scroll","mousemove","touchstart","keydown","click","wheel"],done=0;'
            . 'function go(){if(done)return;done=1;e.forEach(function(n){removeEventListener(n,go,{passive:true})});'
            . 'd.querySelectorAll("link[data-smc-media]").forEach(function(l){l.media=l.getAttribute("data-smc-media")})}'
            . 'e.forEach(function(n){addEventListener(n,go,{passive:true})})})();</script>';
    }

    private function isStylesheet(Tag $tag): bool
    {
        $rel = preg_split('/\s+/', strtolower(trim((string) $tag->attr('rel')))) ?: [];

        return in_array('stylesheet', $rel, true) && !in_array('alternate', $rel, true) && trim((string) $tag->attr('href')) !== '';
    }

    /** A print stylesheet, or one another tool already loads late. */
    private function deferredAlready(Tag $tag): bool
    {
        return strtolower(trim((string) $tag->attr('media'))) === 'print' || $tag->hasAttr('onload');
    }

    private function excluded(Tag $tag): bool
    {
        return ExclusionList::matches((array) ($this->options['exclusions'] ?? []), (string) $tag->attr('href'), (string) $tag->attr('id'));
    }
}
