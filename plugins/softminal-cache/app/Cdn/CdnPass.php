<?php

namespace SoftminalCache\App\Cdn;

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
 * The CDN pass: points this site's files at the CDN.
 *
 * Rewritten: file addresses in `src`, `href`, `srcset`, `imagesrcset`, `poster` and the usual lazy-load
 * attributes, and `url(…)` in `style` attributes and `<style>` blocks. An address qualifies when it is
 * on one of the site's hosts (absolute, protocol-relative or starting with `/`), sits in wp-content or
 * wp-includes, has an extension of a chosen type and matches no exclusion. Scripts' code is never
 * touched. With several CDN addresses each file always goes to the same one (chosen by its path), so
 * browsers and the CDN keep their cached copies.
 *
 * Pure PHP apart from the Document: the module passes in the hosts and folders.
 */
final class CdnPass implements Pass
{
    const ATTRIBUTES = ['src', 'href', 'poster', 'data-src', 'data-lazy-src', 'data-bg', 'data-background', 'data-href', 'data-smc-src'];

    const SRCSET_ATTRIBUTES = ['srcset', 'imagesrcset', 'data-srcset', 'data-lazy-srcset'];

    /** @var list<string> */
    private array $urls;

    /** @var list<string> */
    private array $hosts;

    /** @var list<string> */
    private array $folders;

    /** @var list<string> */
    private array $extensions = [];

    /** @var list<string> */
    private array $exclusions;

    /**
     * @param array<string, mixed> $options Cleaned settings of the CDN module.
     * @param list<string>         $hosts   Hosts this site answers on (`host` or `host:port`).
     * @param list<string>         $folders Paths from the host's root, with a trailing slash.
     */
    public function __construct(array $options, array $hosts, array $folders)
    {
        $this->urls       = array_values(array_map('strval', (array) ($options['urls'] ?? [])));
        $this->hosts      = $hosts;
        $this->folders    = $folders;
        $this->exclusions = array_values(array_map('strval', (array) ($options['exclusions'] ?? [])));
        foreach ((array) ($options['types'] ?? []) as $type) {
            $this->extensions = array_merge($this->extensions, Cdn::TYPES[$type] ?? []);
        }
    }

    public function id(): string
    {
        return 'cdn';
    }

    public function phase(): int
    {
        return HtmlRewriter::PHASE_CDN;
    }

    public function process(Document $document, Context $context): void
    {
        if ($this->urls === [] || $this->extensions === []) {
            return;
        }

        // Earlier passes may have added markup as text (`<picture>` sources, preload links); read it as tags.
        $document->reload($document->toHtml());

        foreach ($document->tags() as $tag) {
            foreach ($tag->attrs() as $name => $value) {
                if ($value === '') {
                    continue;
                }
                if (in_array($name, self::ATTRIBUTES, true)) {
                    $this->set($tag, $name, $value, $this->url($value));
                } elseif (in_array($name, self::SRCSET_ATTRIBUTES, true)) {
                    $this->set($tag, $name, $value, $this->srcset($value));
                } elseif ($name === 'style' && stripos($value, 'url(') !== false) {
                    $this->set($tag, $name, $value, $this->css($value));
                }
            }
            if ($tag->name() === 'style' && stripos($tag->content(), 'url(') !== false) {
                $css = $this->css($tag->content());
                if ($css !== $tag->content()) {
                    $tag->setContent($css);
                }
            }
        }
    }

    /** The CDN address for one file address, or the address unchanged when it does not qualify. */
    public function url(string $url): string
    {
        $trimmed = trim($url);
        if (strpos($trimmed, '//') === 0) {
            $rest = (string) substr($trimmed, 2);
        } elseif (preg_match('~^https?://~i', $trimmed) === 1) {
            $rest = (string) substr($trimmed, (int) strpos($trimmed, '//') + 2);
        } elseif (strpos($trimmed, '/') === 0) {
            $rest = null;
        } else {
            return $url;
        }

        if ($rest !== null) {
            $slash = strpos($rest, '/');
            if ($slash === false || !in_array(strtolower(substr($rest, 0, $slash)), $this->hosts, true)) {
                return $url;
            }
            $address = (string) substr($rest, $slash);
        } else {
            $address = $trimmed;
        }

        $path = (string) strtok($address, '?#');
        if (strpos($path, '..') !== false || !$this->inFolder($path)) {
            return $url;
        }
        if (!in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), $this->extensions, true)) {
            return $url;
        }
        if (ExclusionList::matches($this->exclusions, $trimmed)) {
            return $url;
        }

        return $this->urls[(int) sprintf('%u', crc32($path)) % count($this->urls)] . $address;
    }

    private function srcset(string $value): string
    {
        // The first word of each comma-separated candidate is its address; the rest is the width or density.
        return (string) preg_replace_callback(
            '/(^|,)(\s*)([^\s,]+)/',
            fn(array $m): string => $m[1] . $m[2] . $this->url($m[3]),
            $value
        );
    }

    private function css(string $css): string
    {
        return (string) preg_replace_callback(
            '/url\(\s*(["\']?)([^"\')]+)\1\s*\)/i',
            fn(array $m): string => 'url(' . $m[1] . $this->url($m[2]) . $m[1] . ')',
            $css
        );
    }

    private function set(Tag $tag, string $name, string $old, string $new): void
    {
        if ($new !== $old) {
            $tag->setAttr($name, $new);
        }
    }

    private function inFolder(string $path): bool
    {
        foreach ($this->folders as $folder) {
            if (strpos($path, $folder) === 0) {
                return true;
            }
        }

        return false;
    }
}
