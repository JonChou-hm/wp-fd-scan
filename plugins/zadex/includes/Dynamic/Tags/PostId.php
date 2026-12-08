<?php
namespace Zadex\Dynamic\Tags;

defined('ABSPATH') || exit;

use Zadex\Dynamic\Context;
use Zadex\Dynamic\Tag;

final class PostId extends Tag
{
    public function name(): string
    {
        return 'post-id';
    }

    public function title(): string
    {
        return __('Post ID', 'zadex');
    }

    public function categories(): array
    {
        return ['text', 'number'];
    }

    public function render(array $settings, Context $ctx)
    {
        return $ctx->post_id > 0 ? $ctx->post_id : '';
    }
}
