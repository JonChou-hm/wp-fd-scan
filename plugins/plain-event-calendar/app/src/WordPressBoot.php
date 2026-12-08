<?php

namespace Resplease;

use Plainwork\Core\App;

final class WordPressBoot extends AbstractBoot
{
    public static function modules(): array
    {
        return [
            \Plainwork\Core\Boot::class,
            \Plainwork\DateTime\Boot::class,
            \Plainwork\Database\Boot::class,
            \Plainwork\Email\Boot::class,
            \Plainwork\Http\Boot::class,
            \Plainwork\Rest\Boot::class,
            \Plainwork\Yaml\Boot::class,
            \Plainwork\Ui\Boot::class,
            \Plainwork\UiAjax\Boot::class,

            \Plainwork\DatabaseWordPress\Boot::class,
            \Plainwork\EmailWordPress\Boot::class,
            \Plainwork\HttpWordPress\Boot::class,
            \Plainwork\UiWordPress\Boot::class,

            namespace\Core\Boot::class,
            namespace\WordPress\Boot::class,
        ];
    }
}
