<?php
namespace Zadex\Dynamic\Tags;

defined('ABSPATH') || exit;

use Zadex\Dynamic\Context;
use Zadex\Dynamic\Tag;

final class SiteTitle extends Tag
{
    public function name(): string
    {
        return 'site-title';
    }

    public function title(): string
    {
        return __('Site title', 'zadex');
    }

    public function group(): string
    {
        return 'site';
    }

    public function render(array $settings, Context $ctx)
    {
        return (string) get_bloginfo('name');
    }
}
