<?php

namespace SoftminalCache\App\Combine;

use SoftminalCache\App\Js\JsPass;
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
 * Combine CSS or combine JS: neighbouring files of this site become one file.
 *
 * Only runs of files that sit next to each other are joined, so nothing ever changes order: any
 * other style or script between two files (inline code, an excluded or remote file, a different
 * `media`, a `defer` next to a plain script, head next to body) starts a new group. A group of one
 * is left alone.
 *
 * Never combined: styles with `@import` (it only works at the top of a file), alternate or
 * `integrity` styles; jQuery and Migrate (inline code and the delay pass look for them by name),
 * `async`, module and `nomodule` scripts, scripts that find their own address; anything in
 * `<noscript>` or `<template>`, files over 1 MB, and the module's exclusion list.
 */
final class CombinePass implements Pass
{
    /** @var 'css'|'js' */
    private string $kind;

    /** @var list<string> */
    private array $exclusions;

    /** @var callable(string): ?string */
    private $resolve;

    /** @var callable(string): string */
    private $read;

    /** @var callable(list<string>, string): ?string */
    private $store;

    /** @var list<array{tag: Tag, path: string, code: string, href: string}> */
    private array $group = [];

    private string $groupKey = '';

    /**
     * @param 'css'|'js'           $kind
     * @param array<string, mixed> $options Cleaned settings of the CSS or JS module.
     * @param list<string>         $hosts   Hosts this site answers on.
     * @param array{resolve?: callable(string): ?string, read?: callable(string): string, store?: callable(list<string>, string): ?string} $files
     *        File handling, replaceable in tests.
     */
    public function __construct(string $kind, array $options, array $hosts, array $files = [])
    {
        $this->kind       = $kind;
        $this->exclusions = array_values(array_map('strval', (array) ($options['exclusions'] ?? [])));
        $this->resolve    = $files['resolve'] ?? static fn(string $url): ?string => Assets::localPath($url, $kind, $hosts);
        $this->read       = $files['read'] ?? static function (string $path): string {
            $size = (int) filesize($path);

            return $size > 0 && $size <= Assets::MAX_BYTES ? (string) file_get_contents($path) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file resolved by Assets::localPath()
        };
        $this->store = $files['store'] ?? static fn(array $sources, string $code): ?string => Assets::existingCombined($kind, array_values($sources)) ?? Assets::storeCombined($kind, array_values($sources), $code);
    }

    public function id(): string
    {
        return 'combine-' . $this->kind;
    }

    public function phase(): int
    {
        return $this->kind === 'css' ? HtmlRewriter::PHASE_CSS : HtmlRewriter::PHASE_JS;
    }

    public function process(Document $document, Context $context): void
    {
        $this->group = [];
        $tags = $this->kind === 'css' ? $document->tags('link', 'style') : $document->tags('script');
        foreach ($tags as $tag) {
            if ($tag->name() === 'link' && !$this->isStylesheet($tag)) {
                continue; // Preloads, icons and the like do not affect the order of styles.
            }
            $member = $this->member($tag);
            if ($member === null) {
                $this->flush($context);
                continue;
            }
            [$item, $key] = $member;
            if ($this->group !== [] && $key !== $this->groupKey) {
                $this->flush($context);
            }
            $this->group[]  = $item;
            $this->groupKey = $key;
        }
        $this->flush($context);
    }

    /**
     * The tag as a group member with the key it must share with its neighbours, or null when it cannot be combined.
     *
     * @return array{0: array{tag: Tag, path: string, code: string, href: string}, 1: string}|null
     */
    private function member(Tag $tag): ?array
    {
        if ($tag->inNoscript() || $tag->inTemplate() || $tag->hasAttr('integrity')) {
            return null;
        }
        $id = (string) $tag->attr('id');
        if ($this->kind === 'css') {
            $href = (string) $tag->attr('href');
            if ($tag->name() !== 'link' || $href === '' || ExclusionList::matches($this->exclusions, $href, $id)) {
                return null;
            }
            $media = strtolower(trim((string) $tag->attr('media')));
            $key   = ($tag->inHead() ? 'head|' : 'body|') . ($media === '' ? 'all' : $media);
        } else {
            $href = (string) $tag->attr('src');
            $type = strtolower(trim((string) $tag->attr('type')));
            if ($href === '' || !in_array($type, JsPass::CLASSIC, true) || $tag->hasAttr('async') || $tag->hasAttr('nomodule')) {
                return null;
            }
            if (JsPass::isJquery($href, $id) || JsPass::excluded($this->exclusions, $href, $id)) {
                return null;
            }
            $key = ($tag->inHead() ? 'head|' : 'body|') . ($tag->hasAttr('defer') ? 'defer' : 'plain');
        }

        $path = ($this->resolve)($href);
        if ($path === null) {
            return null;
        }
        $code = ($this->read)($path);
        if (trim($code) === '') {
            return null;
        }
        if ($this->kind === 'css' && stripos($code, '@import') !== false) {
            return null;
        }
        if ($this->kind === 'js' && !JsPass::safeToMove($code)) {
            return null;
        }

        return [['tag' => $tag, 'path' => $path, 'code' => $code, 'href' => $href], $key];
    }

    private function flush(Context $context): void
    {
        $group = $this->group;
        $this->group = [];
        if (count($group) < 2) {
            return;
        }

        $parts = [];
        foreach ($group as $item) {
            // A source map comment would point the browser at the wrong file.
            $code = (string) preg_replace('~^[ \t]*(//[#@]\s*sourceMappingURL=\S+|/\*[#@]\s*sourceMappingURL=[^*]*\*/)[ \t]*$~m', '', $item['code']);
            if ($this->kind === 'css') {
                $code    = (string) preg_replace('/@charset\s+["\'][^"\']*["\']\s*;/i', '', $code);
                $parts[] = CssTools::absolutize($code, CssTools::absoluteUrl($item['href'], $context->homeUrl()));
            } else {
                $parts[] = rtrim($code);
            }
        }
        // `;` between scripts so one that ends without a semicolon cannot run into the next.
        $joined = $this->kind === 'css' ? implode("\n", $parts) : implode("\n;\n", $parts);
        $url    = ($this->store)(array_map(static fn(array $item): string => $item['path'], $group), $joined . "\n");
        if ($url === null) {
            return;
        }

        $group[0]['tag']->setAttr($this->kind === 'css' ? 'href' : 'src', $url);
        foreach (array_slice($group, 1) as $item) {
            $item['tag']->remove();
        }
    }

    private function isStylesheet(Tag $tag): bool
    {
        $rel = preg_split('/\s+/', strtolower(trim((string) $tag->attr('rel')))) ?: [];

        return in_array('stylesheet', $rel, true) && !in_array('alternate', $rel, true);
    }
}
