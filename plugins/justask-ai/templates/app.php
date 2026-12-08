<?php
/**
 * JustAsk WP | App Template
 *
 * @since 0.1.0
 */

namespace ChatmanDesign\JustAskWP;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$app_ready = false;
$app_data  = [];

try {
	$paths = Core::get_manifest_paths();

	// Required props
	$app_data['vector-store-id'] = Admin::require_option( 'vector_store_id' );
	$app_data['proxy-url']       = \JUSTASK_PROXY_URL ?: throw new \Exception( "Option 'proxy_url' not set." );

	// Props from WP options
	$option_props = [
		'title'                 => 'app_settings',
		'title_image_url'       => 'app_settings',
		'welcome_html'          => 'app_settings',
		'assistant_id'          => '',
		'site_name'             => 'core_settings',
		'site_topics'           => 'core_settings',
		'assistant_personality' => 'core_settings',
		'gtm_container_id'      => 'tracking_settings',
		'utm_source'            => 'tracking_settings',
		'utm_medium'            => 'tracking_settings',
		'utm_campaign'          => 'tracking_settings',
	];
	foreach ( $option_props as $option_name => $option_section ) {
		$prop_name              = \str_replace( '_', '-', $option_name );
		$app_data[ $prop_name ] = Admin::get_option( $option_name, $option_section );
	}

	// Props outside options
	$app_data['proxy-url']        = \JUSTASK_PROXY_URL;
	$app_data['initial-nonce']    = \wp_create_nonce( 'wp_rest' );
	$app_data['captcha-site-key'] = \JUSTASK_CAPTCHA_REQUIRED ? Admin::get_option( 'captcha_site_key' ) : '';
	// $app_data['captcha-site-key']    = $app_data['captcha-required'] ? Admin::get_option('captcha_site_key') : '';

	$theme_conf          = [];
	$theme_primary_color = Admin::get_option( 'primary_color', 'app_settings' );
	$theme_corner_radius = Admin::get_option( 'corner_radius', 'app_settings' );
	if ( ! empty( trim( $theme_primary_color ) ) ) {
		$theme_conf['primaryColor'] = $theme_primary_color;
	}
	if ( ! empty( trim( $theme_corner_radius ) ) ) {
		$theme_conf['defaultRadius'] = $theme_corner_radius;
	}

	if ( ! empty( $theme_conf ) ) {
		$app_data['theme-conf'] = \json_encode( $theme_conf );
	} else {
		$app_data['theme-conf'] = '{}';
	}

	$prompt_suggestions_text = Admin::get_option( 'prompt_suggestions', 'app_settings' );
	if ( ! empty( trim( $prompt_suggestions_text ) ) ) {
		$prompt_suggestions_text        = preg_replace( '/\r\n|\r/', "\n", $prompt_suggestions_text ); // Normalize line endings
		$prompt_suggestions_array       = \explode( "\n", trim( $prompt_suggestions_text ) );
		$app_data['prompt-suggestions'] = \json_encode( $prompt_suggestions_array, JSON_UNESCAPED_SLASHES );
	} else {
		$app_data['prompt-suggestions'] = '[]';
	}

	$autolink_csv = Admin::get_option( 'autolink_text', 'app_settings' );
	if ( ! empty( trim( $autolink_csv ) ) ) {
		$autolink_csv = preg_replace( '/\r\n|\r/', "\n", $autolink_csv ); // Normalize line endings
		$autolink_csv = explode( "\n", trim( $autolink_csv ) ); // To array of lines

		$autolink_json = [];

		foreach ( $autolink_csv as $line ) {
			if ( empty( trim( $line ) ) ) {
				continue;
			}

			[$key, $url] = str_getcsv( $line );

			$autolink_json[ trim( $key ) ] = [
				'title' => '',
				'url'   => trim( $url ),
			];
		}

		$app_data['autolink-text'] = json_encode( $autolink_json, JSON_UNESCAPED_SLASHES );
	} else {
		$app_data['autolink-text'] = '{}';
	}

	$app_data = \apply_filters( Core::prefix( 'app_data' ), $app_data );

	$app_ready = true;
} catch ( \Exception $e ) {
	Core::log( $e->getMessage() );
	$app_ready = false;
}
?>
<!DOCTYPE html>
<html lang="en">

	<head>
		<meta charset="UTF-8">
		<link rel="icon" type="image/svg+xml" href="<?php echo esc_attr( $paths['favicon'] ); ?>">
		<meta name="viewport" content="minimum-scale=1, initial-scale=1, width=device-width, user-scalable=no">
		<title><?php echo esc_html( Core::$app_title ); ?></title>
		<script type="module" crossorigin src="<?php echo esc_attr( $paths['js'] ); ?>"></script> <?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Custom app front end outside of WP template lifecycle. ?>
		<link rel="stylesheet" crossorigin href="<?php echo esc_attr( $paths['css'] ); ?>"> <?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- Custom app front end outside of WP template lifecycle. ?>
		<?php
		$css_override = Core::locate_asset( 'app/app.css' );
		if ( $css_override ) {
			?>
			<link rel="stylesheet" crossorigin href="<?php echo esc_attr( $css_override ); ?>"> <?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- Custom app front end outside of WP template lifecycle. ?>
			<?php
		}
		?>
	</head>

	<body>
		<?php if ( $app_ready ) : ?>
			<div
				id="<?php echo esc_attr( Core::$shortname ); ?>"
				<?php foreach ( $app_data as $key => $value ) : ?>
					data-<?php echo esc_attr( $key ); ?>="<?php echo esc_attr( $value ); ?>"
				<?php endforeach; ?>></div>
		<?php else : ?>
			<p>Sorry, <?php echo ( ! empty( $app_title ) ) ? esc_html( $app_title ) : 'this'; ?> is not available right now. Please try again later. If this issue persists, please contact customer service for assistance.</p>
		<?php endif; ?>
	</body>

</html>
