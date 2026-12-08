<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php wp_head(); ?>
</head>
<body <?php body_class('cheemaforge-canvas'); ?>>
<?php wp_body_open(); ?>
<a class="cf-skip-link" href="#cheemaforge-main"><?php esc_html_e('Skip to content', 'cheemaforge'); ?></a>
<main id="cheemaforge-main" tabindex="-1">
    <?php
    while (have_posts()) {
        the_post();
        the_content();
    }
    ?>
</main>
<?php wp_footer(); ?>
</body>
</html>