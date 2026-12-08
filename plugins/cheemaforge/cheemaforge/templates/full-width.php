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
<a class="cf-skip-link" href="#cheemaforge-main"><?php esc_html_e('Skip to content', 'cheemaforge'); ?></a>
<main id="cheemaforge-main" class="cf-full-width" tabindex="-1" style="width:100%;max-width:none;margin:0;padding:0;overflow-x:clip;">
    <?php
    while (have_posts()) {
        the_post();
        the_content();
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