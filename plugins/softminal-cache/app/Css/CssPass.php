<?php

namespace SoftminalCache\App\Css;

use SoftminalCache\App\Rewriter\Assets;
use SoftminalCache\App\Rewriter\Context;
use SoftminalCache\App\Rewriter\Css as CssTools;
use SoftminalCache\App\Rewriter\ExclusionList;
use SoftminalCache\App\Rewriter\Html\Document;
use SoftminalCache\App\Rewriter\Html\Tag;
use SoftminalCache\App\Rewriter\HtmlRewriter;
use SoftminalCache\App\Rewriter\Pass;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The CSS pass: saves this site's stylesheets in a smaller form and points the page at the copy,
 * and shrinks inline `<style>` blocks.
 *
 * A stylesheet that moves keeps working because every relative address inside it (images, fonts,
 * imports) is made absolute first. Left alone: other hosts' stylesheets, files already named
 * `.min.css`, files with an `integrity` hash, alternate stylesheets, anything in `<noscript>` or
 * `<template>`, files over 1 MB, results that are not smaller, and the exclusion list.
 */
final class CssPass implements Pass
{
    /** @var array<string, mixed> */
    private array $options;

    /** @var list<string> */
    private array $hosts;

    /** @var callable(string): ?string */
    private $resolve;

    /** @var callable(string, string): ?string */
    private $store;

    /** @var callable(string): ?string */
    private $existing;

    /**
     * @param array<string, mixed> $options Cleaned settings of the CSS module.
     * @param list<string>         $hosts   Hosts this site answers on.
     * @param array{resolve?: callable(string): ?string, store?: callable(string, string): ?string, existing?: callable(string): ?string} $files
     *        File handling, replaceable in tests.
     */
    public function __construct(array $options, array $hosts, array $files = [])
    {
        $this->options  = $options;
        $this->hosts    = $hosts;
        $this->resolve  = $files['resolve'] ?? fn(string $href): ?string => Assets::localPath($href, 'css', $this->hosts);
        $this->store    = $files['store'] ?? static fn(string $source, string $code): ?string => Assets::store('css', $source, $code);
        $this->existing = $files['existing'] ?? static fn(string $source): ?string => Assets::existing('css', $source);
    }

    public function id(): string
    {
        return 'css';
    }

    public function phase(): int
    {
        return HtmlRewriter::PHASE_CSS;
    }

    public function process(Document $document, Context $context): void
    {
        foreach ($document->tags('link', 'style') as $tag) {
            if ($tag->inNoscript() || $tag->inTemplate()) {
                continue;
            }
            if ($tag->name() === 'link') {
                $this->stylesheet($tag, $context);
            } else {
                $this->inline($tag);
            }
        }
    }

    private function stylesheet(Tag $tag, Context $context): void
    {
        $rel = preg_split('/\s+/', strtolower(trim((string) $tag->attr('rel')))) ?: [];
        if (!in_array('stylesheet', $rel, true) || in_array('alternate', $rel, true)) {
            return;
        }

        $href = (string) $tag->attr('href');
        if ($href === '' || $tag->hasAttr('integrity') || preg_match('/[.-]min\.css$/i', (string) strtok($href, '?#'))) {
            return;
        }
        if (ExclusionList::matches((array) ($this->options['exclusions'] ?? []), $href, (string) $tag->attr('id'))) {
            return;
        }

        $path = ($this->resolve)($href);
        if ($path === null) {
            return;
        }

        $url = ($this->existing)($path);
        if ($url === null) {
            $size = (int) filesize($path);
            $css  = $size > 0 && $size <= Assets::MAX_BYTES ? (string) file_get_contents($path) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local stylesheet resolved by Assets::localPath()
            if ($css === '') {
                return;
            }
            $small = CssTools::minify(CssTools::absolutize($css, $this->absolute($href, $context)));
            if ($small === null || $small === '' || strlen($small) >= strlen($css)) {
                return;
            }
            $url = ($this->store)($path, $small);
        }
        if ($url !== null) {
            $tag->setAttr('href', $url);
        }
    }

    /** Shrink an inline style block when that is clearly worth it and clearly safe. */
    private function inline(Tag $tag): void
    {
        $type = strtolower(trim((string) $tag->attr('type')));
        $css  = $tag->content();
        $length = strlen($css);
        if (($type !== '' && $type !== 'text/css') || $length < 200 || $length > 200000 || strpos($css, '<!--') !== false) {
            return;
        }
        if (ExclusionList::matches((array) ($this->options['exclusions'] ?? []), $css, (string) $tag->attr('id'))) {
            return;
        }
        $small = CssTools::minify($css);
        if ($small !== null && $small !== '' && strlen($small) < $length) {
            $tag->setContent($small);
        }
    }

    /** The address of a stylesheet as a browser would resolve it from the page. */
    private function absolute(string $href, Context $context): string
    {
        return CssTools::absoluteUrl($href, $context->homeUrl());
    }
}
