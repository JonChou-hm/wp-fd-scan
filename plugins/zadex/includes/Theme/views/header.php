<?php
/**
 * Generic classic-theme header: printed on `get_header` instead of the theme's header.php when a Zadex header
 * template applies (see \Zadex\Theme\ThemeSupport::classic_header()).
 *
 * @var string $zadex_template_html rendered header template
 */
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
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<?php \Zadex\Frontend\Kses::begin(); echo wp_kses($zadex_template_html, \Zadex\Frontend\Kses::allowed_html()); \Zadex\Frontend\Kses::end(); ?>
