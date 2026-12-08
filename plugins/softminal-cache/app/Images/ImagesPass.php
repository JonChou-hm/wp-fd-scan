<?php

namespace SoftminalCache\App\Images;

use SoftminalCache\App\Rewriter\Assets;
use SoftminalCache\App\Rewriter\Context;
use SoftminalCache\App\Rewriter\Html\Document;
use SoftminalCache\App\Rewriter\Html\Tag;
use SoftminalCache\App\Rewriter\HtmlRewriter;
use SoftminalCache\App\Rewriter\Pass;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The images pass.
 *
 * Lazy loading uses the browser's own `loading="lazy"`. An image or frame that already says how it
 * wants to load is left alone, except that the first few images of the page are made to load at
 * once (WordPress itself may have marked them lazy, which delays the largest picture on screen).
 * Missing width and height are read from the file on this site, so the page stops jumping as
 * images load. Opt out per image with `data-no-lazy`, `no-lazy` or `skip-lazy`.
 *
 * Also: a YouTube player becomes its picture and a play button until clicked (`srcdoc`, the player's
 * own address stays); an inline background image below the first images waits until its element
 * nears the screen (a class and a small observer, so the `style` itself is never changed); the main
 * image (the one WordPress marks `fetchpriority="high"`, or else the first large one) is preloaded;
 * and chosen sections get `content-visibility: auto` (lazy render).
 */
final class ImagesPass implements Pass
{
    const SIZED = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'];

    /** Files larger than this are not opened just to read their size. */
    const MAX_BYTES = 20971520;

    /** Smallest area (width × height, from the tag) of a main image when WordPress marked none; core uses the same. */
    const LCP_MIN_PIXELS = 50000;

    /** @var array<string, mixed> */
    private array $options;

    /** @var list<string> */
    private array $hosts;

    /** @var callable(string): ?array{0: int, 1: int} */
    private $measure;

    /** @var callable(string, string): ?string */
    private $copy;

    /**
     * @param array<string, mixed> $options Cleaned settings of the Images module, plus `formats` (the formats to serve).
     * @param list<string>         $hosts   Hosts this site answers on.
     * @param array{measure?: callable(string): ?array{0: int, 1: int}, copy?: callable(string, string): ?string} $files Replaceable in tests.
     */
    public function __construct(array $options, array $hosts, array $files = [])
    {
        $this->options = $options;
        $this->hosts   = $hosts;
        $this->measure = $files['measure'] ?? fn(string $src): ?array => $this->measureFile($src);
        $this->copy    = $files['copy'] ?? fn(string $src, string $format): ?string => $this->copyUrl($src, $format);
    }

    public function id(): string
    {
        return 'images';
    }

    public function phase(): int
    {
        return HtmlRewriter::PHASE_IMAGES;
    }

    public function process(Document $document, Context $context): void
    {
        $seen   = 0;
        $marked = null;
        $large  = null;
        foreach ($document->tags('img', 'iframe') as $tag) {
            if ($tag->inNoscript() || $tag->inTemplate() || $tag->inHead()) {
                continue;
            }
            if ($tag->name() === 'iframe') {
                $this->youtube($tag);
                $this->frame($tag);
                continue;
            }
            if (!empty($this->options['preload_lcp']) && !self::inline($tag) && (string) $tag->attr('src') !== '') {
                if ($marked === null && strtolower((string) $tag->attr('fetchpriority')) === 'high') {
                    $marked = $tag;
                } elseif ($large === null && (int) $tag->attr('width') * (int) $tag->attr('height') >= self::LCP_MIN_PIXELS && strtolower((string) $tag->attr('loading')) !== 'lazy') {
                    $large = $tag;
                }
            }

            if (!empty($this->options['dimensions'])) {
                $this->dimensions($tag);
            }
            if (!empty($this->options['formats']) && !$tag->inPicture() && !$tag->hasAttr('data-no-picture')) {
                $this->picture($tag, (array) $this->options['formats']);
            }
            // An image written into the page (a pixel, a placeholder) loads with it: it takes no "first images" slot.
            if (!empty($this->options['lazy']) && !$this->optedOut($tag) && !self::inline($tag)) {
                ++$seen;
                $this->lazy($tag, $seen <= (int) ($this->options['first'] ?? 2));
            }
        }

        if (!empty($this->options['backgrounds'])) {
            $this->backgrounds($document);
        }
        if (!empty($this->options['lazy_render'])) {
            $style = Media::renderStyle((array) ($this->options['render_selectors'] ?? []));
            if ($style !== '') {
                $document->appendToHead($style);
            }
        }
        $main = $marked ?? $large;
        if ($main !== null) {
            $this->preload($document, $main);
        }
    }

    /** Show a YouTube player as its picture and a play button; the real player loads on click. */
    private function youtube(Tag $tag): void
    {
        if (empty($this->options['youtube']) || $this->optedOut($tag) || $tag->hasAttr('srcdoc')) {
            return;
        }
        $src = (string) $tag->attr('src');
        $id  = Media::youtubeId($src);
        if ($id === null) {
            return;
        }
        $tag->setAttr('srcdoc', Media::youtubePreview($src, $id, trim((string) $tag->attr('title'))));
        // The click starts the video, which the frame must be allowed to do.
        $allow = trim((string) $tag->attr('allow'));
        if (stripos($allow, 'autoplay') === false) {
            $tag->setAttr('allow', ltrim($allow . '; autoplay', '; '));
        }
    }

    /**
     * Inline background images wait until their element nears the screen. The first ones (as many as
     * the "first images" setting) load at once, since a hero background is often the biggest thing on screen.
     */
    private function backgrounds(Document $document): void
    {
        $skip  = (int) ($this->options['first'] ?? 2);
        $found = 0;
        $lazy  = 0;
        foreach ($document->tags() as $tag) {
            if (!$tag->hasAttr('style') || $tag->inHead() || $tag->inNoscript() || $tag->inTemplate() || in_array($tag->name(), ['body', 'html'], true)) {
                continue;
            }
            if ($this->optedOut($tag) || !Media::hasLazyBackground((string) $tag->attr('style'))) {
                continue;
            }
            if (++$found <= $skip) {
                continue;
            }
            $class = trim((string) $tag->attr('class'));
            $tag->setAttr('class', ltrim($class . ' ' . Media::BG_CLASS));
            ++$lazy;
        }
        if ($lazy > 0 && $document->appendToBody(Media::backgroundLoader())) {
            $this->addToHeadStart($document, Media::backgroundHead());
        }
    }

    /** Preload the main image, in the smaller format when the page offers it, and let it load first. */
    private function preload(Document $document, Tag $tag): void
    {
        $src    = trim((string) $tag->attr('src'));
        $srcset = trim((string) $tag->attr('srcset'));
        $sizes  = trim((string) $tag->attr('sizes'));
        $type   = '';
        foreach ($tag->inPicture() || empty($this->options['formats']) ? [] : (array) $this->options['formats'] as $format) {
            $set = isset(Formats::MIME[(string) $format]) ? $this->copySet($src, $srcset, (string) $format) : null;
            if ($set !== null) {
                // The page now offers this format first, so the preload must ask for the same file.
                $type   = Formats::MIME[(string) $format];
                $srcset = $srcset === '' ? '' : $set;
                $src    = $srcset === '' ? $set : $src;
                break;
            }
        }
        foreach ($document->tags('link') as $link) {
            if (strtolower((string) $link->attr('rel')) === 'preload' && in_array((string) $link->attr('href'), [$src, (string) $tag->attr('src')], true)) {
                return;
            }
        }

        $esc  = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES);
        $link = '<link rel="preload" as="image" href="' . $esc($src) . '"'
            . ($srcset !== '' ? ' imagesrcset="' . $esc($srcset) . '"' : '')
            . ($srcset !== '' && $sizes !== '' ? ' imagesizes="' . $esc($sizes) . '"' : '')
            . ($type !== '' ? ' type="' . $esc($type) . '"' : '')
            . ' fetchpriority="high">';
        $this->addToHeadStart($document, $link);

        $tag->setAttr('fetchpriority', 'high');
        if (strtolower((string) $tag->attr('loading')) === 'lazy') {
            $tag->removeAttr('loading');
        }
    }

    /** Add markup early in <head>: before its first style, script or link, so the browser sees it first. */
    private function addToHeadStart(Document $document, string $html): void
    {
        foreach ($document->tags('link', 'style', 'script') as $first) {
            if ($first->inHead() && !$first->inNoscript()) {
                $first->insertBefore($html);

                return;
            }
        }
        $document->appendToHead($html);
    }

    /** Whether the image's only source is a `data:` URL (no real file behind it). */
    private static function inline(Tag $tag): bool
    {
        $src    = strtolower(trim((string) $tag->attr('src')));
        $srcset = strtolower(trim((string) $tag->attr('srcset')));

        return strpos($src, 'data:') === 0 && ($srcset === '' || strpos($srcset, 'data:') === 0);
    }

    private function lazy(Tag $tag, bool $aboveTheFold): void
    {
        if ((string) $tag->attr('src') === '' && (string) $tag->attr('srcset') === '') {
            return;
        }
        $loading = strtolower((string) $tag->attr('loading'));
        if ($aboveTheFold) {
            if ($loading === 'lazy') {
                $tag->removeAttr('loading');
            }

            return;
        }
        if ($loading === '' && strtolower((string) $tag->attr('fetchpriority')) !== 'high') {
            $tag->setAttr('loading', 'lazy');
        }
    }

    private function frame(Tag $tag): void
    {
        if (empty($this->options['iframes']) || $this->optedOut($tag) || $tag->hasAttr('loading')) {
            return;
        }
        $src = trim((string) $tag->attr('src'));
        if ($src !== '' && strpos($src, 'about:') !== 0) {
            $tag->setAttr('loading', 'lazy');
        }
    }

    private function dimensions(Tag $tag): void
    {
        if ($tag->hasAttr('width') || $tag->hasAttr('height')) {
            return;
        }
        $src = trim((string) $tag->attr('src'));
        if ($src === '' || strpos($src, 'data:') === 0) {
            return;
        }
        $size = ($this->measure)($src);
        if ($size !== null && $size[0] > 0 && $size[1] > 0) {
            $tag->setAttr('width', (string) $size[0]);
            $tag->setAttr('height', (string) $size[1]);
        }
    }

    /**
     * Offer the smaller copies of an image through `<picture>`; the original stays as the fallback.
     *
     * @param array<int, mixed> $formats
     */
    private function picture(Tag $tag, array $formats): void
    {
        $src    = trim((string) $tag->attr('src'));
        $srcset = trim((string) $tag->attr('srcset'));
        if ($src === '' || !Formats::eligible((string) strtok($src, '?#'))) {
            return;
        }

        $sources = '';
        foreach ($formats as $format) {
            $format = (string) $format;
            if (!isset(Formats::MIME[$format])) {
                continue;
            }
            $set = $this->copySet($src, $srcset, $format);
            if ($set === null) {
                continue;
            }
            $sizes    = (string) $tag->attr('sizes');
            $sources .= '<source type="' . htmlspecialchars(Formats::MIME[$format], ENT_QUOTES) . '" srcset="' . htmlspecialchars($set, ENT_QUOTES) . '"'
                . ($sizes !== '' ? ' sizes="' . htmlspecialchars($sizes, ENT_QUOTES) . '"' : '') . '>';
        }
        if ($sources !== '') {
            $tag->insertBefore('<picture>' . $sources);
            $tag->insertAfter('</picture>');
        }
    }

    /** The `srcset` for one format, or null unless every file it lists has a copy. */
    private function copySet(string $src, string $srcset, string $format): ?string
    {
        if ($srcset === '') {
            return ($this->copy)($src, $format);
        }
        $parts = [];
        foreach (explode(',', $srcset) as $candidate) {
            $candidate = trim($candidate);
            if ($candidate === '') {
                continue;
            }
            $pieces = preg_split('/\s+/', $candidate, 2) ?: [];
            $url    = ($this->copy)((string) $pieces[0], $format);
            if ($url === null) {
                return null;
            }
            $parts[] = $url . (isset($pieces[1]) ? ' ' . $pieces[1] : '');
        }

        return $parts === [] ? null : implode(', ', $parts);
    }

    /** The address of a smaller copy of a library image, when it exists on this site. */
    private function copyUrl(string $src, string $format): ?string
    {
        $path = Assets::localFile($src, Formats::SOURCES, $this->hosts);
        if ($path === null || !is_file(Formats::sibling($path, $format))) {
            return null;
        }
        $base = (string) strtok($src, '?#');

        return Formats::sibling($base, $format);
    }

    private function optedOut(Tag $tag): bool
    {
        if ($tag->hasAttr('data-no-lazy') || $tag->hasAttr('data-skip-lazy')) {
            return true;
        }
        $classes = preg_split('/\s+/', strtolower((string) $tag->attr('class'))) ?: [];

        return (bool) array_intersect($classes, ['no-lazy', 'skip-lazy']);
    }

    /** @return array{0: int, 1: int}|null */
    private function measureFile(string $src): ?array
    {
        $path = Assets::localFile($src, self::SIZED, $this->hosts);
        if ($path === null || (int) filesize($path) > self::MAX_BYTES) {
            return null;
        }
        $info = getimagesize($path);

        return is_array($info) && $info[0] > 0 && $info[1] > 0 ? [(int) $info[0], (int) $info[1]] : null;
    }
}
