<?php
namespace Zadex\Theme\Compat;

defined('ABSPATH') || exit;

/** Astra renders its header/footer (classic markup and the header/footer builder) on astra_header / astra_footer. */
final class Astra extends ThemeCompat
{
    public static function themes(): array
    {
        return ['astra'];
    }

    public function header_hook(): ?string
    {
        return 'astra_header';
    }

    public function footer_hook(): ?string
    {
        return 'astra_footer';
    }
}
