<?php
/**
 * Bare page used when a book is embedded in an iframe.
 *
 * @package Turnquill
 *
 * @var \WP_Post $book The book being shown.
 * @var string   $html The rendered viewer element, already escaped.
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex">
	<title><?php echo esc_html( get_the_title( $book ) ); ?></title>
	<link rel="canonical" href="<?php echo esc_url( (string) get_permalink( $book ) ); ?>">
	<?php \Turnquill\share_image(); ?>
	<style>
		html, body { height: 100%; margin: 0; background: #17181b; color: #f4f4f5; font: 16px/1.4 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; }
		turnquill-viewer { --turnquill-radius: 0; }
		.post-password-form { max-width: 28rem; margin: 15vh auto; padding: 24px; }
		.post-password-form input { font: inherit; min-height: 44px; }
	</style>
	<?php if ( '' !== $csp_nonce ) : ?>
		<?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- This template deliberately skips wp_head(). ?>
		<script nonce="<?php echo esc_attr( $csp_nonce ); ?>" type="module" src="<?php echo esc_url( add_query_arg( 'ver', \Turnquill\VERSION, \Turnquill\viewer_url() ) ); ?>"></script>
	<?php endif; ?>
</head>
<body>
	<?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built and escaped in render_book(). ?>
</body>
</html>
