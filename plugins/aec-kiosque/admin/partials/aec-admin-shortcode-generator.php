<?php

/**
 * Provide a admin area view for the plugin
 *
 * This file is used to markup the admin-facing aspects of the plugin.
 *
 * @link       https://atl-software.net/
 * @since      1.0.0
 *
 * @package    Aec
 * @subpackage Aec/admin/partials
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

?>

<div class="wrap aec-admin-wrap">

	<?php Aec_Admin_Settings::render_settings_page_header( AEC()->t( 'Shortcode generator' ) ) ?>

    <div class="aec-admin-container">
        <div id="kiosque-builder-sc-generator"></div>
    </div>

</div>

<?php
$kiosque_builder_app_css_file = esc_url( AEC_URL . '/includes/components/build/static/css/kiosque-builder-apps.css' );
$kiosque_builder_app_js_file = esc_url( AEC_URL . '/includes/components/build/static/js/kiosque-builder-apps.js' );

wp_enqueue_style( 'kiosque-builder-app', $kiosque_builder_app_css_file, [], AEC()->get_file_version( $kiosque_builder_app_css_file ) );
wp_enqueue_script( 'kiosque-builder-app', $kiosque_builder_app_js_file, [], AEC()->get_file_version( $kiosque_builder_app_js_file ), [ 'in_footer' => true ] );
wp_localize_script( 'kiosque-builder-app', 'AECClientInstanceInfo', [
	'version' => esc_js( AEC_CLIENT_INSTANCE_VERSION ),
	'isLocal' => esc_js( AEC()->is_local_client_instance() )
] );
?>
