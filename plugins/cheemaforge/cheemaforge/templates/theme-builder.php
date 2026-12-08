<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

$cf_is_block_theme = function_exists('wp_is_block_theme') && wp_is_block_theme();
if ($cf_is_block_theme) {
    ?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<?php
} else {
    get_header();
}
?>
<main id="cheemaforge-main" class="cf-theme-template" tabindex="-1">
    <?php
    if (!empty($GLOBALS['cheemaforge_active_theme_template']) && $GLOBALS['cheemaforge_active_theme_template'] instanceof WP_Post) {
        echo wp_kses(do_blocks($GLOBALS['cheemaforge_active_theme_template']->post_content), \CheemaForge\HeaderFooter\DisplayEngine::kses_allowed_html());
    }
    ?>
</main>
<?php
if ($cf_is_block_theme) {
    wp_footer();
    ?></body>
</html><?php
} else {
    get_footer();
}