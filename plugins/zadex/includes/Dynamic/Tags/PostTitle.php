<?php
namespace Zadex\Dynamic\Tags;

defined('ABSPATH') || exit;

use Zadex\Dynamic\Context;
use Zadex\Dynamic\Tag;

final class PostTitle extends Tag
{
    public function name(): string
    {
        return 'post-title';
    }

    public function title(): string
    {
        return __('Post title', 'zadex');
    }

    public function render(array $settings, Context $ctx)
    {
        return $ctx->post_id > 0 ? (string) get_the_title($ctx->post_id) : '';
    }
}
