<?php
namespace Zadex\Theme\Compat;

defined('ABSPATH') || exit;

/** Blocksy prints its header builder straight from header.php (blocksy_output_header()); the generic header.php/footer.php swap is used. */
final class Blocksy extends ThemeCompat
{
    public static function themes(): array
    {
        return ['blocksy'];
    }

    public function header_hook(): ?string
    {
        return null;
    }

    public function footer_hook(): ?string
    {
        return null;
    }
}
