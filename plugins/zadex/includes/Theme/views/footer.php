<?php
/**
 * Generic classic-theme footer: printed on `get_footer` instead of the theme's footer.php when a Zadex footer
 * template applies (see \Zadex\Theme\ThemeSupport::classic_footer()).
 *
 * @var string $zadex_template_html rendered footer template
 */
if (!defined('ABSPATH')) {
    exit;
}
\Zadex\Frontend\Kses::begin(); echo wp_kses($zadex_template_html, \Zadex\Frontend\Kses::allowed_html()); \Zadex\Frontend\Kses::end();
wp_footer();
?>
</body>
</html>
