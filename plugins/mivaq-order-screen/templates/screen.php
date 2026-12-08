<?php
/**
 * Order screen – "Full screen app" layout (standalone page, no theme).
 *
 * @var string $screen_title Screen title.
 *
 * @package Mivaq_Order_Screen
 */

defined( 'ABSPATH' ) || exit;
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title><?php echo esc_html( __( 'Order Screen', 'mivaq-order-screen' ) . ' – ' . $screen_title ); ?></title>
	<?php wp_print_styles( array( 'mivaq-os-screen' ) ); ?>
</head>
<body class="mos-standalone">
	<?php require MIVAQ_OS_DIR . 'templates/app.php'; ?>
	<?php wp_print_scripts( array( 'mivaq-os-screen' ) ); ?>
</body>
</html>
