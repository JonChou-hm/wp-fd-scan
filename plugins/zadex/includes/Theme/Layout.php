<?php
namespace Zadex\Theme;

defined('ABSPATH') || exit;

use Zadex\Frontend\Kses;

/**
 * Page shell used by the location templates (views/page.php) and the template preview:
 *
 *  - full width (default): the theme's header and footer around our content. Block themes render the
 *    `header` / `footer` template parts inside `.wp-site-blocks` (so a Zadex header/footer template swaps them
 *    through ThemeSupport::render_block); classic themes call get_header() / get_footer().
 *  - canvas: a blank document (wp_head / wp_footer only).
 */
final class Layout
{
    private static string $footer = '';
    private static string $mode = '';

    /** @param string[] $body_classes */
    public static function open(bool $canvas, array $body_classes = []): void
    {
        if ($body_classes) {
            add_filter('body_class', static fn(array $c): array => array_merge($c, $body_classes));
        }
        $block = function_exists('wp_is_block_theme') && wp_is_block_theme();
        if (!$canvas && !$block) {
            self::$mode = 'classic';
            get_header();
            return;
        }
        $header = '';
        self::$footer = '';
        if (!$canvas) {
            // Rendered before <head> so the parts' blocks can enqueue their assets in wp_head().
            $header = (string) do_blocks('<!-- wp:template-part {"slug":"header","area":"header","tagName":"header"} /-->');
            self::$footer = (string) do_blocks('<!-- wp:template-part {"slug":"footer","area":"footer","tagName":"footer"} /-->');
        }
        self::$mode = $canvas ? 'canvas' : 'block';
        ?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<div class="wp-site-blocks">
<?php
        // Block template parts are rendered by WordPress (core / theme blocks): printed as WordPress prints them;
        // a Zadex header / footer inside was escaped by ThemeSupport::render_block().
        Kses::begin();
        echo wp_kses(Kses::protect($header), Kses::allowed_html());
        Kses::end();
    }

    public static function close(): void
    {
        if (self::$mode === 'classic') {
            get_footer();
            return;
        }
        Kses::begin();
        echo wp_kses(Kses::protect(self::$footer), Kses::allowed_html());
        Kses::end();
        echo "</div>\n";
        wp_footer();
        echo "\n</body>\n</html>\n";
    }
}
