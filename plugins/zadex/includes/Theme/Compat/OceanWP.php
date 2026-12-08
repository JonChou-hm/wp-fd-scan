<?php
namespace Zadex\Theme\Compat;

defined('ABSPATH') || exit;

/** OceanWP renders its header/footer templates on ocean_header / ocean_footer. */
final class OceanWP extends ThemeCompat
{
    public static function themes(): array
    {
        return ['oceanwp'];
    }

    public function header_hook(): ?string
    {
        return 'ocean_header';
    }

    public function footer_hook(): ?string
    {
        return 'ocean_footer';
    }
}
