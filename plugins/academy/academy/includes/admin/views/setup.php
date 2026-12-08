<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- legacy hook names kept for backward compatibility
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
namespace Academy\Admin\Views;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
	<head>
		<meta charset="utf-8" />
		<meta name="viewport" content="width=device-width, initial-scale=1.0" />
		<title><?php echo esc_html__( 'Academy Setup Wizard', 'academy' ); ?></title>
		<base target="_parent">
		<?php do_action( 'admin_print_styles' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook. ?>
	</head>
	<body>
		<div id="academysetupscreenwrap" class="academysetupscreenwrap">
			<?php
				$academy_preloader = apply_filters( 'academy/preloader', academy_get_preloader_html() );
				echo wp_kses_post( $academy_preloader );
			?>
		</div>
		<?php do_action( 'admin_print_footer_scripts' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook. ?>
	</body>
</html>
