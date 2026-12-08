<?php
namespace Zadex\Theme\Compat;

defined('ABSPATH') || exit;

/** GeneratePress renders its header/footer on generate_header / generate_footer (generate_construct_header/footer). */
final class GeneratePress extends ThemeCompat
{
    public static function themes(): array
    {
        return ['generatepress'];
    }

    public function header_hook(): ?string
    {
        return 'generate_header';
    }

    public function footer_hook(): ?string
    {
        return 'generate_footer';
    }
}
