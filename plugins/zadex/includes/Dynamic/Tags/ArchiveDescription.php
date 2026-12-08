<?php
namespace Zadex\Dynamic\Tags;

defined('ABSPATH') || exit;

use Zadex\Dynamic\Context;
use Zadex\Dynamic\Tag;

final class ArchiveDescription extends Tag
{
    public function name(): string
    {
        return 'archive-description';
    }

    public function title(): string
    {
        return __('Archive description', 'zadex');
    }

    public function group(): string
    {
        return 'archive';
    }

    public function render(array $settings, Context $ctx)
    {
        if ($ctx->term && isset($ctx->term->description)) {
            return (string) $ctx->term->description;
        }
        return function_exists('get_the_archive_description') ? (string) get_the_archive_description() : '';
    }
}
