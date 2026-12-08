<?php
namespace Zadex\Dynamic\Tags;

defined('ABSPATH') || exit;

use Zadex\Dynamic\Context;
use Zadex\Dynamic\Tag;

final class ArchiveTitle extends Tag
{
    public function name(): string
    {
        return 'archive-title';
    }

    public function title(): string
    {
        return __('Archive title', 'zadex');
    }

    public function group(): string
    {
        return 'archive';
    }

    public function render(array $settings, Context $ctx)
    {
        if ($ctx->term && isset($ctx->term->name)) {
            return (string) $ctx->term->name;
        }
        return function_exists('get_the_archive_title') ? wp_strip_all_tags((string) get_the_archive_title()) : '';
    }
}
