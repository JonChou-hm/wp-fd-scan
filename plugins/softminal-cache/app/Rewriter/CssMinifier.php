<?php

namespace SoftminalCache\App\Rewriter;

use SoftminalCache\App\Vendor\Minify\CSS;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The bundled CSS minifier, limited to the string it is given. The upstream class treats a string
 * that names an existing file as that file, and pulls relative `@import`s from disk, which would let
 * anyone who can put a `<style>` on a page read files from the server into the cached copy.
 */
final class CssMinifier extends CSS
{
    /** @param string $data */
    protected function load($data)
    {
        return (string) $data;
    }

    /** @param string $source @param string $content @param array<int, string> $parents */
    protected function combineImports($source, $content, $parents)
    {
        return $content;
    }

    /** @param string $source @param string $content */
    protected function importFiles($source, $content)
    {
        return $content;
    }
}
