<?php
namespace Zadex\Theme\Compat;

defined('ABSPATH') || exit;

/** Kadence renders its header/footer builder on kadence_header / kadence_footer. */
final class Kadence extends ThemeCompat
{
    public static function themes(): array
    {
        return ['kadence'];
    }

    public function header_hook(): ?string
    {
        return 'kadence_header';
    }

    public function footer_hook(): ?string
    {
        return 'kadence_footer';
    }
}
