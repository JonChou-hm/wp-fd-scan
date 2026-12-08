<?php
namespace Zadex\Dynamic\Tags;

defined('ABSPATH') || exit;

use Zadex\Dynamic\Context;

/** Toolset Types: `types_render_field($key, ['item' => $id, 'output' => 'raw'])`. */
final class Toolset extends PluginField
{
    public static function required_function(): string
    {
        return 'types_render_field';
    }

    public function name(): string
    {
        return 'toolset';
    }

    public function title(): string
    {
        return __('Toolset field', 'zadex');
    }

    protected function field(string $key, Context $ctx)
    {
        return types_render_field($key, ['item' => $ctx->post_id, 'output' => 'raw']);
    }
}
