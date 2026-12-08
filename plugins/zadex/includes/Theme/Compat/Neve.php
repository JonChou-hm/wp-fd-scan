<?php
namespace Zadex\Theme\Compat;

defined('ABSPATH') || exit;

/** Neve renders its header/footer builder on neve_do_header / neve_do_footer. */
final class Neve extends ThemeCompat
{
    public static function themes(): array
    {
        return ['neve'];
    }

    public function header_hook(): ?string
    {
        return 'neve_do_header';
    }

    public function footer_hook(): ?string
    {
        return 'neve_do_footer';
    }
}
