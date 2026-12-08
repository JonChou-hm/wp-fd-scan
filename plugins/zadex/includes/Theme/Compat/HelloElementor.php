<?php
namespace Zadex\Theme\Compat;

defined('ABSPATH') || exit;

/** Hello Elementor has no header/footer render hook of its own (only elementor_theme_do_location); its header.php is minimal, so the generic header.php/footer.php swap is used. */
final class HelloElementor extends ThemeCompat
{
    public static function themes(): array
    {
        return ['hello-elementor'];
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
