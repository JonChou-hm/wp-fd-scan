<?php

namespace SoftminalCache\App\Rewriter;

use SoftminalCache\App\Vendor\Minify\JS;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The bundled JS minifier, limited to the string it is given: the upstream class reads a string that
 * names an existing file from disk instead.
 */
final class JsMinifier extends JS
{
    /** @param string $data */
    protected function load($data)
    {
        return (string) $data;
    }
}
