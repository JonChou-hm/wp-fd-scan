<?php
namespace Zadex\Dynamic\Tags;

defined('ABSPATH') || exit;

use Zadex\Dynamic\Context;
use Zadex\Dynamic\Tag;

final class SiteUrl extends Tag
{
    public function name(): string
    {
        return 'site-url';
    }

    public function title(): string
    {
        return __('Site URL', 'zadex');
    }

    public function group(): string
    {
        return 'site';
    }

    public function categories(): array
    {
        return ['url', 'text'];
    }

    public function render(array $settings, Context $ctx)
    {
        return (string) home_url('/');
    }
}
