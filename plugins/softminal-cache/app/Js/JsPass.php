<?php

namespace SoftminalCache\App\Js;

use SoftminalCache\App\Rewriter\Assets;
use SoftminalCache\App\Rewriter\Context;
use SoftminalCache\App\Rewriter\ExclusionList;
use SoftminalCache\App\Rewriter\Html\Document;
use SoftminalCache\App\Rewriter\Html\Tag;
use SoftminalCache\App\Rewriter\HtmlRewriter;
use SoftminalCache\App\Rewriter\JsMinifier as Minifier;
use SoftminalCache\App\Rewriter\Pass;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The JavaScript pass: makes this site's script files and inline scripts smaller.
 *
 * Deferring is not done here: at the HTML level there is no telling which inline script needs which
 * file (WordPress keeps `wp-i18n` blocking because an inline script calls it, for example), so
 * deferring is left to core's own loading strategies, set by Js::markDeferred().
 */
final class JsPass implements Pass
{
    /** Markers of scripts that work out where they live and load things relative to it. Moving them breaks them. */
    const LOCATION_AWARE = ['document.currentScript', '__webpack_require__.p', 'webpackChunk', 'webpackJsonp', 'import(', 'import.meta', '_scriptDir'];

    /** MIME types that are ordinary scripts. Anything else (JSON, templates, import maps) is data. */
    const CLASSIC = ['', 'text/javascript', 'application/javascript', 'application/x-javascript', 'text/ecmascript', 'application/ecmascript'];

    /** @var array<string, mixed> */
    private array $options;

    /** @var list<string> */
    private array $hosts;

    /** @var callable(string): ?string Address on this site to the file on disk. */
    private $resolve;

    /** @var callable(string, string): ?string Source file and minified code to the public address. */
    private $store;

    /** @var callable(string): ?string Source file to the public address of an earlier result. */
    private $existing;

    /**
     * @param array<string, mixed> $options Cleaned settings of the JavaScript module.
     * @param list<string>         $hosts   Hosts this site answers on.
     * @param array{resolve?: callable(string): ?string, store?: callable(string, string): ?string, existing?: callable(string): ?string} $files
     *        File handling, replaceable in tests.
     */
    public function __construct(array $options, array $hosts, array $files = [])
    {
        $this->options  = $options;
        $this->hosts    = $hosts;
        $this->resolve  = $files['resolve'] ?? fn(string $src): ?string => Assets::localPath($src, 'js', $this->hosts);
        $this->store    = $files['store'] ?? static fn(string $source, string $code): ?string => Assets::store('js', $source, $code);
        $this->existing = $files['existing'] ?? static fn(string $source): ?string => Assets::existing('js', $source);
    }

    public function id(): string
    {
        return 'js';
    }

    public function phase(): int
    {
        return HtmlRewriter::PHASE_JS;
    }

    public function process(Document $document, Context $context): void
    {
        foreach ($document->tags('script') as $tag) {
            if ($tag->inNoscript() || $tag->inTemplate() || !$this->isClassic($tag)) {
                continue;
            }

            if ($tag->hasAttr('src')) {
                $this->external($tag);
            } elseif (!empty($this->options['minify'])) {
                $this->inline($tag);
            }
        }
    }

    private function isClassic(Tag $tag): bool
    {
        $type = strtolower(trim((string) $tag->attr('type')));

        return in_array($type, self::CLASSIC, true);
    }

    private function external(Tag $tag): void
    {
        $src = (string) $tag->attr('src');
        if (!empty($this->options['minify']) && $src !== '' && !self::excluded((array) ($this->options['exclusions'] ?? []), $src, (string) $tag->attr('id'))) {
            $this->minifyFile($tag, $src);
        }
    }

    /** Point the tag at a smaller copy of a local file, if one can be made safely. */
    private function minifyFile(Tag $tag, string $src): void
    {
        if ($tag->hasAttr('integrity') || preg_match('/[.-]min\.js$/i', (string) strtok($src, '?#'))) {
            return;
        }
        $path = ($this->resolve)($src);
        if ($path === null) {
            return;
        }

        $url = ($this->existing)($path);
        if ($url === null) {
            $size = (int) filesize($path);
            $code = $size > 0 && $size <= Assets::MAX_BYTES ? (string) file_get_contents($path) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local script file resolved by Assets::localPath()
            if ($code === '' || !self::safeToMove($code)) {
                return;
            }
            $small = self::minify($code);
            // A file that is only comments minifies to nothing: leave the tag alone rather than point it at an empty copy.
            if ($small === null || $small === '' || strlen($small) >= strlen($code)) {
                return;
            }
            $url = ($this->store)($path, $small);
        }
        if ($url !== null) {
            $tag->setAttr('src', $url);
        }
    }

    /** Make an inline script smaller, only when that is clearly worth it and clearly safe. */
    private function inline(Tag $tag): void
    {
        $code = $tag->content();
        $length = strlen($code);
        if ($length < 150 || $length > 100000 || strpos($code, '<!--') !== false || self::excluded((array) ($this->options['exclusions'] ?? []), $code, (string) $tag->attr('id'))) {
            return;
        }
        $small = self::minify($code);
        if ($small !== null && $small !== '' && strlen($small) < $length) {
            $tag->setContent($small);
        }
    }

    /** Core jQuery and its migrate layer stay blocking so everything that needs them finds them. */
    public static function isJquery(string $src, string $id): bool
    {
        if (preg_match('/^jquery-(core|migrate)(-js)?$/i', $id)) {
            return true;
        }

        return (bool) preg_match('#(^|/)jquery([.-]migrate)?([.-]\d[\d.]*)?(\.min)?\.js$#i', (string) strtok($src, '?#'));
    }

    /**
     * Whether a user's exclusion line matches: part of a script's address, its id or handle (WordPress
     * writes the handle in the id), or part of an inline script's code. Case does not matter.
     *
     * @param array<int|string, mixed> $exclusions
     */
    public static function excluded(array $exclusions, string ...$haystacks): bool
    {
        return ExclusionList::matches($exclusions, ...$haystacks);
    }

    /** False for code that finds its own address and loads things relative to it. */
    public static function safeToMove(string $code): bool
    {
        foreach (self::LOCATION_AWARE as $marker) {
            if (strpos($code, $marker) !== false) {
                return false;
            }
        }

        return true;
    }

    /** Minified code, or null when the minifier gave up. */
    public static function minify(string $code): ?string
    {
        try {
            return (new Minifier($code))->minify();
        } catch (\Throwable $error) {
            return null;
        }
    }
}
